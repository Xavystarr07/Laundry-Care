<?php
// ============================================================
//  php/scan_api.php — reads ONE slip photo with Claude
//  Needs in config.php:
//     define('ANTHROPIC_API_KEY', 'sk-ant-...');
//     define('ANTHROPIC_MODEL', 'claude-sonnet-5-5');   // optional
//  The key stays on the server — it is never sent to the browser.
// ============================================================
require_once __DIR__ . '/db.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
@set_time_limit(150);
date_default_timezone_set('Africa/Johannesburg');

function out($a) { echo json_encode($a); exit; }

// Free option: GEMINI_API_KEY (Google AI Studio). Paid option: ANTHROPIC_API_KEY. Gemini is used if both exist.
$provider = (defined('GEMINI_API_KEY') && GEMINI_API_KEY) ? 'gemini' : ((defined('ANTHROPIC_API_KEY') && ANTHROPIC_API_KEY) ? 'claude' : '');
if (!$provider) out(['ok' => false, 'msg' => 'Add GEMINI_API_KEY (free) or ANTHROPIC_API_KEY to config.php.']);
$model = $provider === 'gemini'
    ? (defined('GEMINI_MODEL') ? GEMINI_MODEL : 'gemini-3.5-flash')
    : (defined('ANTHROPIC_MODEL') ? ANTHROPIC_MODEL : 'claude-sonnet-5-5');
$mode  = ($_POST['mode'] ?? '') === 'departure' ? 'departure' : 'regular';

$f = $_FILES['image'] ?? null;
if (!$f || $f['error'] !== UPLOAD_ERR_OK) out(['ok' => false, 'msg' => 'The image did not upload (check upload_max_filesize in php.ini).']);
$mime = mime_content_type($f['tmp_name']);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) out(['ok' => false, 'msg' => 'Unsupported image type: ' . $mime]);
if ($f['size'] > 5 * 1024 * 1024) out(['ok' => false, 'msg' => 'Image is over 5 MB.']);
$b64 = base64_encode(file_get_contents($f['tmp_name']));

