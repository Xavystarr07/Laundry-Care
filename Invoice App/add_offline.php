<?php
// Put in the "Invoice App" folder and run once. All-or-nothing, keeps .bak copies.
header('Content-Type: text/plain');
$P = [];
function p($f, $find, $rep, $n = 1) { global $P; $P[$f][] = [$find, $rep, $n]; }

p('php/invoice_handler.php', "if (!empty(\$_POST['test_mode'])) register_shutdown_function(", "if (!empty(\$_POST['test_mode']) || !empty(\$_POST['ajax'])) register_shutdown_function(");
p('invoice_generator.php', '<script src="js/scanImport.js"></script>', "<script src=\"js/offline.js\"></script>\n<script src=\"js/scanImport.js\"></script>");
$JS = <<<'OFFLINEJS'
// offline.js: queue regular invoices when the server or database is unreachable, upload later
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('invoiceForm'), saveBtn = document.getElementById('saveInvoiceBtn');
    if (!form) return;
    const KEY = 'lcOfflineQueue';
    const read = () => { try { return JSON.parse(localStorage.getItem(KEY)) || []; } catch (e) { return []; } };
    const write = q => { localStorage.setItem(KEY, JSON.stringify(q)); badge(); };
    let pass = false, checking = false, flushing = false;

    const pill = document.createElement('button');
    pill.type = 'button';
    pill.style.cssText = 'position:fixed;left:50%;top:12px;transform:translateX(-50%);z-index:99999;padding:8px 16px;border:0;border-radius:20px;background:#d97706;color:#fff;font:700 13px Arial;cursor:pointer';
    document.body.appendChild(pill);
    function badge() {
        const q = read(), bad = q.filter(x => x.error).length;
        pill.style.display = q.length || !navigator.onLine ? '' : 'none';
        pill.textContent = (navigator.onLine ? '' : 'OFFLINE · ') + (q.length - bad) + ' waiting to upload' + (bad ? ' · ' + bad + ' need attention' : '');
    }
    pill.addEventListener('click', () => {
        const q = read();
        const text = q.map(x => '#' + x.inv + (x.error ? ': ' + x.error : ': waiting')).join('\n') || 'Nothing waiting.';
        if (!q.some(x => x.error)) { alert(text); flush(); return; }
        if (confirm(text + '\n\nRemove the failed ones? Write them down first, they will NOT be saved.')) write(q.filter(x => !x.error));
    });

    async function serverUp() {
        try {
            const r = await fetch('php/balance.php', { cache: 'no-store', signal: AbortSignal.timeout(5000) });
            return (await r.json()).ok === true;
        } catch (e) { return false; }
    }

    function queue() {
        const data = [...new FormData(form)];
        const inv = document.getElementById('invoice_number').value;
        const q = read();
        if (q.some(x => x.inv === inv)) { showPopup('dupe', `Invoice #${inv} is already waiting to upload.`, '', 0); return; }
        q.push({ inv, data });
        try { write(q); } catch (e) { showPopup('error', 'Could not store the invoice. Do not close this page.', '', 0); return; }
        const table = document.getElementById('invoiceTable');
        while (table.rows.length > 1) table.deleteRow(1);
        resetRow1ToStandard();
        document.getElementById('invoice_number').value = '';
        window.lcPrinted = null;
        updateGrandTotal();
        showPopup('info', `Offline: invoice #${inv} stored. It uploads when the connection returns.`, 'Keep using this tab.', 6000);
    }

    // Runs after saveInvoice.js has validated and printed
    form.addEventListener('submit', async e => {
        if (e.defaultPrevented || window.lcTest) return;
        if (pass) { pass = false; return; }
        e.preventDefault();
        if (checking) return;
        checking = true;
        const up = await serverUp();
        checking = false;
        if (up) { pass = true; form.requestSubmit(saveBtn); pass = false; }
        else queue();
    });

    async function upload() {
        if (flushing || !read().some(x => !x.error)) return;
        flushing = true;
        let done = 0;
        for (const item of read().filter(x => !x.error)) {
            const fd = new FormData();
            item.data.forEach(([k, v]) => fd.append(k, v));
            fd.append('save_invoice', '1');
            fd.append('ajax', '1');
            let p;
            try { p = await (await fetch(form.action, { method: 'POST', body: fd })).json(); } catch (e) { break; }
            if (!p || /^Database/.test(p.msg)) break;
            const q = read(), i = q.findIndex(x => x.inv === item.inv);
            if (i < 0) continue;
            if (p.type === 'success') { q.splice(i, 1); done++; } else q[i].error = p.msg;
            write(q);
        }
        flushing = false;
        if (done) showPopup('info', done + ' offline invoice(s) uploaded.', '', 5000);
    }
    // Only one tab uploads at a time
    const flush = () => navigator.locks ? navigator.locks.request(KEY, upload) : upload();

    window.addEventListener('online', () => { badge(); flush(); });
    window.addEventListener('offline', badge);
    window.addEventListener('beforeunload', e => { if (!navigator.onLine) e.preventDefault(); });
    setInterval(flush, 15000);
    badge(); flush();
});
OFFLINEJS;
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
if (file_put_contents(__DIR__ . "/js/offline.js", $JS) === false) exit("Could not write js/offline.js\n");
foreach ($out as $path => [$old, $new]) {
    if (file_put_contents("$path.bak", $old) === false || file_put_contents($path, $new) === false) exit("Could not write $path\n");
}
echo "Done. Hard refresh (Ctrl+F5), then delete add_offline.php.\n";
