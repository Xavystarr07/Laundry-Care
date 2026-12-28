<?php
// Put in the "Invoice App" folder and run once. All-or-nothing, keeps .bak copies.
header('Content-Type: text/plain');
$P = [];
function p($f, $find, $rep, $n = 1) { global $P; $P[$f][] = [$find, $rep, $n]; }

p('js/saveInvoice.js', "if (!window.lcTest && window.lcPrinted !== lcSig()) {", "if (!window.lcTest && (typeof lcSig !== 'function' || window.lcPrinted !== lcSig())) {");
// Force the browser to load the new scripts
p('invoice_generator.php', 'src="js/printInvoice.js"', 'src="js/printInvoice.js?v=2"');
p('invoice_generator.php', 'src="js/saveInvoice.js"', 'src="js/saveInvoice.js?v=2"');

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
echo "Done. Hard refresh (Ctrl+F5), then delete fix_print.php.\n";