// ── Reference data from your database ───────────────────────────────────────
$hotels = $pdo->query('SELECT name FROM lc_hotels ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
$units = [];
foreach ($pdo->query('SELECT hotel, unit FROM lc_units ORDER BY hotel, unit') as $r) $units[$r['hotel']][] = (string)(int)$r['unit'];
$prices = [];
foreach ($pdo->query('SELECT code, description, price FROM lc_prices WHERE active ORDER BY code') as $r)
    $prices[strtoupper($r['code'])] = ['d' => $r['description'], 'p' => (float)$r['price']];

$hotelLines = '';
foreach ($hotels as $h) $hotelLines .= "- $h (units: " . implode(', ', $units[$h] ?? []) . ")\n";
$priceLines = '';
foreach ($prices as $c => $v) $priceLines .= "$c = {$v['d']}\n";

// ── Instructions ────────────────────────────────────────────────────────────
$system = "You read photos of Laundry Care \"LINEN CHECKLIST\" slips (South Africa). Dates are DD/MM/YYYY. Today is " . date('Y-m-d') . ". Slips are always from the last two months, so the year is almost certainly " . date('Y') . " (or the previous year in early January). Handwritten 6 and 0 look alike: when unsure, choose the year that makes the date valid and recent.\n\n"
 . "TOP OF SLIP: a red printed invoice number (5 digits), then handwritten Date, Customer Name (the hotel/complex) and Unit Name (usually a unit number, sometimes with a word like a block name).\n"
 . "Match Customer Name + Unit Name to ONE hotel from this list and one of its units. If nothing fits confidently, leave hotel/unit empty. Never invent one.\n"
 . "HOTELS:\n$hotelLines\n";

if ($mode === 'regular') {
    $system .= "BODY OF SLIP: printed sections, each with a column of small boxes. A handwritten number inside a box is the quantity for the printed row at the same height. Blank boxes mean none: do NOT list them. "
     . "A number can sit between two rows; if you cannot tell which row it belongs to, pick the likeliest and set unclear=true. Never guess a quantity you cannot read: still list the row, with quantity 0 and unclear=true. If a digit could be two things (1 or 7, 4 or 9, 5 or 6, 0 or 6), set unclear=true.\n"
     . "COUNTING RULE (very important): STEP 1: for each section, count the handwritten numbers you can actually see inside its boxes and report that in section_marks. "
     . "STEP 2: each section has one tall box divided by horizontal lines into equal cells, ONE CELL PER PRINTED ROW, top cell = first printed row. For every handwritten number set cell_number = which cell of that box (counted from the top, 1 = top cell) it sits in. Count the horizontal lines of the box; do NOT rely on where the printed words appear, because photos are often tilted or stretched. Each handwritten number makes at most one item, and each cell at most one item, so a section never has more items than numbers counted. "
     . "Rows with no number beside them must be left out (e.g. if the Towels box shows only three numbers, one of the four towel rows is empty). NEVER copy a number to a neighbouring row to fill a gap. If unsure which row a number belongs to, report it once and set unclear=true.\n"
     . "Printed rows per section:\n"
     . "SHEETS: King Flat Sheet, King Fitted Sheet, Queen Fitted Sheet, Queen Flat Sheet, Double Flat Sheet, Double Fitted Sheet, 3/4 Fitted Sheet, Single Fitted Sheet, Single Flat Sheet\n"
     . "PILLOW CASES: Standard, Continental | NIGHT FRILLS: King, Queen, Double, 3/4, Single | MATTRESS PROTECTOR: King, Queen, Double, 3/4, Single | PILLOW PROTECTOR: Standard, Continental\n"
     . "DUVET COVERS: King, Queen, Double, 3/4, Single | TOWELS: Hand Towels, Bath Towels, Bath Sheets, Bath Mat | MATS: Rectangular Bath Mat, Toilet Mat, Toilet Seat Cover, Carpet\n"
     . "BLANKET / THROWS: King, Queen, Double, Single | COMFORTERS: King Size, Queen, Double, Single | MISCELLANEOUS: Dish Cloths, Swabs, Dish Towels | OTHER ITEMS: free handwriting at the bottom (put it in other_items_text, do not add it to items).\n\n"
     . "Item codes we already use: Fitted sheets KSFITSHT(King) QSFITSHT(Queen) DOFITSHT(Double) 3/4FITSHT SIFITSHT(Single); Pillow case standard PILLCASE, continental CONTPCASE; Pillow protector standard PILLPROSTD, continental PILLPRO; "
     . "Night frills NGTFRILKS NGTFRILQS NGTFRILDO NGTFRIL3/4 NGTFRILSI; Mattress protector King and Queen MATPRO/K/Q, Double MATPRODO, 3/4 MATPRO3/4, Single MATPROS; "
     . "Duvet covers DUVCOVKS DUVCOVQU DUVCOVDO DUVCOV3/4 DUVCOVSI; Towels hand TWLHAND, bath BATHTWL, bath sheet BATHSH, bath mat (in Towels) BATHMA; Mats BATHMATREC, MATTOI, MATTSC, Carpet CARMED; "
     . "Blankets BLANKK BLANKQ BLANKDBL BLANKS; Comforters COMFKS COMFQUE COMFDBL COMFSI.\n"
     . "For any row not covered above (flat sheets, dish cloths, swabs...) choose the best code from the full price list below by its description. If no code fits, set code to an empty string.\n"
     . "PRICE LIST:\n$priceLines";
} else {
    $system .= "This is for DEPARTURE billing: you only need the invoice number, date, hotel and unit. Ignore the items.\n";
}
$system .= "\nBe honest about doubt: use confidence 'low' or 'medium' whenever handwriting is hard to read. Put anything odd in warnings.";

// ── Tool schema (forces clean JSON back) ────────────────────────────────────
$conf = ['type' => 'string', 'enum' => ['high', 'medium', 'low']];
$props = [
    'is_slip'                   => ['type' => 'boolean', 'description' => 'false if this photo is not a Laundry Care linen checklist slip'],
    'invoice_number'            => ['type' => 'string', 'description' => 'The red printed number, digits only. Empty string if unreadable.'],
    'invoice_number_confidence' => $conf,
    'date'                      => ['type' => 'string', 'description' => 'Date received as YYYY-MM-DD. Empty string if unreadable.'],
    'date_text'                 => ['type' => 'string', 'description' => 'The date exactly as written'],
    'customer_text'             => ['type' => 'string', 'description' => 'Customer Name exactly as written'],
    'unit_text'                 => ['type' => 'string', 'description' => 'Unit Name exactly as written'],
    'hotel'                     => ['type' => 'string', 'enum' => array_merge([''], $hotels), 'description' => 'Best matching hotel from the list, or empty string'],
    'unit'                      => ['type' => 'string', 'description' => 'Unit number (digits only) that exists for that hotel, or empty string'],
    'location_confidence'       => $conf,
    'other_items_text'          => ['type' => 'string', 'description' => 'Handwriting next to OTHER ITEMS, or empty string'],
    'warnings'                  => ['type' => 'array', 'items' => ['type' => 'string']],
];
if ($mode === 'regular') {
    $props['section_marks'] = ['type' => 'array', 'description' => 'For each section that has handwriting: how many handwritten numbers are visible', 'items' => ['type' => 'object', 'properties' => ['section' => ['type' => 'string'], 'numbers_seen' => ['type' => 'integer']], 'required' => ['section', 'numbers_seen']]];
    $props['items'] = ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
        'section'  => ['type' => 'string'],
        'label'    => ['type' => 'string', 'description' => 'Printed row name, e.g. Queen Fitted Sheet'],
        'code'     => ['type' => 'string', 'description' => 'Price list code, or empty string if none fits'],
        'cell_number' => ['type' => 'integer', 'description' => '1-based cell of the section box (from the top) holding the number'],
        'quantity' => ['type' => 'integer'],
        'unclear'  => ['type' => 'boolean', 'description' => 'true if the number or its row is uncertain'],
        'note'     => ['type' => 'string'],
    ], 'required' => ['section', 'label', 'code', 'cell_number', 'quantity', 'unclear', 'note']]];
}

