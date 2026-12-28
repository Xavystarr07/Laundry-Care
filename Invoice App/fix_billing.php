<?php
// Put in the "Invoice App" folder and run once. All-or-nothing, keeps .bak copies.
header('Content-Type: text/plain');
$P = [];
function p($f, $find, $rep, $n = 1) { global $P; $P[$f][] = [$find, $rep, $n]; }
$js = 'js/scanImport.js';

// Sharper photo sent to the AI
p($js, "1800 / Math.max", "2400 / Math.max");
p($js, "'image/jpeg', .85", "'image/jpeg', .92");
// Unclear quantities stay flagged and are never auto-ticked
p($js, "warnings(c).length && !c.edited ? 'check'", "(warnings(c).length && !c.edited) || c.items.some(i => i.unclear) ? 'check'");
p($js, "(c.edited ? '' : w.map(", "(c.edited && !c.items.some(i => i.unclear) ? '' : w.map(");
p($js, "if (!errors(c).length) c.include = true;", "if (!errors(c).length && !c.items.some(i => i.unclear)) c.include = true;");
p($js, "!errors(x).length) x.include = true;", "cat(x) === 'ready') x.include = true;");

// Unreadable numbers are shown blank instead of silently dropped
$api = 'php/scan_api.php';
p($api, "Do not guess quantities you cannot read; set unclear=true instead.",
        "Never guess a quantity you cannot read: still list the row, with quantity 0 and unclear=true. If a digit could be two things (1 or 7, 4 or 9, 5 or 6, 0 or 6), set unclear=true.");
p($api, 'if ($q < 1) continue;', 'if ($q < 1 && empty($it[\'unclear\'])) continue;');
p($api, "'quantity' => min(\$q, 99),", "'quantity' => max(0, min(\$q, 99)),");
// Warn when a handwritten number was seen but no item came back for it
p($api, '$seenCell = [];', <<<'X'
foreach ($marks as $sec => $n) {
    $got = count($bySec[$sec] ?? []);
    if ($got < $n) $warnExtra[] = "$sec: $n handwritten numbers seen but only $got items listed. Check the photo for a missed item.";
}
$seenCell = [];
X);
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
echo "Done. Hard refresh (Ctrl+F5), then delete fix_billing.php.\n";
