<?php
session_start();
if (!empty($_POST['test_mode']) || !empty($_POST['ajax'])) register_shutdown_function(function () {
    header_remove('Location'); http_response_code(200); header('Content-Type: application/json');
    echo json_encode($_SESSION['popup'] ?? null); unset($_SESSION['popup']);
});

// ── Load shared DB connection ─────────────────────────────────────────────────
require_once __DIR__ . '/db.php';

try {
    $pdo = new PDO(
        "pgsql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME,
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_PERSISTENT => true]
    );
} catch (Exception $e) {
    $_SESSION['popup'] = [
        'type' => 'error',
        'msg'  => 'Database connection failed: ' . $e->getMessage(),
        'tip'  => '💡 Check config.php credentials.'
    ];
    header('Location: ../invoice_generator.php');
    exit;
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save_invoice'])) {

    // ── Invoice number ────────────────────────────────────────────────────────
    $raw           = trim($_POST['invoice_number'] ?? '');
    $digitsOnly    = preg_replace('/\D/', '', $raw);
    $invoiceNumber = intval($digitsOnly);

    if ($digitsOnly === '' || strlen($digitsOnly) < 1 || $invoiceNumber < 1 || $invoiceNumber > 50000) {
        $_SESSION['popup'] = [
            'type' => 'error',
            'msg'  => 'Invoice number must be between 1 and 50000.',
            'tip'  => '💡 Enter a valid 1–5 digit invoice number (e.g. 12345).'
        ];
        header('Location: ../invoice_generator.php');
        exit;
    }

    $hotelName    = trim($_POST['hotel']         ?? '');
    $hotelNumber  = trim($_POST['unit-number']   ?? '');
    $dateReceived = trim($_POST['date_received'] ?? '');
    $grandTotal   = floatval($_POST['grandTotal'] ?? 0);

    // ── Check for duplicate ───────────────────────────────────────────────────
    $check = $pdo->prepare('SELECT COUNT(*) FROM invoices WHERE "InvoiceNumber" = :num');
    $check->execute([':num' => $invoiceNumber]);
    if ($check->fetchColumn() > 0) {
        $_SESSION['popup'] = [
            'type' => 'dupe',
            'msg'  => "Invoice #$invoiceNumber already exists in the database.",
            'tip'  => '💡 Please use a different invoice number.'
        ];
        $_SESSION['restore_invoice'] = $invoiceNumber;
        header('Location: ../invoice_generator.php');
        exit;
    }

    // ── Missing fields ────────────────────────────────────────────────────────
    $missing = [];
    if (empty($hotelName))    $missing[] = "Hotel Name";
    if (empty($hotelNumber))  $missing[] = "Unit Number";
    if (empty($dateReceived)) $missing[] = "Date Received";
    if ($grandTotal <= 0)     $missing[] = "Grand Total";

    if (!empty($missing)) {
        $_SESSION['popup'] = [
            'type' => 'error',
            'msg'  => 'Missing: ' . implode(', ', $missing),
            'tip'  => '💡 Fill in all fields before saving.'
        ];
        header('Location: ../invoice_generator.php');
        exit;
    }

    // ── Insert ────────────────────────────────────────────────────────────────
    try {
        $test = !empty($_POST['test_mode']);
        $pdo->beginTransaction();
        $perId = (int)$pdo->query('SELECT id FROM lc_periods WHERE is_closed = FALSE ORDER BY id LIMIT 1')->fetchColumn();
        if (!$perId) throw new Exception('No open period.');
        $stmt = $pdo->prepare('
            INSERT INTO invoices ("InvoiceNumber", "HotelName", "HotelNumber", "DateReceived", "Total")
            VALUES (:inv, :hotel, :unit, :date, :total)
            RETURNING id
        ');
        $stmt->execute([
            ':inv'   => $invoiceNumber,
            ':hotel' => $hotelName,
            ':unit'  => $hotelNumber,
            ':date'  => $dateReceived,
            ':total' => $grandTotal,
        ]);
        $newId = (int)$stmt->fetchColumn();
        $pdo->prepare('INSERT INTO lc_line_period (invoice_id, period_id) VALUES (?, ?)')->execute([$newId, $perId]);

$items = json_decode($_POST['items'] ?? '[]', true) ?: [];
$ins = $pdo->prepare('INSERT INTO lc_invoice_items (invoice_id,"Code","Description","Price","Quantity","LineTotal") VALUES (?,?,?,?,?,?)');
foreach ($items as $it) $ins->execute([$newId, $it['code'], $it['description'], floatval($it['price']), intval($it['quantity']), floatval($it['total'])]);
if ($test) {
    $pdo->rollBack();
    $_SESSION['popup'] = ['type' => 'info', 'msg' => "TEST OK: invoice #$invoiceNumber would save with " . count($items) . ' item(s), total R' . number_format($grandTotal, 2) . '. Nothing was saved.', 'tip' => 'Print the invoice first, then turn Test mode off and save.'];
    header('Location: ../invoice_generator.php');
    exit;
}
$pdo->commit();
$_SESSION['last_save'] = ['type' => 'regular', 'ids' => [$newId], 'time' => time()];
$ph = trim($_POST['pred_h'] ?? '');
if ($ph !== '') { try { $pu = trim($_POST['pred_u'] ?? '');
    $pdo->prepare('INSERT INTO lc_pred_log (inv,pred_h,pred_u,conf,final_h,final_u,hit) VALUES (?,?,?,?,?,?,?)')
        ->execute([$invoiceNumber,$ph,$pu,(float)($_POST['pred_c'] ?? 0),$hotelName,$hotelNumber,($ph===$hotelName && $pu===$hotelNumber)?'t':'f']);
} catch (Exception $e) {} }

        $_SESSION['popup'] = [
            'type' => 'success',
            'msg'  => "Invoice #$invoiceNumber saved successfully! 🎊",
            'tip'  => '✅ Ready for a new invoice.'
        ];
    } catch (Exception $e) {
        $_SESSION['popup'] = [
            'type' => 'error',
            'msg'  => 'Database error: ' . $e->getMessage(),
            'tip'  => '💡 Contact your system administrator.'
        ];
    }

    header('Location: ../invoice_generator.php');
    exit;
}