function call_json($url, $headers, $payload) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120,
        CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => json_encode($payload)]);
    $resp = curl_exec($ch); $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch);
    curl_close($ch);
    return [$resp, $http, $err];
}
// Gemini wants UPPERCASE types and no empty-string enums
function gem_schema($x) {
    if (!is_array($x)) return $x;
    $o = [];
    foreach ($x as $k => $v) {
        if ($k === 'type' && is_string($v)) { $o[$k] = strtoupper($v); continue; }
        if ($k === 'enum' && is_array($v)) { if (in_array('', $v, true)) continue; $o['enum'] = $v; $o['format'] = 'enum'; continue; }
        $o[$k] = gem_schema($v);
    }
    return $o;
}
$schema = ['type' => 'object', 'properties' => $props, 'required' => array_keys($props)];

if ($provider === 'gemini') {
    $payload = [
        'system_instruction' => ['parts' => [['text' => $system]]],
        'contents' => [['role' => 'user', 'parts' => [
            ['inline_data' => ['mime_type' => $mime, 'data' => $b64]],
            ['text' => 'Read this slip and return the JSON.'],
        ]]],
        'generationConfig' => ['temperature' => 0, 'responseMimeType' => 'application/json', 'responseSchema' => gem_schema($schema)],
    ];
    [$resp, $http, $cerr] = call_json('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent',
        ['content-type: application/json', 'x-goog-api-key: ' . GEMINI_API_KEY], $payload);
    if ($resp === false) out(['ok' => false, 'retry' => true, 'msg' => 'Could not reach the AI service: ' . $cerr]);
    $j = json_decode($resp, true);
    if ($http === 429 || $http >= 500) out(['ok' => false, 'retry' => true, 'msg' => 'Free limit reached or the AI is busy. Wait a minute and press Try again. (If it keeps failing you may have used up today\'s free quota.)']);
    if ($http !== 200) out(['ok' => false, 'msg' => 'AI error: ' . ($j['error']['message'] ?? "HTTP $http")]);
    $txt = '';
    foreach (($j['candidates'][0]['content']['parts'] ?? []) as $pt) if (isset($pt['text']) && empty($pt['thought'])) $txt .= $pt['text'];
    $s = json_decode($txt, true);
    if (!is_array($s)) out(['ok' => false, 'msg' => 'The AI did not return a usable result (' . ($j['candidates'][0]['finishReason'] ?? $j['promptFeedback']['blockReason'] ?? 'unknown') . '). Try again.']);
} else {
    $payload = [
        'model' => $model, 'max_tokens' => 3000, 'system' => $system,
        'tools' => [['name' => 'record_slip', 'description' => 'Record what is written on the slip.', 'input_schema' => $schema]],
        'tool_choice' => ['type' => 'tool', 'name' => 'record_slip'],
        'messages' => [['role' => 'user', 'content' => [
            ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $b64]],
            ['type' => 'text', 'text' => 'Read this slip.'],
        ]]],
    ];
    [$resp, $http, $cerr] = call_json('https://api.anthropic.com/v1/messages',
        ['content-type: application/json', 'x-api-key: ' . ANTHROPIC_API_KEY, 'anthropic-version: 2023-06-01'], $payload);
    if ($resp === false) out(['ok' => false, 'retry' => true, 'msg' => 'Could not reach the AI service: ' . $cerr]);
    $j = json_decode($resp, true);
    if ($http === 429 || $http >= 500) out(['ok' => false, 'retry' => true, 'msg' => 'AI service is busy.']);
    if ($http !== 200) out(['ok' => false, 'msg' => 'AI error: ' . ($j['error']['message'] ?? "HTTP $http")]);
    $s = null;
    foreach (($j['content'] ?? []) as $blk) if (($blk['type'] ?? '') === 'tool_use') { $s = $blk['input']; break; }
    if (!$s) out(['ok' => false, 'msg' => 'The AI did not return a result. Try again.']);
}

