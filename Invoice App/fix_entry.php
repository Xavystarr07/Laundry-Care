<?php
// Put in the "Invoice App" folder and run once. All-or-nothing, keeps .bak copies.
header('Content-Type: text/plain');
$P = [];
function p($f, $find, $rep, $n = 1) { global $P; $P[$f][] = [$find, $rep, $n]; }

// 1. Always fill the best guess
$f = 'js/predict.js';
p($f, "if (c !== d.cands[0] || (d.conf || 0) < .7) {", "if (false) {");
p($f, "showPopup('info', 'Guessed ' + c.h", "if (!t.classList.contains('invalid')) showPopup('info', 'Guessed ' + c.h");
p($f, "'Change it if it is wrong.'", "(d.conf || 0) < .7 ? 'Not sure. Please check.' : 'Change it if it is wrong.'");

// 2. Instant duplicate check: one DB connection, used numbers preloaded
$f = 'php/check_invoice.php';
p($f, "require_once __DIR__ . '/db.php';", "require_once __DIR__ . '/../config.php';");
p($f, "if (\$number < 1 || \$number > 50000) {", "if (!isset(\$_GET['all']) && (\$number < 1 || \$number > 50000)) {");
p($f, "[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);", "[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_PERSISTENT => true]);");
p($f, "\$stmt = \$pdo->prepare(", <<<'X'
if (isset($_GET['all'])) {
        echo json_encode(['used' => array_map('intval', $pdo->query('SELECT "InvoiceNumber" FROM invoices')->fetchAll(PDO::FETCH_COLUMN))]);
        exit;
    }
    $stmt = $pdo->prepare(
X);

$f = 'js/saveInvoice.js';
p($f, "let lastCheckedVal = '';", <<<'X'
let lastCheckedVal = '';
    let used = new Set();
    fetch('php/check_invoice.php?all=1').then(r => r.json()).then(d => {
        used = new Set(d.used || []);
        const v = invoiceInput?.value || '';
        if (v.length === 5 && used.has(+v)) warnDupe(v);
    }).catch(() => {});

    function warnDupe(number) {
        isDuplicate = true;
        invoiceInput.classList.add('invalid');
        showPopup('dupe', `Invoice #${number} already exists!`, 'Type a different number.', 0, () => invoiceInput.value !== number);
        setTimeout(() => { if (invoiceInput.value === number) { invoiceInput.focus(); invoiceInput.select(); } }, 150);
    }
X);
p($f, "if (val.length === 5 && val !== lastCheckedVal) {", "if (val.length === 5) {");
p($f, "checkInvoiceExists(val);", "if (used.has(+val)) warnDupe(val); else checkInvoiceExists(val);");
p($f, "if (data.exists) {", "if (data.exists && invoiceInput.value === number) {\n                    warnDupe(number);\n                }\n                if (false) {");

// 3. Save without printing: print first, save when the print window closes
p($f, "document.getElementById('itemsJson').value = JSON.stringify(items);", <<<'X'
document.getElementById('itemsJson').value = JSON.stringify(items);
            if (!window.lcTest && window.lcPrinted !== lcSig()) {
                e.preventDefault();
                if (window.lcWaiting) return;
                const win = printInvoice();
                if (!win) return;
                window.lcWaiting = true;
                const timer = setInterval(() => {
                    if (!win.closed) return;
                    clearInterval(timer);
                    window.lcWaiting = false;
                    form.requestSubmit(saveBtn);
                }, 200);
                return;
            }
X);
$f = 'js/printInvoice.js';
p($f, "function printInvoice() {", <<<'X'
function lcSig() {
    return [document.getElementById('invoice_number'), ...document.querySelectorAll('#invoiceTable input, #invoiceTable select')].map(x => x.value).join('|');
}

function printInvoice() {
X);
p($f, "win.document.close();", "win.document.close();\n    window.lcPrinted = lcSig();\n    return win;");

$out = [];
foreach ($P as $f => $list) {
    $path = __DIR__ . '/' . $f;
    $src = @file_get_contents($path);
    if ($src === false) exit("Missing $f. Nothing changed.\n");
    $crlf = strpos($src, "\r\n") !== false;
    $s = str_replace("\r\n", "\n", $src);
    foreach ($list as $i => [$find, $rep, $n]) {
        if (substr_count($s, $find) !== $n) exit("$f: patch " . ($i + 1) . " did not match (already applied, or file differs). Nothing changed.\n");
        $s = str_replace($find, $rep, $s);
    }
    $out[$path] = [$src, $crlf ? str_replace("\n", "\r\n", $s) : $s];
}
foreach ($out as $path => [$old, $new]) {
    if (file_put_contents("$path.bak", $old) === false || file_put_contents($path, $new) === false) exit("Could not write $path\n");
}
echo "Done. Hard refresh (Ctrl+F5), then delete fix_entry.php.\n";
