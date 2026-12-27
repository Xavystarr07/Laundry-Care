<?php
// ============================================================
//  php/scan_save.php — saves many reviewed slips (regular or departure)
//  Nothing from the browser is trusted: numbers, hotel, unit, date are
//  re-checked and prices are looked up here. Each invoice is saved in its
//  own transaction, so one bad slip never blocks the others.
// ============================================================
require_once __DIR__ . '/db.php';
date_default_timezone_set('Africa/Johannesburg');
header('Content-Type: application/json');
function out($a) { echo json_encode($a); exit; }

$in   = json_decode(file_get_contents('php://input'), true);
$type = ($in['type'] ?? '') === 'departure' ? 'departure' : 'regular';
$rows = $in['rows'] ?? [];
if (!is_array($rows) || !$rows) out(['ok' => false, 'msg' => 'Nothing to save.']);
if (count($rows) > 200) out(['ok' => false, 'msg' => 'Too many at once (max 200).']);

$prices = [];
foreach ($pdo->query('SELECT code, description, price FROM lc_prices WHERE active') as $r)
    $prices[strtoupper($r['code'])] = ['d' => $r['description'], 'p' => (float)$r['price']];
$hotels = $pdo->query('SELECT name FROM lc_hotels')->fetchAll(PDO::FETCH_COLUMN);
$units = [];
foreach ($pdo->query('SELECT hotel, unit FROM lc_units') as $r) $units[$r['hotel']][(int)$r['unit']] = true;
$dep = [];
foreach ($pdo->query('SELECT code, price FROM lc_dep_types') as $r) $dep[$r['code']] = (float)$r['price'];

try {
    $perId = (int)$pdo->query('SELECT id FROM lc_periods WHERE is_closed = FALSE ORDER BY id LIMIT 1')->fetchColumn();
    if (!$perId) throw new Exception('No open period.');
} catch (Exception $e) { out(['ok' => false, 'msg' => 'No open statement period found.']); }

$today = new DateTimeImmutable('today');
$min   = $today->modify('-2 months');

$chk  = $pdo->prepare('SELECT 1 FROM invoices WHERE "InvoiceNumber" = ? LIMIT 1');
$lock = $pdo->prepare('SELECT pg_advisory_xact_lock(CAST(? AS BIGINT))');
$lp   = $pdo->prepare('INSERT INTO lc_line_period (invoice_id, period_id) VALUES (?, ?)');
$insR = $pdo->prepare('INSERT INTO invoices ("InvoiceNumber","HotelName","HotelNumber","DateReceived","Total") VALUES (?,?,?,?,?) RETURNING id');
$insD = $pdo->prepare('INSERT INTO invoices ("InvoiceNumber","HotelName","HotelNumber","DateReceived","Total","BillingType","DepCode") VALUES (?,?,?,?,?,\'departure\',?) RETURNING id');
$insI = $pdo->prepare('INSERT INTO lc_invoice_items (invoice_id,"Code","Description","Price","Quantity","LineTotal") VALUES (?,?,?,?,?,?)');

$results = []; $saved = 0;
foreach ($rows as $r) {
    $key = $r['key'] ?? '';
    try {
        $raw = preg_replace('/\D/', '', (string)($r['inv'] ?? ''));
        $inv = (int)$raw;
        if (strlen($raw) !== 5 || $inv < 1 || $inv > 50000) throw new Exception('Invoice number must be 5 digits (1-50000).');
        $hotel = (string)($r['hotel'] ?? '');
        if (!in_array($hotel, $hotels, true)) throw new Exception('Unknown hotel.');
        $unit = trim((string)($r['unit'] ?? ''));
        if ($unit === '' || strlen($unit) > 10) throw new Exception('Unit number is missing.');
        $date = (string)($r['date'] ?? '');
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date || $d < $min || $d > $today) throw new Exception('Date must be within the last 2 months and not in the future.');

        if ($type === 'departure') {
            if (!ctype_digit($unit) || !isset($units[$hotel][(int)$unit])) throw new Exception("Unit $unit is not listed for $hotel.");
            $code = (string)($r['dep'] ?? '');
            if (!isset($dep[$code])) throw new Exception('Pick a departure type.');
            $total = $dep[$code];
        } else {
            $lines = []; $total = 0.0;
            foreach (($r['items'] ?? []) as $it) {
                $c = strtoupper(trim($it['code'] ?? '')); $q = (int)($it['qty'] ?? 0);
                if (!isset($prices[$c])) throw new Exception('Item code "' . $c . '" is not on the price list.');
                if ($q < 1 || $q > 99) throw new Exception('Quantity must be 1-99.');
                $line = round($prices[$c]['p'] * $q, 2); $total += $line;
                $lines[] = [$c, $prices[$c]['d'], $prices[$c]['p'], $q, $line];
            }
            if (!$lines) throw new Exception('No items.');
            $total = round($total, 2);
        }

        $pdo->beginTransaction();
        $lock->execute([$inv]);
        $chk->execute([$inv]);
        if ($chk->fetchColumn()) throw new Exception("Invoice #$inv already exists.");
        if ($type === 'departure') { $insD->execute([$inv, $hotel, $unit, $date, number_format($total, 2, '.', ''), $code]); }
        else                       { $insR->execute([$inv, $hotel, $unit, $date, $total]); }
        $id = (int)(($type === 'departure') ? $insD->fetchColumn() : $insR->fetchColumn());
        $lp->execute([$id, $perId]);
        if ($type === 'regular') foreach ($lines as $l) $insI->execute([$id, $l[0], $l[1], $l[2], $l[3], $l[4]]);
        $pdo->commit();
        $saved++;
        $results[] = ['key' => $key, 'ok' => true, 'inv' => $inv];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('scan_save: ' . $e->getMessage());
        $results[] = ['key' => $key, 'ok' => false, 'msg' => $e instanceof PDOException ? 'Database error. Nothing was saved for this one.' : $e->getMessage()];
    }
}
out(['ok' => true, 'saved' => $saved, 'results' => $results]);