// ── Clean up / check against the database ───────────────────────────────────
$hotel = in_array($s['hotel'] ?? '', $hotels, true) ? $s['hotel'] : '';
$unit  = preg_replace('/\D/', '', (string)($s['unit'] ?? ''));
if ($hotel && !in_array($unit, $units[$hotel] ?? [], true)) $unit = $unit; // kept so you can see it, UI flags it
$inv   = substr(preg_replace('/\D/', '', (string)($s['invoice_number'] ?? '')), 0, 5);
$date  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $s['date'] ?? '') ? $s['date'] : '';
$warnExtra = [];
if ($date) {   // slips are always recent: repair a misread year (e.g. 2026 read as 2020)
    $lo = date('Y-m-d', strtotime('-2 months')); $hi = date('Y-m-d');
    if ($date < $lo || $date > $hi) {
        [$yy0, $mm, $dd] = array_map('intval', explode('-', $date));
        foreach ([(int)date('Y'), (int)date('Y') - 1] as $yy) {
            $try = sprintf('%04d-%02d-%02d', $yy, $mm, $dd);
            if (checkdate($mm, $dd, $yy) && $try >= $lo && $try <= $hi) { $warnExtra[] = "Year was read as $yy0 and changed to $yy (slips are always recent). Check the date."; $date = $try; break; }
        }
    }
}


