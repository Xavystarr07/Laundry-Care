// scanImport.js — "Scan Slips": read many slip photos with AI, review/edit, then save.
// Works on both pages: regular invoices and departures (detected by #depBody).
// Load it LAST, after priceList.php, lcData.php, popupNotify.js (and depData.js on the departure page).
(function () {

const DEP  = !!document.getElementById('depBody');
const MODE = DEP ? 'departure' : 'regular';
const fmt  = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
const TODAY = fmt(new Date());
const MIN   = (() => { const d = new Date(); d.setMonth(d.getMonth() - 2); return fmt(d); })();
const esc   = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const money = n => 'R ' + Number(n || 0).toFixed(2);
const sleep = ms => new Promise(r => setTimeout(r, ms));
const plFind = c => priceList.find(p => p.code.toUpperCase() === String(c || '').trim().toUpperCase());
const CONCURRENCY = 1;   // free AI tiers allow only a few requests per minute

let cards = [], nid = 0, active = 0, stopped = false, saving = false, filter = 'all';
const dbTaken = {};   // invoice number -> true/false (already in database?)

// ── Styles ───────────────────────────────────────────────────────────────────
const st = document.createElement('style');
st.textContent = `
#scOv{position:fixed;inset:0;z-index:99990;display:none;align-items:center;justify-content:center;padding:14px;background:rgba(8,10,25,.78);backdrop-filter:blur(6px)}
#scOv.on{display:flex}
#scBox{--bg:#fff;--tx:#1e1b4b;--mu:#6b7280;--ln:#e5e7eb;--so:#f5f3ff;--ac:#ec4899;--ac2:#7c3aed;--ok:#16a34a;--wn:#d97706;--er:#dc2626;
  width:100%;max-width:1120px;height:94vh;display:flex;flex-direction:column;background:var(--bg);color:var(--tx);border-radius:22px;
  box-shadow:0 30px 90px rgba(0,0,0,.5);font:14px 'Segoe UI',Arial,sans-serif;text-align:left;overflow:hidden}
body.dark-mode #scBox{--bg:#14122b;--tx:#f1f0ff;--mu:#a5a3c9;--ln:#2d2a55;--so:#1d1a3d}
#scBox *{box-sizing:border-box}
#scBox button{margin:0;font-family:inherit}
#scHd{display:flex;align-items:center;gap:10px;padding:16px 22px;border-bottom:1px solid var(--ln)}
#scHd .t{font-size:19px;font-weight:800}#scHd .sp,.sc-top .sp{flex:1}
.sc-b{border:none;border-radius:12px;padding:10px 16px;font:700 14px inherit;cursor:pointer;background:var(--so);color:var(--tx);transition:filter .15s,transform .15s}
.sc-b:hover:not(:disabled){filter:brightness(.95);transform:translateY(-1px)}
.sc-b.pri{background:linear-gradient(135deg,var(--ac),var(--ac2));color:#fff;box-shadow:0 6px 18px rgba(124,58,237,.35)}
.sc-b.sm{padding:6px 12px;font-size:12px;border-radius:9px}
.sc-b:disabled{opacity:.4;cursor:default}
#scSub{display:none;padding:10px 22px;border-bottom:1px solid var(--ln);gap:14px;align-items:center;flex-wrap:wrap}
#scSub.on{display:flex}
#scTrack{flex:1;min-width:180px;height:8px;border-radius:8px;background:var(--so);overflow:hidden}
#scTrack i{display:block;height:100%;width:0;background:linear-gradient(90deg,var(--ac),var(--ac2));transition:width .3s}
#scProgTxt{font-weight:700;font-size:13px}
.sc-chips{display:flex;gap:6px;flex-wrap:wrap}
.sc-chip{border:1.5px solid var(--ln);background:transparent;color:var(--tx);border-radius:999px;padding:5px 12px;font:700 12px inherit;cursor:pointer}
.sc-chip.on{background:var(--tx);color:var(--bg);border-color:var(--tx)}
#scBody{flex:1;overflow:auto;padding:16px 22px}
.sc-drop{border:3px dashed var(--ln);border-radius:20px;padding:56px 20px;text-align:center;color:var(--mu);transition:all .2s}
.sc-drop.over{border-color:var(--ac);background:var(--so);color:var(--tx)}
.sc-drop b{display:block;font-size:20px;color:var(--tx);margin-bottom:6px}
.sc-drop .sc-b{margin-top:16px}
#scList.f-check .sc-card:not([data-cat=check]),#scList.f-ready .sc-card:not([data-cat=ready]),#scList.f-problem .sc-card:not([data-cat=problem]){display:none}
.sc-card{display:grid;grid-template-columns:190px 1fr;gap:16px;border:1.5px solid var(--ln);border-radius:14px;padding:14px;margin-bottom:12px}
.sc-card[data-cat=check]{border-color:var(--wn)}.sc-card[data-cat=problem]{border-color:var(--er)}.sc-card[data-cat=ready]{border-color:var(--ok)}
.sc-card[data-cat=saved]{opacity:.65;grid-template-columns:56px 1fr;padding:8px 14px;align-items:center}
.sc-img img{width:100%;max-height:260px;object-fit:cover;object-position:top;border-radius:10px;border:1px solid var(--ln);cursor:zoom-in;display:block;background:var(--so)}
.sc-card[data-cat=saved] .sc-img img{height:44px;width:44px;border-radius:8px}
.sc-img small{display:block;margin-top:6px;color:var(--mu);font-size:11px;word-break:break-all}
.sc-top{display:flex;align-items:center;gap:10px;margin-bottom:10px}
.sc-ck{display:flex;align-items:center;gap:6px;font-weight:700;cursor:pointer}
#scBox .sc-ck input{width:18px;height:18px;margin:0;accent-color:var(--ac2)}
.sc-badge{font-size:12px;font-weight:800;padding:3px 10px;border-radius:999px;background:var(--so)}
[data-cat=ready] .sc-badge{background:rgba(22,163,74,.15);color:var(--ok)}
[data-cat=check] .sc-badge{background:rgba(217,119,6,.15);color:var(--wn)}
[data-cat=problem] .sc-badge{background:rgba(220,38,38,.13);color:var(--er)}
.sc-g{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px}
.sc-g .f span{display:block;font-size:11px;font-weight:700;color:var(--mu);margin-bottom:4px}
#scBox .sc-in{width:100%;height:40px;margin:0;padding:0 10px;display:block;font:600 14px inherit;border:1.5px solid var(--ln)!important;border-radius:10px;
  background:var(--so)!important;color:var(--tx)!important;-webkit-text-fill-color:var(--tx);outline:none;color-scheme:light}
body.dark-mode #scBox .sc-in{color-scheme:dark}
#scBox .sc-in:focus{border-color:var(--ac2)!important}
#scBox .sc-in.bad{border-color:var(--er)!important}
.sc-raw{margin:8px 0;color:var(--mu);font-size:12px}
.sc-it{display:grid;grid-template-columns:150px 1fr 76px 70px 86px 34px;gap:8px;align-items:center;padding:5px 0;border-top:1px solid var(--ln)}
.sc-it .d{font-size:13px;min-width:0}.sc-it .d small{color:var(--mu)}
.sc-it .p,.sc-it .t{text-align:right;font-size:13px}
.sc-it.unclear{background:rgba(217,119,6,.1)}
.sc-it .x{width:30px;height:30px;border:none;border-radius:8px;background:var(--so);color:var(--er);cursor:pointer;font-weight:800}
.sc-iss{margin-top:8px;font-size:12.5px;font-weight:600}
.sc-iss div{margin-top:2px}.sc-iss .e{color:var(--er)}.sc-iss .w{color:var(--wn)}
.sc-tot{text-align:right;font-weight:800;margin-top:6px}
.sc-wait{display:flex;align-items:center;gap:10px;color:var(--mu);font-weight:600}
.sc-spin{width:18px;height:18px;border:3px solid var(--ln);border-top-color:var(--ac2);border-radius:50%;animation:scSp .8s linear infinite}
@keyframes scSp{to{transform:rotate(360deg)}}
#scFt{display:none;align-items:center;gap:12px;padding:14px 22px;border-top:1px solid var(--ln);flex-wrap:wrap}
#scFt.on{display:flex}#scFt .sp{flex:1}#scCnt{font-weight:700}
#scLb{position:fixed;inset:0;z-index:99995;display:none;align-items:center;justify-content:center;background:rgba(0,0,0,.85);cursor:zoom-out}
#scLb.on{display:flex}#scLb img{max-width:94vw;max-height:94vh;border-radius:8px}
@media(max-width:760px){.sc-card{grid-template-columns:1fr}.sc-it{grid-template-columns:1fr 1fr 1fr}.sc-it .d{grid-column:1/-1}}
@media print{#scOv,#scLb,#scanBtn{display:none!important}}`;
document.head.appendChild(st);

// ── Modal shell ──────────────────────────────────────────────────────────────
const ov = document.createElement('div');
ov.id = 'scOv';
ov.innerHTML = `<div id="scBox">
  <div id="scHd"><span class="t">Scan slips</span><span class="sp"></span>
    <button type="button" class="sc-b" data-a="pick" id="scAddMore" style="display:none">Add more photos</button>
    <button type="button" class="sc-b" data-a="close">Close</button></div>
  <div id="scSub"><span id="scProgTxt"></span><div id="scTrack"><i></i></div>
    <button type="button" class="sc-b sm" data-a="stop" id="scStop">Stop reading</button>
    <div class="sc-chips" id="scChips"></div></div>
  <div id="scBody">
    <div class="sc-drop" id="scDrop"><b>Drop slip photos here</b>Up to 60 or more at a time. Each photo is read one by one, then you check and edit before anything is saved.
      <div><button type="button" class="sc-b pri" data-a="pick">Choose photos</button></div></div>
    <div id="scList"></div>
  </div>
  <div id="scFt"><span id="scCnt"></span><span class="sp"></span>
    <button type="button" class="sc-b" data-a="printall" id="scPrintAll">Print all</button>
    <button type="button" class="sc-b" data-a="all">Tick all ready</button>
    <button type="button" class="sc-b pri" data-a="save" id="scSave">Save</button></div>
</div>
<input type="file" id="scFile" accept="image/*" multiple style="display:none">
<datalist id="scCodes"></datalist>`;
document.body.appendChild(ov);
const lb = document.createElement('div'); lb.id = 'scLb'; lb.innerHTML = '<img alt="">'; document.body.appendChild(lb);
const $ = s => ov.querySelector(s);
const byId = id => cards.find(c => c.id === id);

// ── Button on the page ───────────────────────────────────────────────────────
function addButton() {
    const host = DEP ? document.querySelector('.dep-actions') : document.querySelector('.btn-row');
    if (!host || document.getElementById('scanBtn')) return;
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'uv-btn'; b.id = 'scanBtn';
    b.style.cssText = 'border:2px solid #ec4899;color:#ec4899;--btn-fill:#ec4899';
    b.innerHTML = '<svg class="uv-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 12h10"/></svg><span>Scan Slips</span>';
    b.addEventListener('click', openScan);
    host.appendChild(b);
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', addButton); else addButton();

function openScan() {
    ov.querySelector('#scCodes').innerHTML = priceList.map(p => `<option value="${esc(p.code)}">${esc(p.description)}</option>`).join('');
    ov.classList.add('on');
    layout();
}
function closeScan() {
    const unsaved = cards.some(c => c.status === 'done' && !c.saved);
    if ((unsaved || active) && !confirm('Close? Slips that are not saved yet will be lost.')) return;
    stopped = true;
    cards.forEach(c => c.url && URL.revokeObjectURL(c.url));
    cards = []; $('#scList').innerHTML = ''; ov.classList.remove('on'); layout();
}

// ── Adding files ─────────────────────────────────────────────────────────────
function addFiles(files) {
    let skipped = 0;
    [...files].forEach(f => {
        if (!/^image\//.test(f.type) && !/\.(jpe?g|png|webp|heic)$/i.test(f.name)) { skipped++; return; }
        if (cards.some(c => c.file.name === f.name && c.file.size === f.size)) { skipped++; return; }
        const c = { id: ++nid, file: f, status: 'queued', msg: '', url: '', inv: '', date: '', hotel: '', unit: '', dep: '', items: [], raw: {}, warn: [], conf: {}, other: '', include: false, saved: false, guessed: false, saveErr: '' };
        cards.push(c); mount(c);
    });
    if (skipped) showPopup('info', skipped + ' file(s) skipped (not an image, or already added).', '', 4000);
    stopped = false; layout(); pump();
}

function layout() {
    const has = cards.length > 0;
    $('#scDrop').style.display = has ? 'none' : '';
    $('#scAddMore').style.display = has ? '' : 'none';
    $('#scSub').classList.toggle('on', has);
    $('#scFt').classList.toggle('on', has);
    progress(); footer();
}

// ── Reading queue ────────────────────────────────────────────────────────────
function pump() {
    while (!stopped && active < CONCURRENCY) {
        const c = cards.find(x => x.status === 'queued');
        if (!c) break;
        run(c);
    }
    progress();
}

async function shrink(file) {
    try {
        const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const k = Math.min(1, 2400 / Math.max(bmp.width, bmp.height));
        const cv = document.createElement('canvas');
        cv.width = Math.round(bmp.width * k); cv.height = Math.round(bmp.height * k);
        cv.getContext('2d').drawImage(bmp, 0, 0, cv.width, cv.height);
        return await new Promise(r => cv.toBlob(r, 'image/jpeg', .92));
    } catch (e) { return file; }
}

async function run(c) {
    active++; c.status = 'reading'; mount(c);
    try {
        const blob = await shrink(c.file);
        if (!c.url) c.url = URL.createObjectURL(blob);
        let j = null;
        for (let a = 0; a < 6; a++) {
            const fd = new FormData();
            fd.append('image', blob, 'slip.jpg'); fd.append('mode', MODE);
            const r = await fetch('php/scan_api.php', { method: 'POST', body: fd });
            const t = await r.text();
            try { j = JSON.parse(t.slice(t.indexOf('{'))); } catch (e) { j = { ok: false, msg: 'Server error: ' + t.slice(0, 120) }; }
            if (j.retry && a < 5) { await sleep(8000 * (a + 1)); continue; }
            break;
        }
        if (!j.ok) { c.status = 'error'; c.msg = j.msg || 'Could not read this photo.'; }
        else await fill(c, j);
    } catch (e) { c.status = 'error'; c.msg = 'Network problem while reading.'; }
    active--; mount(c); pump();
}

async function fill(c, j) {
    const s = j.slip;
    if (!s.is_slip) { c.status = 'error'; c.msg = 'This does not look like a linen checklist slip.'; return; }
    c.inv = s.invoice_number; c.date = s.date; c.hotel = s.hotel; c.unit = s.unit;
    c.raw = { customer: s.customer_text, unit: s.unit_text, date: s.date_text };
    c.other = s.other_items_text; c.warn = s.warnings || [];
    c.conf = { inv: s.invoice_number_confidence, loc: s.location_confidence };
    c.items = (s.items || []).map(i => ({ code: i.code, label: i.label, section: i.section, qty: i.quantity, unclear: !!i.unclear || !i.code }));
    if (c.inv.length === 5) dbTaken[c.inv] = !!j.exists;
    if ((!c.hotel || !c.unit) && c.inv.length === 5) {
        try {
            const d = await fetch('php/predict.php?' + (DEP ? '' : 'type=regular&') + 'inv=' + c.inv).then(r => r.json());
            const g = (d.cands || [])[0];
            if (g && (d.conf || 0) >= .6 && HOTELS.includes(g.h)) { if (!c.hotel) c.hotel = g.h; if (!c.unit) c.unit = String(g.u); c.guessed = true; }
        } catch (e) {}
    }
    if (DEP) c.dep = getDepCodeForUnit(c.hotel, c.unit) || '';
    c.status = 'done';
    c.include = !errors(c).length && !warnings(c).length;
}

// ── Checks ───────────────────────────────────────────────────────────────────
function errors(c) {
    const e = [];
    if (!/^\d{5}$/.test(c.inv) || +c.inv < 1 || +c.inv > 50000) e.push({ f: 'inv', m: 'Invoice number must be 5 digits (1 to 50000).' });
    else if (dbTaken[c.inv] === true) e.push({ f: 'inv', m: 'Invoice #' + c.inv + ' already exists in the database.' });
    else if (cards.some(o => o !== c && o.status === 'done' && !o.saved && o.inv === c.inv)) e.push({ f: 'inv', m: 'Another slip in this batch has the same invoice number.' });
    if (!HOTELS.includes(c.hotel)) e.push({ f: 'hotel', m: 'Pick a hotel.' });
    if (!String(c.unit).trim()) e.push({ f: 'unit', m: 'Enter the unit number.' });
    else if (DEP && !isValidDepUnit(c.hotel, c.unit)) e.push({ f: 'unit', m: 'Unit ' + c.unit + ' is not listed for ' + (c.hotel || 'this hotel') + '.' });
    if (!c.date || c.date < MIN || c.date > TODAY) e.push({ f: 'date', m: 'Date must be within the last 2 months and not in the future.' });
    if (DEP) { if (!DEP_PRICES[c.dep]) e.push({ f: 'dep', m: 'Pick a departure type.' }); }
    else {
        if (!c.items.length) e.push({ f: 'items', m: 'Add at least one item.' });
        if (c.items.some(i => !plFind(i.code) || !(i.qty > 0))) e.push({ f: 'items', m: 'Every item needs a valid code and a quantity.' });
    }
    return e;
}
function warnings(c) {
    const w = [];
    if (c.conf.inv && c.conf.inv !== 'high') w.push('Invoice number was hard to read: check it against the photo.');
    if (c.conf.loc && c.conf.loc !== 'high') w.push('Hotel or unit was hard to read: check it.');
    if (c.guessed) w.push('Hotel/unit was guessed from the invoice number.');
    if (!DEP && c.items.some(i => i.unclear)) w.push('Some quantities or rows are unclear (highlighted).');
    c.warn.forEach(x => w.push(x));
    return w;
}
const cat = c => c.status === 'error' ? 'problem' : c.status !== 'done' ? 'wait' : c.saved ? 'saved' : errors(c).length ? 'problem' : (warnings(c).length && !c.edited) || c.items.some(i => i.unclear) ? 'check' : 'ready';
const total = c => c.items.reduce((s, i) => s + (plFind(i.code)?.price || 0) * (i.qty || 0), 0);
const unitOpts = h => (hotelUnitMap[h] || []).map(u => `<option value="${u}">`).join('');

// ── Rendering ────────────────────────────────────────────────────────────────
function itemsHTML(c) {
    return c.items.map((i, k) => `<div class="sc-it" data-i="${k}">
      <input class="sc-in" data-f="code" list="scCodes" placeholder="Code" value="${esc(i.code)}">
      <div class="d"></div><div class="p"></div>
      <input class="sc-in" type="number" min="1" max="99" data-f="qty" value="${i.qty || ''}">
      <b class="t"></b><button type="button" class="x" data-a="delitem" title="Remove">✕</button></div>`).join('')
      || '<div class="sc-raw">No items found on this slip. Add them below.</div>';
}

function formHTML(c) {
    const hotelOpts = '<option value="">Pick hotel</option>' + HOTELS.map(h => `<option${h === c.hotel ? ' selected' : ''}>${esc(h)}</option>`).join('');
    const depOpts = '<option value="">Pick type</option>' + (DEP ? Object.entries(DEP_PRICES).map(([k, d]) => `<option value="${k}"${k === c.dep ? ' selected' : ''}>${k}: ${d.beds} bed (R${d.price.toFixed(2)})</option>`).join('') : '');
    return `<div class="sc-img"><img src="${c.url}" data-a="zoom" alt="Slip photo"><small>${esc(c.file.name)}</small></div>
    <div>
      <div class="sc-top"><label class="sc-ck"><input type="checkbox" data-f="include"> Save this one</label><span class="sc-badge"></span><span class="sp"></span>
        <button type="button" class="sc-b sm" data-a="print">Print</button><button type="button" class="sc-b sm" data-a="discard">Discard</button></div>
      <div class="sc-g">
        <label class="f"><span>Invoice no</span><input class="sc-in" data-f="inv" inputmode="numeric" maxlength="5" value="${esc(c.inv)}"></label>
        <label class="f"><span>Date received</span><input class="sc-in" type="date" data-f="date" min="${MIN}" max="${TODAY}" value="${esc(c.date)}"></label>
        <label class="f"><span>Hotel</span><select class="sc-in" data-f="hotel">${hotelOpts}</select></label>
        <label class="f"><span>Unit</span><input class="sc-in" data-f="unit" list="scU${c.id}" value="${esc(c.unit)}"><datalist id="scU${c.id}">${unitOpts(c.hotel)}</datalist></label>
        ${DEP ? `<label class="f"><span>Departure type</span><select class="sc-in" data-f="dep">${depOpts}</select></label>` : ''}
      </div>
      <div class="sc-raw">Slip says: customer “${esc(c.raw.customer)}”, unit “${esc(c.raw.unit)}”, date “${esc(c.raw.date)}”${c.other ? '. Other items: “' + esc(c.other) + '” (not billed, add it yourself if needed)' : ''}</div>
      ${DEP ? '' : `<div class="sc-items">${itemsHTML(c)}</div><button type="button" class="sc-b sm" data-a="additem" style="margin-top:8px">+ Add item</button>`}
      <div class="sc-iss"></div><div class="sc-tot"></div>
    </div>`;
}

function mount(c) {
    let el = document.getElementById('sc' + c.id);
    if (!el) { el = document.createElement('div'); el.id = 'sc' + c.id; el.className = 'sc-card'; el.dataset.id = c.id; $('#scList').appendChild(el); }
    if (c.status === 'queued' || c.status === 'reading') {
        el.innerHTML = `<div class="sc-img">${c.url ? `<img src="${c.url}" alt="">` : ''}<small>${esc(c.file.name)}</small></div>
          <div class="sc-wait">${c.status === 'reading' ? '<span class="sc-spin"></span>Reading…' : 'Waiting in line'}</div>`;
    } else if (c.status === 'error') {
        el.innerHTML = `<div class="sc-img">${c.url ? `<img src="${c.url}" data-a="zoom" alt="">` : ''}<small>${esc(c.file.name)}</small></div>
          <div><div class="sc-top"><span class="sc-badge">Could not read</span><span class="sp"></span><button type="button" class="sc-b sm" data-a="retry">Try again</button><button type="button" class="sc-b sm" data-a="discard">Discard</button></div>
          <div class="sc-iss"><div class="e">${esc(c.msg)}</div></div></div>`;
    } else if (c.saved) {
        el.innerHTML = `<div class="sc-img"><img src="${c.url}" alt=""></div><div><b>Saved</b> invoice #${esc(c.inv)}: ${esc(c.hotel)} unit ${esc(c.unit)}${DEP ? ', ' + esc(c.dep) : ', ' + money(total(c))} <button type="button" class="sc-b sm" data-a="print" style="margin-left:10px">Print</button></div>`;
    } else { el.innerHTML = formHTML(c); }
    refresh(c);
}

function refresh(c, skipFooter) {
    const el = document.getElementById('sc' + c.id); if (!el) return;
    const k = cat(c); el.dataset.cat = k;
    if (c.status === 'done' && !c.saved) {
        const errs = errors(c), w = warnings(c);
        const label = { ready: 'Looks good', check: 'Please check', problem: 'Needs fixing' }[k];
        el.querySelector('.sc-badge').textContent = label;
        const cb = el.querySelector('[data-f=include]'); cb.checked = c.include && !errs.length; cb.disabled = errs.length > 0;
        el.querySelectorAll('.sc-g [data-f]').forEach(i => i.classList.toggle('bad', errs.some(e => e.f === i.dataset.f)));
        el.querySelector('.sc-iss').innerHTML = errs.map(e => `<div class="e">${esc(e.m)}</div>`).join('') + (c.saveErr ? `<div class="e">${esc(c.saveErr)}</div>` : '') + (c.edited && !c.items.some(i => i.unclear) ? '' : w.map(x => `<div class="w">${esc(x)}</div>`).join(''));
        if (!DEP) {
            el.querySelectorAll('.sc-it').forEach(row => {
                const it = c.items[+row.dataset.i], p = plFind(it.code);
                row.classList.toggle('unclear', !!it.unclear);
                row.querySelector('[data-f=code]').classList.toggle('bad', !p);
                row.querySelector('[data-f=qty]').classList.toggle('bad', !(it.qty > 0));
                row.querySelector('.d').innerHTML = p ? esc(p.description) + (it.label ? ` <small>(slip: ${esc(it.label)})</small>` : '') : `<small>Slip: ${esc(it.label || '?')}${it.section ? ' (' + esc(it.section) + ')' : ''}. Pick a code.</small>`;
                row.querySelector('.p').textContent = p ? money(p.price) : '';
                row.querySelector('.t').textContent = p && it.qty > 0 ? money(p.price * it.qty) : '';
            });
            el.querySelector('.sc-tot').textContent = 'Total ' + money(total(c));
        } else if (DEP_PRICES[c.dep]) el.querySelector('.sc-tot').textContent = 'Total ' + money(DEP_PRICES[c.dep].price);
    }
    if (!skipFooter) footer();
}

function progress() {
    const n = cards.length, done = cards.filter(c => c.status === 'done' || c.status === 'error').length;
    $('#scProgTxt').textContent = n ? `Read ${done} of ${n}` + (active ? '…' : '') : '';
    $('#scTrack i').style.width = n ? (done / n * 100) + '%' : '0';
    $('#scStop').style.display = cards.some(c => c.status === 'queued') ? '' : 'none';
}

function footer() {
    progress();
    const cnt = { all: cards.length, check: 0, ready: 0, problem: 0 };
    cards.forEach(c => { const k = cat(c); if (cnt[k] !== undefined) cnt[k]++; });
    $('#scChips').innerHTML = [['all', 'All'], ['check', 'Please check'], ['ready', 'Looks good'], ['problem', 'Needs fixing']]
        .map(([k, l]) => `<button type="button" class="sc-chip${filter === k ? ' on' : ''}" data-a="filter" data-k="${k}">${l} (${cnt[k]})</button>`).join('');
    $('#scList').className = filter === 'all' ? '' : 'f-' + filter;
    const ok = savable();
    $('#scCnt').textContent = ok.length + ' ticked and ready to save' + (DEP ? '' : ' · ' + money(ok.reduce((s, c) => s + total(c), 0)));
    $('#scSave').textContent = ok.length ? `Save ${ok.length} invoice${ok.length > 1 ? 's' : ''}` : 'Save';
    $('#scSave').disabled = !ok.length || saving;
    const pn = cards.filter(printable).length;
    $('#scPrintAll').textContent = 'Print all (' + pn + ')'; $('#scPrintAll').disabled = !pn;
}
const savable = () => cards.filter(c => c.status === 'done' && !c.saved && c.include && !errors(c).length);

// ── Editing (event delegation) ───────────────────────────────────────────────
function onEdit(e) {
    const t = e.target, f = t.dataset.f; if (!f) return;
    const el = t.closest('.sc-card'); const c = el && byId(+el.dataset.id);
    if (!c || c.status !== 'done') return;
    if (f === 'include') { if (e.type === 'change') { c.include = t.checked; footer(); } return; }
    const row = t.closest('.sc-it');
    if (row) {
        const it = c.items[+row.dataset.i];
        if (f === 'code') { if (e.type !== 'change') return; t.value = t.value.trim().toUpperCase(); it.code = t.value; it.unclear = false; }
        if (f === 'qty') { it.qty = parseInt(t.value) || 0; it.unclear = false; }
    } else if (f === 'inv') {
        t.value = t.value.replace(/\D/g, '').slice(0, 5); c.inv = t.value; checkDb(c);
    } else if (f === 'date') c.date = t.value;
    else if (f === 'unit') {
        c.unit = t.value.trim();
        if (DEP) { const a = getDepCodeForUnit(c.hotel, c.unit); if (a) { c.dep = a; el.querySelector('[data-f=dep]').value = a; } }
    } else if (f === 'hotel') {
        c.hotel = t.value; el.querySelector('datalist').innerHTML = unitOpts(c.hotel);
        if (DEP) { const a = getDepCodeForUnit(c.hotel, c.unit); if (a) { c.dep = a; el.querySelector('[data-f=dep]').value = a; } }
    } else if (f === 'dep') c.dep = t.value;
    c.edited = true; c.saveErr = '';
    if (!errors(c).length && !c.items.some(i => i.unclear)) c.include = true;
    if (f === 'inv') cards.forEach(o => o.status === 'done' && refresh(o, true));
    refresh(c);
}
$('#scList').addEventListener('input', onEdit);
$('#scList').addEventListener('change', onEdit);

function checkDb(c) {
    if (c.inv.length !== 5 || dbTaken[c.inv] !== undefined) return;
    const n = c.inv;
    fetch('php/check_invoice.php?invoice_number=' + n).then(r => r.json()).then(d => {
        dbTaken[n] = !!d.exists; cards.forEach(o => o.status === 'done' && refresh(o, true)); footer();
    }).catch(() => {});
}

// ── Clicks ───────────────────────────────────────────────────────────────────
ov.addEventListener('click', async e => {
    const b = e.target.closest('[data-a]'); if (!b) return;
    const el = b.closest('.sc-card'); const c = el && byId(+el.dataset.id);
    switch (b.dataset.a) {
        case 'close': closeScan(); break;
        case 'pick': $('#scFile').click(); break;
        case 'stop': stopped = true; cards.filter(x => x.status === 'queued').forEach(x => { x.status = 'error'; x.msg = 'Not read (stopped).'; mount(x); }); footer(); break;
        case 'filter': filter = b.dataset.k; footer(); break;
        case 'all': cards.forEach(x => { if (x.status === 'done' && !x.saved && cat(x) === 'ready') x.include = true; refresh(x, true); }); footer(); break;
        case 'zoom': lb.querySelector('img').src = b.src; lb.classList.add('on'); break;
        case 'retry': if (c) { c.status = 'queued'; stopped = false; mount(c); pump(); } break;
        case 'discard': if (c) { if (c.url) URL.revokeObjectURL(c.url); cards = cards.filter(x => x !== c); el.remove(); layout(); } break;
        case 'additem': if (c) { c.items.push({ code: '', label: '', section: '', qty: 1, unclear: false }); c.edited = true; el.querySelector('.sc-items').innerHTML = itemsHTML(c); refresh(c); } break;
        case 'delitem': if (c) { c.items.splice(+b.closest('.sc-it').dataset.i, 1); c.edited = true; el.querySelector('.sc-items').innerHTML = itemsHTML(c); refresh(c); } break;
        case 'print': if (c) printCards([c]); break;
        case 'printall': printCards(cards.filter(printable)); break;
        case 'save': await save(); break;
    }
});
lb.addEventListener('click', () => lb.classList.remove('on'));
$('#scFile').addEventListener('change', e => { addFiles(e.target.files); e.target.value = ''; });
const drop = $('#scDrop');
['dragover', 'dragenter'].forEach(n => ov.addEventListener(n, e => { e.preventDefault(); drop.classList.add('over'); }));
['dragleave', 'drop'].forEach(n => ov.addEventListener(n, e => { e.preventDefault(); drop.classList.remove('over'); }));
ov.addEventListener('drop', e => { if (e.dataTransfer?.files?.length) addFiles(e.dataTransfer.files); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && lb.classList.contains('on')) lb.classList.remove('on'); });

// ── Save ─────────────────────────────────────────────────────────────────────
async function save() {
    const list = savable(); if (!list.length || saving) return;
    if (!confirm(`Save ${list.length} invoice${list.length > 1 ? 's' : ''}? Make sure you have checked them against the photos.`)) return;
    saving = true; footer();
    const rows = list.map(c => DEP
        ? { key: c.id, inv: c.inv, hotel: c.hotel, unit: c.unit, dep: c.dep, date: c.date }
        : { key: c.id, inv: c.inv, hotel: c.hotel, unit: c.unit, date: c.date, items: c.items.map(i => ({ code: i.code, qty: i.qty })) });
    try {
        const r = await fetch('php/scan_save.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ type: MODE, rows }) });
        const t = await r.text(); let j;
        try { j = JSON.parse(t.slice(t.indexOf('{'))); } catch (x) { j = { ok: false, msg: 'Server error: ' + t.slice(0, 120) }; }
        if (!j.ok) { showPopup('error', j.msg, '', 0); }
        else {
            let bad = 0;
            j.results.forEach(x => {
                const c = byId(+x.key); if (!c) return;
                if (x.ok) { c.saved = true; dbTaken[c.inv] = true; } else { bad++; c.saveErr = x.msg; c.include = false; }
                mount(c);
            });
            // 'info' on purpose: a 'success' popup would turn into the Undo button
            showPopup(bad ? 'warning' : 'info', `${j.saved} invoice${j.saved === 1 ? '' : 's'} saved.` + (bad ? ` ${bad} could not be saved, see the red cards.` : ''), '', bad ? 0 : 6000);
        }
    } catch (e) { showPopup('error', 'Could not reach the server. Nothing was saved.', '', 0); }
    saving = false; cards.forEach(o => o.status === 'done' && refresh(o, true)); footer();
}


// ── Printing: one slip, or all of them (one invoice per page) ────────────────
const printable = c => c.status === 'done' && (c.saved || !errors(c).length);
const PCSS = `@page{size:A4;margin:12mm}*{margin:0;padding:0;box-sizing:border-box;color-scheme:light!important}
body{font-family:'Segoe UI',Arial,sans-serif;background:#fff;color:#1B2533;font-size:13px;padding:8px 10px;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.pg{page-break-after:always}.pg:last-child{page-break-after:auto}
.bar{height:8px;background:linear-gradient(90deg,#0D47A1,#2196F3);border-radius:4px;margin-bottom:22px}
.header{display:flex;justify-content:space-between;align-items:flex-start}
.brand h1{font-size:28px;letter-spacing:3px;text-transform:uppercase;color:#111;font-weight:800}
.tag{margin-top:2px;font-size:10.5px;letter-spacing:2px;color:#1565C0;font-weight:700}
.brand p{margin-top:10px;font-size:12.5px;line-height:1.55;color:#222}
.contact{text-align:right;font-size:12.5px;line-height:1.7;color:#222}.contact .web{color:#1565C0;font-weight:700}
.title-row{display:flex;justify-content:space-between;align-items:flex-end;margin:26px 0 14px;padding-bottom:10px;border-bottom:2px solid #111}
.title-row h2{font-size:26px;letter-spacing:6px;color:#111;font-weight:300;text-transform:uppercase}
.inv-no{text-align:right}.inv-no span{display:block;font-size:10.5px;letter-spacing:1.5px;color:#5B6B7F;text-transform:uppercase}.inv-no strong{font-size:24px;letter-spacing:3px;color:#111}
.meta{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:18px}
.meta div{background:#F3F3F3;border-left:4px solid #1565C0;border-radius:6px;padding:9px 12px}
.meta span{display:block;font-size:10px;letter-spacing:1.3px;text-transform:uppercase;color:#5B6B7F;font-weight:700}.meta strong{display:block;margin-top:3px;font-size:14px}
table{width:100%;border-collapse:collapse}
th{background:#111;color:#fff;padding:10px 12px;text-align:left;font-size:11.5px;letter-spacing:1px;text-transform:uppercase}
th.num,td.num{text-align:right}td{padding:9px 12px;border-bottom:1px solid #C9D6E6}tbody tr:nth-child(even) td{background:#F7F7F7}tr{page-break-inside:avoid}
td.c{font-family:Consolas,'Courier New',monospace;font-size:12px;font-weight:700}
.totals{display:flex;justify-content:flex-end;margin-top:18px;page-break-inside:avoid}
.tbx{min-width:280px;border:2px solid #111;border-radius:10px;overflow:hidden}
.trw{display:flex;justify-content:space-between;padding:8px 16px;color:#5B6B7F}
.tgr{display:flex;justify-content:space-between;align-items:center;padding:13px 16px;background:#0D47A1;color:#fff}
.tgr span{font-size:12px;letter-spacing:2px;text-transform:uppercase;font-weight:700}.tgr strong{font-size:22px}
.footer{margin-top:34px;padding-top:12px;border-top:1px solid #C9D6E6;text-align:center;color:#5B6B7F;font-size:12px}
.footer strong{display:block;color:#111;font-size:13px;margin-bottom:3px}`;

function pageHTML(c) {
    let head, rows, sum, count;
    if (DEP) {
        const d = DEP_PRICES[c.dep] || { label: c.dep, beds: '', price: 0 };
        head = '<th>Type</th><th>Description</th><th class="num">Price</th>';
        rows = `<tr><td class="c">${esc(c.dep)}</td><td>${esc(d.label)}${d.beds ? ' (' + d.beds + ' bed)' : ''}</td><td class="num"><b>${money(d.price)}</b></td></tr>`;
        sum = d.price; count = 1;
    } else {
        head = '<th>Code</th><th>Description</th><th class="num">Unit Price</th><th class="num">Qty</th><th class="num">Total</th>';
        rows = c.items.map(i => { const p = plFind(i.code); return `<tr><td class="c">${esc(i.code)}</td><td>${esc(p ? p.description : '')}</td><td class="num">${money(p ? p.price : 0)}</td><td class="num">${i.qty}</td><td class="num"><b>${money((p ? p.price : 0) * i.qty)}</b></td></tr>`; }).join('');
        sum = total(c); count = c.items.reduce((n, i) => n + (i.qty || 0), 0);
    }
    return `<section class="pg"><div class="bar"></div>
    <div class="header"><div class="brand"><h1>Laundry Care</h1><div class="tag">A FRESH START IN EVERY WASH</div><p>2 Tottenham Road<br>Parkgate<br>Cornubia</p></div>
      <div class="contact"><div class="web">www.laundrycare.co.za</div><div>donovanmark14@gmail.com</div><div>laundry_care@outlook.com</div><div>062 283 9374</div><div>069 780 0340</div></div></div>
    <div class="title-row"><h2>${DEP ? 'Departure' : 'Invoice'}</h2><div class="inv-no"><span>Invoice no</span><strong>${esc(c.inv)}</strong></div></div>
    <div class="meta"><div><span>Hotel</span><strong>${esc(c.hotel)}</strong></div><div><span>Unit</span><strong>${esc(c.unit)}</strong></div><div><span>Date received</span><strong>${esc(c.date)}</strong></div></div>
    <table><thead><tr>${head}</tr></thead><tbody>${rows}</tbody></table>
    <div class="totals"><div class="tbx"><div class="trw"><span>Total items</span><span>${count}</span></div><div class="tgr"><span>Grand Total</span><strong>${money(sum)}</strong></div></div></div>
    <div class="footer"><strong>Thank you for your business</strong>LAUNDRY CARE</div></section>`;
}

function printCards(list) {
    if (!list.length) { showPopup('warning', 'Nothing to print yet.', 'Fix the red cards first, then print.', 5000); return; }
    const win = window.open('', '_blank', 'width=1000,height=800');
    if (!win) { showPopup('warning', 'The print window was blocked.', 'Allow pop-ups for this site and try again.', 0); return; }
    win.document.write(`<!DOCTYPE html><html><head><meta charset="UTF-8"><title>${list.length === 1 ? esc(list[0].inv) : 'Invoices (' + list.length + ')'}</title><style>${PCSS}</style></head><body>${list.map(pageHTML).join('')}
    <script>addEventListener('load',function(){setTimeout(function(){onafterprint=function(){close()};print()},500)})<\/script></body></html>`);
    win.document.close();
}

window.lcScan = openScan;
})();
