<?php
require_once __DIR__ . '/db.php';
header('Content-Type: application/json');
$a = $_POST['a'] ?? '';
function filt(&$w, &$p) {
    foreach (['hotel' => 'i."HotelName" = ?', 'unit' => 'i."HotelNumber" = ?'] as $k => $c) { $v = trim($_POST[$k] ?? ''); if ($v !== '') { $w[] = $c; $p[] = $v; } }
    foreach (['from' => '>=', 'to' => '<='] as $k => $o) { $v = $_POST[$k] ?? ''; if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $w[] = 'i."DateReceived" ' . $o . ' ?'; $p[] = $v; } }
}

// An invoice is locked once its date falls inside a closed statement period
function checkOpen($pdo, $id) {
    $s = $pdo->prepare('SELECT EXISTS (SELECT 1 FROM lc_line_period lp JOIN lc_periods p ON p.id = lp.period_id WHERE lp.invoice_id = i.id AND p.is_closed) FROM invoices i WHERE i.id = ?');
    $s->execute([$id]);
    $r = $s->fetchColumn();
    if ($r === false) throw new Exception('Invoice not found.');
    if ($r) throw new Exception('This invoice is in a closed statement period and cannot be changed.');
}

try {
    switch ($a) {
        case 'list':
            $q = trim($_POST['q'] ?? ''); $p = [];
            $w = 'TRUE';
            if ($q !== '') {
                $w .= ' AND (CAST(i."InvoiceNumber" AS TEXT) LIKE ? OR i."HotelName" ILIKE ? OR TO_CHAR(i."DateReceived", \'YYYY-MM-DD\') LIKE ? OR CAST(i."Total" AS TEXT) LIKE ? OR EXISTS (SELECT 1 FROM lc_invoice_items t WHERE t.invoice_id = i.id AND (t."Code" ILIKE ? OR t."Description" ILIKE ?)))';
                $p = array_fill(0, 6, "%$q%");
            }
            $f = []; filt($f, $p); if ($f) $w .= ' AND ' . implode(' AND ', $f);
            $sql = 'SELECT i.id, COALESCE(i."BillingType", \'regular\') AS bt, i."DepCode" AS dep, i."InvoiceNumber" AS num, i."HotelName" AS hotel, i."HotelNumber" AS unit, i."DateReceived" AS dt, i."Total" AS total,
                    (SELECT COUNT(*) FROM lc_invoice_items t WHERE t.invoice_id = i.id) AS items,
                    EXISTS (SELECT 1 FROM lc_line_period lp JOIN lc_periods p ON p.id = lp.period_id WHERE lp.invoice_id = i.id AND p.is_closed) AS closed
                    FROM invoices i WHERE ' . $w . ' ORDER BY i."InvoiceNumber" DESC LIMIT 300';
            $s = $pdo->prepare($sql); $s->execute($p);
            echo json_encode(['ok' => true, 'rows' => $s->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'get':
            $s = $pdo->prepare('SELECT i.id, i."InvoiceNumber" AS num, i."HotelName" AS hotel, i."HotelNumber" AS unit, i."DateReceived" AS dt,
                EXISTS (SELECT 1 FROM lc_line_period lp JOIN lc_periods p ON p.id = lp.period_id WHERE lp.invoice_id = i.id AND p.is_closed) AS closed FROM invoices i WHERE i.id = ?');
            $s->execute([(int)($_POST['id'] ?? 0)]);
            $inv = $s->fetch(PDO::FETCH_ASSOC);
            if (!$inv) throw new Exception('Invoice not found.');
            $t = $pdo->prepare('SELECT "Code" AS code, "Description" AS description, "Price" AS price, "Quantity" AS qty FROM lc_invoice_items WHERE invoice_id = ? ORDER BY id');
            $t->execute([$inv['id']]);
            echo json_encode(['ok' => true, 'inv' => $inv, 'items' => $t->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'update':
            $id = (int)($_POST['id'] ?? 0); checkOpen($pdo, $id);
            $num = (int)preg_replace('/\D/', '', $_POST['num'] ?? '');
            $date = $_POST['date'] ?? '';
            $hotel = trim($_POST['hotel'] ?? ''); $unit = trim($_POST['unit'] ?? '');
            $items = json_decode($_POST['items'] ?? '[]', true) ?: [];
            if ($num < 1 || $num > 50000) throw new Exception('Invoice number must be between 1 and 50000.');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new Exception('Pick a valid date.');
            if ($hotel === '' || $unit === '') throw new Exception('Hotel and unit are required.');
            if (!$items) throw new Exception('An invoice needs at least one item.');
            $c = $pdo->prepare('SELECT COUNT(*) FROM invoices WHERE "InvoiceNumber" = ? AND id <> ?');
            $c->execute([$num, $id]);
            if ($c->fetchColumn() > 0) throw new Exception("Invoice #$num already exists.");
            $total = 0;
            foreach ($items as &$it) {
                $it['qty'] = max(1, (int)$it['qty']); $it['price'] = round((float)$it['price'], 2);
                $it['line'] = round($it['price'] * $it['qty'], 2); $total += $it['line'];
            }
            unset($it);
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE invoices SET "InvoiceNumber" = ?, "HotelName" = ?, "HotelNumber" = ?, "DateReceived" = ?, "Total" = ? WHERE id = ?')->execute([$num, $hotel, $unit, $date, round($total, 2), $id]);
            $pdo->prepare('DELETE FROM lc_invoice_items WHERE invoice_id = ?')->execute([$id]);
            $ins = $pdo->prepare('INSERT INTO lc_invoice_items (invoice_id, "Code", "Description", "Price", "Quantity", "LineTotal") VALUES (?,?,?,?,?,?)');
            foreach ($items as $it) $ins->execute([$id, $it['code'], $it['description'], $it['price'], $it['qty'], $it['line']]);
            $pdo->commit();
            echo json_encode(['ok' => true]);
            break;

        case 'update_dep':
            $id = (int)($_POST['id'] ?? 0); checkOpen($pdo, $id);
            $num = (int)preg_replace('/\D/', '', $_POST['num'] ?? ''); $date = $_POST['date'] ?? '';
            $hotel = trim($_POST['hotel'] ?? ''); $unit = trim($_POST['unit'] ?? ''); $dep = trim($_POST['dep'] ?? '');
            if ($num < 1 || $num > 50000) throw new Exception('Invoice number must be between 1 and 50000.');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new Exception('Pick a valid date.');
            if ($hotel === '' || $unit === '') throw new Exception('Hotel and unit are required.');
            $pp = $pdo->prepare('SELECT price FROM lc_dep_types WHERE code = ?'); $pp->execute([$dep]);
            $price = $pp->fetchColumn(); if ($price === false) throw new Exception('Pick a departure type.');
            $c = $pdo->prepare('SELECT COUNT(*) FROM invoices WHERE "InvoiceNumber" = ? AND id <> ?'); $c->execute([$num, $id]);
            if ($c->fetchColumn() > 0) throw new Exception("Invoice #$num already exists.");
            $pdo->prepare('UPDATE invoices SET "InvoiceNumber"=?, "HotelName"=?, "HotelNumber"=?, "DateReceived"=?, "Total"=?, "DepCode"=? WHERE id=? AND "BillingType"=\'departure\'')->execute([$num, $hotel, $unit, $date, $price, $dep, $id]);
            echo json_encode(['ok' => true]);
            break;

        case 'delete':
            $id = (int)($_POST['id'] ?? 0); checkOpen($pdo, $id);
            $pdo->prepare('DELETE FROM invoices WHERE id = ?')->execute([$id]);
            echo json_encode(['ok' => true]);
            break;

        case 'report':
            $w = []; $p = []; filt($w, $p);
            $s = $pdo->prepare('SELECT i.id, i."InvoiceNumber" AS num, i."HotelName" AS hotel, i."HotelNumber" AS unit, i."DateReceived" AS dt, i."Total" AS total, COALESCE(i."BillingType", \'regular\') AS bt, i."DepCode" AS dep FROM invoices i' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY i."HotelName", i."HotelNumber", i."DateReceived", i."InvoiceNumber"');
            $s->execute($p);
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);
            $t = $pdo->prepare('SELECT "Code" AS code, "Description" AS description, "Price" AS price, "Quantity" AS qty FROM lc_invoice_items WHERE invoice_id = ? ORDER BY id');
            foreach ($rows as &$r) { $r['items'] = []; if ($r['bt'] !== 'departure') { $t->execute([$r['id']]); $r['items'] = $t->fetchAll(PDO::FETCH_ASSOC); } }
            unset($r);
            echo json_encode(['ok' => true, 'rows' => $rows]);
            break;

        default: throw new Exception('Unknown action.');
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['ok' => false, 'msg' => $e->getMessage()]);
}