// ── Printed rows of every section, top to bottom, with our known codes ─────
$ROWS = [
 'SHEETS' => [['King Flat Sheet',null],['King Fitted Sheet','KSFITSHT'],['Queen Fitted Sheet','QSFITSHT'],['Queen Flat Sheet',null],['Double Flat Sheet',null],['Double Fitted Sheet','DOFITSHT'],['3/4 Fitted Sheet','3/4FITSHT'],['Single Fitted Sheet','SIFITSHT'],['Single Flat Sheet',null]],
 'PILLOW CASES' => [['Standard Pillow Case','PILLCASE'],['Continental Pillow Case','CONTPCASE']],
 'NIGHT FRILLS' => [['King Night Frill','NGTFRILKS'],['Queen Night Frill','NGTFRILQS'],['Double Night Frill','NGTFRILDO'],['3/4 Night Frill','NGTFRIL3/4'],['Single Night Frill','NGTFRILSI']],
 'MATTRESS PROTECTOR' => [['King Mattress Protector','MATPRO/K/Q'],['Queen Mattress Protector','MATPRO/K/Q'],['Double Mattress Protector','MATPRODO'],['3/4 Mattress Protector','MATPRO3/4'],['Single Mattress Protector','MATPROS']],
 'PILLOW PROTECTOR' => [['Standard Pillow Protector','PILLPROSTD'],['Continental Pillow Protector','PILLPRO']],
 'DUVET COVERS' => [['King Duvet Cover','DUVCOVKS'],['Queen Duvet Cover','DUVCOVQU'],['Double Duvet Cover','DUVCOVDO'],['3/4 Duvet Cover','DUVCOV3/4'],['Single Duvet Cover','DUVCOVSI']],
 'TOWELS' => [['Hand Towels','TWLHAND'],['Bath Towels','BATHTWL'],['Bath Sheets','BATHSH'],['Bath Mat','BATHMA']],
 'MATS' => [['Rectangular Bath Mat','BATHMATREC'],['Toilet Mat','MATTOI'],['Toilet Seat Cover','MATTSC'],['Carpet','CARMED']],
 'BLANKET' => [['King Blanket','BLANKK'],['Queen Blanket','BLANKQ'],['Double Blanket','BLANKDBL'],['Single Blanket','BLANKS']],
 'COMFORTERS' => [['King Comforter','COMFKS'],['Queen Comforter','COMFQUE'],['Double Comforter','COMFDBL'],['Single Comforter','COMFSI']],
 'MISCELLANEOUS' => [['Dish Cloths',null],['Swabs',null],['Dish Towels',null]],
];
function sec_key($sec) {
    $u = strtoupper($sec);
    foreach ([['MATTRESS','MATTRESS PROTECTOR'],['PILLOW PROT','PILLOW PROTECTOR'],['PROTECTOR','PILLOW PROTECTOR'],['PILLOW','PILLOW CASES'],['NIGHT','NIGHT FRILLS'],
              ['DUVET','DUVET COVERS'],['TOWEL','TOWELS'],['MAT','MATS'],['BLANKET','BLANKET'],['THROW','BLANKET'],['COMFORT','COMFORTERS'],['MISC','MISCELLANEOUS'],['SHEET','SHEETS']] as [$n, $k])
        if (strpos($u, $n) !== false) return $k;
    return '';
}
function fuzzy_code($label, $prices) {   // find a price-list item whose description contains every word of the label
    $w = array_filter(array_map(fn($x) => strlen($x) > 3 ? rtrim($x, 's') : $x, preg_split('/\s+/', strtolower($label))));
    $hit = [];
    foreach ($prices as $c => $v) { $d = strtolower($v['d']); $ok = true; foreach ($w as $x) if (strpos($d, $x) === false) { $ok = false; break; } if ($ok) $hit[] = $c; }
    return count($hit) === 1 ? $hit[0] : '';
}
$items = [];
if ($mode === 'regular') {
    foreach (($s['items'] ?? []) as $it) {
        $q = (int)($it['quantity'] ?? 0);
        if ($q < 1 && empty($it['unclear'])) continue;
        $label = $it['label'] ?? ''; $code = strtoupper(trim($it['code'] ?? ''));
        $key = sec_key($it['section'] ?? ''); $cell = (int)($it['cell_number'] ?? 0);
        if ($key && $cell >= 1 && isset($ROWS[$key][$cell - 1])) {   // the cell count decides the row, not the AI's eyes
            [$rl, $rc] = $ROWS[$key][$cell - 1];
            $same = strcasecmp(trim($label), $rl) === 0;
            $label = $rl;
            $code = $rc ?: fuzzy_code($rl, $prices) ?: ($same ? $code : '');
        }
        if (!isset($prices[$code])) $code = '';
        $items[] = [
            'section' => $key ?: ($it['section'] ?? ''), 'cell' => $cell, 'label' => $label, 'code' => $code,
            'description' => $code ? $prices[$code]['d'] : '', 'price' => $code ? $prices[$code]['p'] : 0,
            'quantity' => max(0, min($q, 99)), 'unclear' => !empty($it['unclear']), 'note' => $it['note'] ?? '',
        ];
    }
}
$marks = [];
foreach (($s['section_marks'] ?? []) as $m) $marks[sec_key($m['section'] ?? '') ?: strtoupper(trim($m['section'] ?? ''))] = (int)($m['numbers_seen'] ?? 0);
$bySec = [];
foreach ($items as $k => $it) $bySec[sec_key($it['section']) ?: strtoupper(trim($it['section']))][] = $k;
foreach ($bySec as $sec => $ks) if (isset($marks[$sec]) && count($ks) > $marks[$sec]) {
    foreach ($ks as $k) $items[$k]['unclear'] = true;
    $warnExtra[] = "$sec: " . count($ks) . ' items listed but only ' . $marks[$sec] . ' handwritten numbers seen. Check which rows really have a number.';
}
foreach ($marks as $sec => $n) {
    $got = count($bySec[$sec] ?? []);
    if ($got < $n) $warnExtra[] = "$sec: $n handwritten numbers seen but only $got items listed. Check the photo for a missed item.";
}
$seenCell = [];
foreach ($items as $k => $it) if ($it['cell'] > 0) {
    $ck = $it['section'] . '#' . $it['cell'];
    if (isset($seenCell[$ck])) { $items[$k]['unclear'] = true; $items[$seenCell[$ck]]['unclear'] = true; $warnExtra[] = $it['section'] . ': two numbers were placed in the same row (' . $it['label'] . '). Check it.'; }
    else $seenCell[$ck] = $k;
}
$exists = false;
if (strlen($inv) === 5) {
    $st = $pdo->prepare('SELECT 1 FROM invoices WHERE "InvoiceNumber" = ? LIMIT 1');
    $st->execute([(int)$inv]);
    $exists = (bool)$st->fetchColumn();
}

out(['ok' => true, 'exists' => $exists, 'slip' => [
    'is_slip' => !empty($s['is_slip']), 'invoice_number' => $inv, 'invoice_number_confidence' => strtolower($s['invoice_number_confidence'] ?? 'low'),
    'date' => $date, 'date_text' => $s['date_text'] ?? '', 'customer_text' => $s['customer_text'] ?? '', 'unit_text' => $s['unit_text'] ?? '',
    'hotel' => $hotel, 'unit' => $unit, 'location_confidence' => strtolower($s['location_confidence'] ?? 'low'),
    'other_items_text' => $s['other_items_text'] ?? '', 'warnings' => array_merge($warnExtra, array_values($s['warnings'] ?? [])), 'items' => $items,
]]);
