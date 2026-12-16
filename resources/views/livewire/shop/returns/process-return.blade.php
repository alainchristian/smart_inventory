<div class="pr-page" style="font-family:var(--font);color:var(--text)">
<style>
.pr-page { padding-bottom:8px }
.pr-page [x-cloak] { display:none !important }

/* ── Header ── */
.pr-hdr      { display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:18px }
.pr-hdr-l    { display:flex;align-items:center;gap:14px;min-width:0 }
.pr-hdr-ico  { width:44px;height:44px;border-radius:12px;background:var(--accent-dim);color:var(--accent);display:flex;align-items:center;justify-content:center;flex-shrink:0 }
.pr-hdr-ttl  { font-size:22px;font-weight:800;letter-spacing:-.4px;margin:0;line-height:1.15 }
.pr-hdr-sub  { font-size:13px;color:var(--text-dim);margin:3px 0 0 }
.pr-back-btn { display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:9px;font-size:13px;font-weight:600;border:1.5px solid var(--border);background:var(--surface);color:var(--text-sub);text-decoration:none;transition:all var(--tr) }
.pr-back-btn:hover { color:var(--accent);border-color:var(--accent) }

/* ── Layout ── */
.pr-grid     { display:grid;grid-template-columns:minmax(0,1fr) 330px;gap:20px;align-items:start }
.pr-grid > * { min-width:0 }
.pr-side     { position:sticky;top:calc(var(--topbar-height) + 16px);display:flex;flex-direction:column;gap:14px }

/* ── Stepper (track) ── */
.pr-track    { background:var(--surface);border-radius:14px;box-shadow:var(--shadow-card);padding:18px 12px 14px;margin-bottom:18px }
.pr-track-l  { display:grid;grid-template-columns:repeat(6,minmax(0,1fr)) }
.pr-ts       { position:relative;display:flex;flex-direction:column;align-items:center;text-align:center;gap:8px;padding:0 6px;border:none;background:transparent;font-family:var(--font);cursor:default;min-width:0 }
.pr-ts.can   { cursor:pointer }
.pr-ts::before { content:'';position:absolute;top:17px;right:50%;width:100%;height:2px;background:var(--border);z-index:0 }
.pr-ts:first-child::before { display:none }
.pr-ts.done::before, .pr-ts.cur::before { background:var(--green) }
.pr-ts-dot   { position:relative;z-index:1;width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:var(--surface);border:2px solid var(--border);color:var(--text-dim);transition:all var(--tr) }
.pr-ts.done .pr-ts-dot { background:var(--green);border-color:var(--green);color:#fff }
.pr-ts.cur .pr-ts-dot  { background:var(--accent);border-color:var(--accent);color:#fff;box-shadow:0 0 0 5px var(--accent-dim) }
.pr-ts.can:hover .pr-ts-dot { box-shadow:0 0 0 5px var(--green-dim) }
.pr-ts-lbl   { font-size:12px;font-weight:700;color:var(--text-dim);line-height:1.2 }
.pr-ts.cur .pr-ts-lbl, .pr-ts.done .pr-ts-lbl { color:var(--text) }
.pr-ts-val   { font-size:11px;color:var(--text-dim);max-width:100%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:-4px }
.pr-ts.cur .pr-ts-val { color:var(--accent);font-weight:600 }
.pr-track-m  { display:none }
.pr-tm-top   { display:flex;align-items:center;gap:12px }
.pr-tm-ico   { width:40px;height:40px;border-radius:11px;background:var(--accent);color:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0 }
.pr-tm-of    { font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--accent) }
.pr-tm-ttl   { font-size:16px;font-weight:800;color:var(--text);margin-top:1px }
.pr-tm-next  { font-size:11px;color:var(--text-dim);margin-top:1px }
.pr-segs     { display:grid;grid-template-columns:repeat(6,1fr);gap:4px;margin-top:12px }
.pr-segs span { height:4px;border-radius:4px;background:var(--border) }
.pr-segs span.done { background:var(--green) }
.pr-segs span.cur  { background:var(--accent) }

/* ── Panel (one per step) ── */
.pr-panel    { background:var(--surface);border-radius:14px;box-shadow:var(--shadow-card);margin-bottom:16px }
.pr-ph       { display:flex;align-items:flex-start;gap:14px;padding:20px 22px 0 }
.pr-ph-ico   { width:42px;height:42px;border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0;background:var(--accent-dim);color:var(--accent) }
.pr-ph-ttl   { font-size:17px;font-weight:800;color:var(--text);margin:0;letter-spacing:-.2px }
.pr-ph-sub   { font-size:13px;color:var(--text-dim);margin-top:3px;line-height:1.45 }
.pr-pb       { padding:18px 22px 22px }

/* ── Linked sale ── */
.pr-salebar  { display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:12px;background:var(--surface);box-shadow:var(--shadow-card);margin-bottom:16px }
.pr-av       { width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:800;flex-shrink:0;background:var(--violet-dim);color:var(--violet) }
.pr-salebar-main { flex:1;min-width:0 }
.pr-mono     { font-family:var(--mono);font-weight:700;color:var(--text);font-size:13px }
.pr-meta     { font-size:12px;color:var(--text-dim);margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis }

/* ── Form ── */
.pr-lbl      { display:block;font-size:12px;font-weight:700;color:var(--text-sub);margin-bottom:7px }
.pr-lbl span { color:var(--red) }
.pr-field    { margin-bottom:18px }
.pr-2col     { display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:18px }
.pr-inp      { width:100%;padding:11px 13px;border:1.5px solid var(--border);border-radius:10px;font-size:14px;background:var(--surface);color:var(--text);outline:none;box-sizing:border-box;font-family:var(--font);transition:border-color var(--tr),box-shadow var(--tr) }
.pr-inp:focus { border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-dim) }
.pr-inp.ico  { padding-left:40px }
.pr-search   { position:relative }
.pr-search svg { position:absolute;left:13px;top:50%;transform:translateY(-50%);color:var(--text-dim);pointer-events:none }
.pr-hint     { font-size:12px;color:var(--text-dim);line-height:1.5 }
.pr-err      { font-size:12px;color:var(--red);margin-top:8px;font-weight:600 }
.pr-sec      { font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim);margin:0 0 10px }

/* ── Buttons ── */
.pr-btn     { display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:11px 20px;border-radius:10px;font-size:14px;font-weight:700;border:none;cursor:pointer;transition:all var(--tr);font-family:var(--font);white-space:nowrap }
.pr-btn:disabled { opacity:.45;cursor:not-allowed;box-shadow:none }
.pr-btn-pr  { background:var(--accent);color:#fff;box-shadow:0 4px 14px rgba(59,111,212,.3) }
.pr-btn-pr:hover:not(:disabled) { opacity:.9;transform:translateY(-1px) }
.pr-btn-gh  { background:var(--surface);color:var(--text-sub);border:1.5px solid var(--border) }
.pr-btn-gh:hover { color:var(--text);border-color:var(--border-hi) }
.pr-btn-gr  { background:var(--green);color:#fff;box-shadow:0 4px 14px rgba(14,158,134,.3) }
.pr-btn-gr:hover:not(:disabled) { opacity:.9;transform:translateY(-1px) }
.pr-btn-sm  { padding:7px 13px;font-size:12px;border-radius:8px }
.pr-link    { border:none;background:transparent;color:var(--accent);font-size:12px;font-weight:700;cursor:pointer;font-family:var(--font);padding:4px 2px;white-space:nowrap }
.pr-link:hover { text-decoration:underline }

/* ── Step 1: sales ── */
.pr-seg     { display:inline-flex;gap:2px;padding:3px;border-radius:10px;background:var(--bg);margin-bottom:14px;max-width:100%;overflow-x:auto;scrollbar-width:none }
.pr-seg::-webkit-scrollbar { display:none }
.pr-seg button { padding:7px 14px;border-radius:8px;font-size:12px;font-weight:700;border:none;background:transparent;color:var(--text-dim);cursor:pointer;font-family:var(--font);white-space:nowrap }
.pr-seg button.on { background:var(--surface);color:var(--text);box-shadow:0 1px 4px rgba(26,31,54,.12) }
.pr-sales   { display:flex;flex-direction:column;gap:8px;margin-top:14px }
.pr-sale    { width:100%;display:flex;align-items:center;gap:12px;padding:12px 14px;text-align:left;border:1.5px solid var(--border);border-radius:12px;background:var(--surface);cursor:pointer;font-family:var(--font);transition:all var(--tr) }
.pr-sale:hover { border-color:var(--accent);box-shadow:0 4px 14px rgba(26,31,54,.08) }
.pr-sale-main { flex:1;min-width:0 }
.pr-sale-top { display:flex;align-items:baseline;gap:8px;min-width:0 }
.pr-sale-name { font-size:14px;font-weight:700;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis }
.pr-amt     { font-size:14px;font-weight:700;font-family:var(--mono);color:var(--text);white-space:nowrap;text-align:right }
.pr-amt small { display:block;font-size:10px;font-weight:500;color:var(--text-dim);font-family:var(--font) }
.pr-chev    { color:var(--border-hi);flex-shrink:0 }
.pr-sale:hover .pr-chev { color:var(--accent) }
.pr-empty   { text-align:center;padding:36px 16px;color:var(--text-dim);font-size:13px }
.pr-empty-ico { width:48px;height:48px;border-radius:14px;background:var(--bg);color:var(--text-dim);display:inline-flex;align-items:center;justify-content:center;margin-bottom:10px }

/* ── Step 2: one row per product ── */
.pr-rows      { display:flex;flex-direction:column;gap:10px }
.pr-row       { width:100%;display:flex;align-items:center;gap:14px;padding:14px 16px;border-radius:12px;border:1.5px solid var(--border);background:var(--surface);cursor:pointer;text-align:left;font-family:var(--font);color:var(--text);transition:all var(--tr);touch-action:manipulation }
.pr-row:hover:not(:disabled) { border-color:var(--accent);box-shadow:0 4px 14px rgba(26,31,54,.08) }
.pr-row.on    { border-color:var(--accent);background:linear-gradient(0deg,var(--accent-dim),var(--accent-dim)),var(--surface) }
.pr-row:disabled { cursor:not-allowed;opacity:.55 }
.pr-row-ico   { width:42px;height:42px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:800;flex-shrink:0;background:var(--bg);color:var(--text-sub) }
.pr-row.on .pr-row-ico { background:var(--accent);color:#fff }
.pr-row-main  { display:flex;flex-direction:column;gap:3px;min-width:0;flex:1 }
.pr-row-name  { font-size:14px;font-weight:700 }
.pr-row-meta  { font-size:12px;color:var(--text-dim) }
.pr-row-pick  { font-size:12px;font-weight:600;color:var(--text);margin-top:3px }
.pr-row-side  { display:flex;flex-direction:column;align-items:flex-end;gap:4px;flex-shrink:0 }
.pr-row-amt   { font-family:var(--mono);font-size:14px;font-weight:700;white-space:nowrap }
.pr-row-amt small { font-size:10px;font-weight:400;color:var(--text-dim) }
.pr-row-edit  { font-size:12px;font-weight:700;color:var(--accent) }
.pr-row-cta   { padding:7px 14px;border-radius:8px;background:var(--accent-dim);color:var(--accent);font-size:12px;font-weight:700;white-space:nowrap }
.pr-row:hover .pr-row-cta { background:var(--accent);color:#fff }

/* ── Sheet: quantities + condition ── */
.pr-x       { border:none;background:var(--bg);color:var(--text-sub);font-size:14px;cursor:pointer;width:32px;height:32px;border-radius:9px;flex-shrink:0 }
.pr-q       { display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 0 }
.pr-q + .pr-q { border-top:1px solid var(--border) }
.pr-q-lbl   { font-size:14px;font-weight:700;color:var(--text) }
.pr-q-hint  { font-size:12px;color:var(--text-dim);margin-top:2px }
.pr-stp     { display:flex;align-items:center;border:1.5px solid var(--border);border-radius:12px;flex-shrink:0;background:var(--surface) }
.pr-stp-btn { width:44px;height:44px;border:none;background:transparent;color:var(--accent);font-size:20px;font-weight:700;cursor:pointer;font-family:var(--font);touch-action:manipulation;user-select:none;-webkit-user-select:none;display:flex;align-items:center;justify-content:center;border-radius:10px }
.pr-stp-btn:hover:not(:disabled) { background:var(--accent-dim) }
.pr-stp-btn:disabled { color:var(--border-hi);cursor:not-allowed }
.pr-stp-in  { width:56px;height:44px;border:none;text-align:center;font-size:18px;font-weight:800;font-family:var(--mono);color:var(--text);background:transparent;outline:none;padding:0 }
.pr-total   { font-size:12px;color:var(--text-dim);text-align:right;padding-bottom:4px }
.pr-cond    { display:grid;grid-template-columns:repeat(3,1fr);gap:8px }
.pr-cond-btn { padding:11px 6px;border-radius:10px;border:1.5px solid var(--border);background:var(--surface);color:var(--text-sub);font-size:12px;font-weight:700;font-family:var(--font);cursor:pointer;touch-action:manipulation;transition:all var(--tr) }
.pr-cond-btn:disabled { opacity:.4;cursor:not-allowed }
.pr-cond-btn.good    { border-color:var(--green);color:var(--green);background:var(--green-dim) }
.pr-cond-btn.partial { border-color:var(--amber);color:var(--amber);background:var(--amber-dim) }
.pr-cond-btn.full    { border-color:var(--red);color:var(--red);background:var(--red-dim) }
.pr-outc    { display:flex;flex-wrap:wrap;gap:6px;font-size:12px;font-weight:600;margin-top:12px }
.pr-outc > span { padding:4px 10px;border-radius:20px;background:var(--bg) }
.pr-outc-note { font-size:12px;color:var(--text-dim);margin-top:8px;line-height:1.45 }
.pr-est     { display:flex;align-items:center;justify-content:space-between;margin-top:16px;padding:12px 14px;border-radius:12px;background:var(--green-dim);font-size:12px;font-weight:600;color:var(--green) }
.pr-est-amt { font-family:var(--mono);font-size:17px;font-weight:800;color:var(--green) }

/* ── Damage photos ── */
.pr-photo   { display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin-top:12px }
.pr-photo-btn { display:inline-flex;align-items:center;gap:7px;padding:9px 14px;border-radius:10px;border:1.5px dashed var(--border-hi);color:var(--accent);font-size:13px;font-weight:700;cursor:pointer;background:var(--surface) }
.pr-photo-btn:hover { border-color:var(--accent);background:var(--accent-dim) }
.pr-photo-n { font-size:12px;font-weight:600;color:var(--text-sub) }

/* ── Choice cards ── */
.pr-choices { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px }
.pr-choices.three { grid-template-columns:repeat(3,minmax(0,1fr)) }
.pr-choice  { position:relative;display:flex;align-items:flex-start;gap:12px;padding:16px;border-radius:12px;border:1.5px solid var(--border);background:var(--surface);cursor:pointer;text-align:left;font-family:var(--font);color:var(--text);transition:all var(--tr);touch-action:manipulation;width:100% }
.pr-choice:hover { border-color:var(--border-hi);box-shadow:0 4px 14px rgba(26,31,54,.07) }
.pr-choice:disabled { opacity:.55;cursor:not-allowed;box-shadow:none }
.pr-choice.on { border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-dim) }
.pr-choice.big { flex-direction:column;gap:14px;padding:20px }
.pr-choice.sm  { padding:12px 14px;align-items:center }
.pr-c-ico   { width:40px;height:40px;border-radius:11px;display:flex;align-items:center;justify-content:center;flex-shrink:0 }
.pr-choice.sm .pr-c-ico { width:32px;height:32px;border-radius:9px }
.pr-c-body  { min-width:0;flex:1;padding-right:22px }
.pr-c-ttl   { font-size:14px;font-weight:700;color:var(--text);display:block }
.pr-choice.big .pr-c-ttl { font-size:16px }
.pr-c-sub   { font-size:12px;color:var(--text-dim);margin-top:4px;line-height:1.45;display:block }
.pr-check   { position:absolute;top:12px;right:12px;width:20px;height:20px;border-radius:50%;border:1.5px solid var(--border-hi);display:flex;align-items:center;justify-content:center;color:transparent;transition:all var(--tr) }
.pr-choice.sm .pr-check { top:50%;transform:translateY(-50%) }
.pr-choice.on .pr-check { background:var(--accent);border-color:var(--accent);color:#fff }
.pr-tag     { display:inline-flex;align-items:center;gap:4px;font-size:10px;font-weight:700;padding:2px 8px;border-radius:20px;background:var(--green-dim);color:var(--green);margin-top:6px }

/* ── Replacement ── */
.pr-repl     { display:flex;align-items:center;gap:14px;border:1.5px solid var(--border);border-radius:12px;padding:14px 16px;margin-bottom:10px }
.pr-repl.missing { border-style:dashed;border-color:var(--amber) }
.pr-repl-arrow { width:34px;height:34px;border-radius:50%;background:var(--violet-dim);color:var(--violet);display:flex;align-items:center;justify-content:center;flex-shrink:0 }
.pr-repl-main { flex:1;min-width:0 }
.pr-repl-for { font-size:12px;color:var(--text-dim) }
.pr-repl-for b { color:var(--text-sub) }
.pr-repl-name { font-size:15px;font-weight:700;color:var(--text);margin-top:2px }
.pr-stock    { font-size:12px;color:var(--text-sub);margin-top:4px;line-height:1.5;display:flex;flex-wrap:wrap;gap:6px }
.pr-pill     { display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:600;padding:3px 9px;border-radius:20px;white-space:nowrap }
.pr-pill.sealed { background:var(--accent-dim);color:var(--accent) }
.pr-pill.opened { background:var(--amber-dim);color:var(--amber) }
.pr-pill.none   { background:var(--bg);color:var(--text-dim) }
.pr-chips    { display:flex;flex-wrap:wrap;gap:4px;margin-top:6px }
.pr-chip     { font-size:11px;font-family:var(--mono);font-weight:600;padding:2px 7px;border-radius:6px;border:1px dashed var(--amber);color:var(--amber) }
.pr-opt      { width:100%;display:block;text-align:left;padding:13px 14px;border:1.5px solid var(--border);border-radius:12px;background:var(--surface);cursor:pointer;font-family:var(--font);margin-bottom:8px;transition:all var(--tr) }
.pr-opt:hover { border-color:var(--accent) }
.pr-opt.on   { border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-dim) }
.pr-opt-name { font-size:14px;font-weight:700;color:var(--text) }

/* ── Review (receipt) ── */
.pr-hero     { display:flex;align-items:center;justify-content:space-between;gap:14px;padding:18px 20px;border-radius:14px;margin-bottom:18px }
.pr-hero.refund   { background:var(--green-dim) }
.pr-hero.exchange { background:var(--violet-dim) }
.pr-hero-lbl { font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase }
.pr-hero-val { font-size:28px;font-weight:800;font-family:var(--mono);letter-spacing:-1px;line-height:1.1;margin-top:4px }
.pr-hero-sub { font-size:12px;color:var(--text-sub);margin-top:4px }
.pr-rv       { padding:14px 0;border-top:1px dashed var(--border-hi) }
.pr-rv-head  { display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:8px }
.pr-rv-ttl   { font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim) }
.pr-rv-line  { display:flex;justify-content:space-between;align-items:baseline;gap:12px;font-size:13px;padding:4px 0;color:var(--text-sub) }
.pr-rv-line b { color:var(--text);font-weight:700;text-align:right }
.pr-rv-val   { font-family:var(--mono);font-weight:700;color:var(--text);white-space:nowrap }

/* ── Summary (wide screens) ── */
.pr-sc       { background:var(--surface);border-radius:14px;box-shadow:var(--shadow-card);overflow:visible }
.pr-sc-top   { padding:18px 20px;border-bottom:1px solid var(--border) }
.pr-sc-lbl   { font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim) }
.pr-sc-big   { font-size:30px;font-weight:800;font-family:var(--mono);letter-spacing:-1px;line-height:1.1;margin-top:6px }
.pr-sc-big small { font-size:13px;font-weight:500;color:var(--text-dim);font-family:var(--font);letter-spacing:0 }
.pr-sc-body  { padding:14px 20px 18px }
.pr-d-row    { display:flex;align-items:center;justify-content:space-between;gap:10px;padding:7px 0;font-size:13px }
.pr-d-lbl    { color:var(--text-dim) }
.pr-d-val    { font-weight:700;color:var(--text);text-align:right }
.pr-d-val.mono { font-family:var(--mono) }
.pr-sc-items { margin-top:8px;padding-top:10px;border-top:1px solid var(--border);display:flex;flex-direction:column;gap:8px }
.pr-sc-item  { display:flex;align-items:center;gap:10px;font-size:12px }
.pr-sc-item .pr-row-ico { width:30px;height:30px;border-radius:8px;font-size:11px }

/* ── Notices ── */
.pr-al       { padding:12px 14px;border-radius:12px;display:flex;align-items:flex-start;gap:10px;font-size:13px;line-height:1.45;margin-bottom:14px }
.pr-al svg   { flex-shrink:0;margin-top:1px }
.pr-al.amber { background:var(--amber-dim);color:var(--amber) }
.pr-al.red   { background:var(--red-dim);color:var(--red) }

/* ── Bottom action bar (floats) ── */
.pr-bar      { position:sticky;bottom:12px;z-index:20;margin-top:4px;background:var(--surface);border-radius:14px;
               box-shadow:0 10px 30px rgba(26,31,54,.16), 0 0 0 1px var(--border);
               padding:12px 14px 12px 18px;display:flex;align-items:center;justify-content:space-between;gap:12px }
.pr-bar-info { min-width:0;display:flex;align-items:center;gap:12px }
.pr-bar-ico  { width:38px;height:38px;border-radius:11px;display:flex;align-items:center;justify-content:center;flex-shrink:0 }
.pr-bar-main { font-size:16px;font-weight:800;font-family:var(--mono);color:var(--text);white-space:nowrap;letter-spacing:-.3px }
.pr-bar-sub  { font-size:12px;color:var(--text-dim);white-space:nowrap;overflow:hidden;text-overflow:ellipsis }
.pr-bar-btns { display:flex;gap:8px;flex-shrink:0 }
.pr-next-lbl { font-weight:500;opacity:.85 }

@media(max-width:1100px) {
    .pr-grid { grid-template-columns:minmax(0,1fr) }
    .pr-side { display:none }
}
@media(max-width:820px) {
    .pr-track-l { display:none }
    .pr-track-m { display:block }
    .pr-track   { padding:14px 16px }
}
@media(max-width:640px) {
    .pr-hdr { margin-bottom:12px }
    .pr-hdr-ico { display:none }
    .pr-ph   { padding:16px 16px 0;gap:12px }
    .pr-ph-ico { width:36px;height:36px;border-radius:10px }
    .pr-ph-ttl { font-size:16px }
    .pr-pb   { padding:14px 16px 18px }
    .pr-2col, .pr-choices, .pr-choices.three { grid-template-columns:minmax(0,1fr) }
    .pr-choices.reasons { grid-template-columns:repeat(2,minmax(0,1fr));gap:8px }
    .pr-inp, .m-sheet .pr-inp { font-size:16px }
    .pr-choice.big { flex-direction:row;padding:16px }
    .pr-hero-val { font-size:24px }
    .pr-bar { bottom:8px;padding:10px 10px 10px 14px;gap:8px }
    .pr-bar-ico { display:none }
    .pr-bar-main { font-size:14px }
    .pr-bar-btns .pr-btn { padding:11px 14px }
    .pr-next-lbl { display:none }
    .pr-repl { flex-wrap:wrap;gap:10px;padding:12px 14px }
    .pr-repl-arrow { display:none }
    .pr-repl-main { flex-basis:100% }
    .pr-repl > .pr-btn { width:100% }
    .pr-btn-back-txt { display:none }
}
</style>

    @if($sessionBlocked)
        <x-session-gate-blocked
            :reason="$sessionBlockReason"
            :session-date="$blockedSessionDate"
            :session-id="$blockedSessionId"
        />
    @else

    @php
        // Heroicons (outline) paths
        $ic = [
            'receipt'  => 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z',
            'box'      => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
            'swap'     => 'M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4',
            'cash'     => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z',
            'user'     => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
            'check'    => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',
            'tick'     => 'M5 13l4 4L19 7',
            'phone'    => 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z',
            'card'     => 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z',
            'bank'     => 'M3 21h18M3 10h18M5 6l7-3 7 3M4 10v11m16-11v11M8 14v3m4-3v3m4-3v3',
            'debt'     => 'M16 15v-1a4 4 0 00-4-4H8m0 0l3 3m-3-3l3-3m9 14V5a2 2 0 00-2-2H6a2 2 0 00-2 2v16l4-2 4 2 4-2 4 2z',
            'gift'     => 'M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7',
            'search'   => 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z',
            'chev'     => 'M9 5l7 7-7 7',
            'warn'     => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-1.964-1.333-2.732 0L3.34 16c-.77 1.333.192 3 1.732 3z',
            'store'    => 'M3 9l1-5h16l1 5M3 9h18M3 9v11h18V9M9 20v-6h6v6',
            'truck'    => 'M9 17a2 2 0 11-4 0 2 2 0 014 0zm10 0a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10m10 0H9m4 0h2m4 0h1a1 1 0 001-1v-3.65a1 1 0 00-.22-.62l-3.48-4.35A1 1 0 0016.52 6H13',
            'tag'      => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z',
            'arrowr'   => 'M5 12h14m-7-7l7 7-7 7',
            'arrowl'   => 'M19 12H5m7-7l-7 7 7 7',
        ];
        $svg = fn ($k, $s = 18, $w = 2) => '<svg width="' . $s . '" height="' . $s . '" fill="none" stroke="currentColor" stroke-width="' . $w . '" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="' . $ic[$k] . '"/></svg>';

        $step      = (int) $currentStep;
        $sumPieces = $totals['pieces'];
        $sumRefund = $isExchange ? 0 : $totals['refund'];
        $plural    = fn ($n, $one, $many) => number_format($n) . ' ' . ($n === 1 ? $one : $many);
        $pickText  = function ($pick) use ($plural) {
            $parts = [];
            if ($pick['boxes'] > 0)  $parts[] = $plural($pick['boxes'], 'box', 'boxes');
            if ($pick['pieces'] > 0) $parts[] = $plural($pick['pieces'], 'piece', 'pieces');
            return implode(' + ', $parts);
        };
        $initials  = fn ($name) => mb_strtoupper(collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('')) ?: '?';
        $options   = collect($this->replacementOptions)->keyBy('id');
        $methodLabel = $refundMethod === 'credit_balance'
            ? 'Reduce debt'
            : ($this->refundMethodOptions[$refundMethod]['label'] ?? ucwords(str_replace('_', ' ', $refundMethod)));
        $methodIcon = ['cash' => 'cash', 'mobile_money' => 'phone', 'card' => 'card', 'bank_transfer' => 'bank', 'credit_balance' => 'debt'];
        $reasonLabel = \App\Enums\ReturnReason::tryFrom($reason)?->label() ?? $reason;
        // Plain words for the two questions: what happened, and what the customer gets
        $problemLabel = ['back' => 'Goods come back', 'wrong_item' => 'Wrong item', 'short' => 'Box was short'][$problem] ?? null;
        $goodsLabel   = $isShort ? 'Give the missing pieces' : ($isWrongItem ? 'Give the right items' : 'Another product');
        $getsLabel    = $remedy === 'money' ? 'Money back' : ($remedy === 'goods' ? $goodsLabel : null);
        $itemsWord    = $isShort ? 'missing' : ($isWrongItem ? 'wrong' : 'back');
        // Until step 4 is answered nothing is a refund or an exchange yet: show what the goods are worth
        $undecided    = $remedy === '';
        $worth        = $totals['refund'];

        $steps = [
            1 => ['Sale', 'receipt', $linkedSale?->sale_number],
            2 => ['Problem', 'warn', $step > 2 ? $problemLabel : null],
            3 => ['Items', 'box', $totals['rows'] ? $plural($sumPieces, 'piece', 'pieces') : null],
            4 => ['Customer gets', 'gift', $step > 4 ? $getsLabel : null],
            5 => ['Reason', 'user', $step > 5 ? $reasonLabel : null],
            6 => ['Check', 'check', null],
        ];
        $title = [
            1 => ['Which sale is it from?', 'Pick a day, or search by sale number, customer name or phone.'],
            2 => ['What happened?', 'Choose the one that matches what the customer says.'],
            3 => match ($problem) {
                'wrong_item' => ['Which items are wrong?', 'Tap what they bought, enter how many pieces were wrong, then say what was inside instead.'],
                'short'      => ['How many pieces are missing?', 'Tap the box they bought and enter the number of missing pieces.'],
                default      => ['What is coming back?', 'Tap a product, then set how many and their condition.'],
            },
            4 => ['What does the customer get?', 'Money back, or goods.'],
            5 => ['Reason and customer', 'Kept with the return. Contact details are optional.'],
            6 => ['Check and confirm', 'Nothing is saved until you confirm.'],
        ];
    @endphp

    @if(session()->has('error'))
        <div class="pr-al red">{!! $svg('warn', 16) !!}<span>{{ session('error') }}</span></div>
    @endif

    {{-- Header --}}
    <div class="pr-hdr m-page-head">
        <div class="pr-hdr-l">
            <div class="pr-hdr-ico">{!! $svg('swap', 20) !!}</div>
            <div>
                <h1 class="pr-hdr-ttl m-dup-title">Process Return</h1>
                <p class="pr-hdr-sub">{{ $shopName }}</p>
            </div>
        </div>
        <a href="{{ route('shop.returns.index') }}" class="pr-back-btn">{!! $svg('arrowl', 14) !!} Back to Returns</a>
    </div>

    {{-- Progress --}}
    <div class="pr-track">
        <div class="pr-track-l">
            @foreach($steps as $n => [$label, $icon, $val])
                <button type="button" class="pr-ts {{ $n < $step ? 'done can' : ($n === $step ? 'cur' : '') }}"
                        @if($n < $step) wire:click="goToStep({{ $n }})" title="Back to {{ $label }}" @else disabled @endif>
                    <span class="pr-ts-dot">{!! $n < $step ? $svg('tick', 16, 3) : $svg($icon, 16) !!}</span>
                    <span class="pr-ts-lbl">{{ $label }}</span>
                    <span class="pr-ts-val">{{ $n === $step ? 'Now' : ($val ?? ($n > $step ? 'Step ' . $n : '')) }}</span>
                </button>
            @endforeach
        </div>
        <div class="pr-track-m">
            <div class="pr-tm-top">
                <div class="pr-tm-ico">{!! $svg($steps[$step][1], 18) !!}</div>
                <div style="min-width:0">
                    <div class="pr-tm-of">Step {{ $step }} of 6</div>
                    <div class="pr-tm-ttl">{{ $steps[$step][0] }}</div>
                    @if($step < 6)<div class="pr-tm-next">Next: {{ $steps[$step + 1][0] }}</div>@endif
                </div>
            </div>
            <div class="pr-segs">@foreach($steps as $n => $x)<span class="{{ $n < $step ? 'done' : ($n === $step ? 'cur' : '') }}"></span>@endforeach</div>
        </div>
    </div>

    <div class="pr-grid">
        <div>

            {{-- Linked sale --}}
            @if($step > 1 && $linkedSale)
                <div class="pr-salebar">
                    <div class="pr-av">{{ $initials($linkedSale->customer_name ?: 'Walk in') }}</div>
                    <div class="pr-salebar-main">
                        <div style="display:flex;align-items:baseline;gap:8px;min-width:0">
                            <span style="font-size:14px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $linkedSale->customer_name ?: 'Walk-in customer' }}</span>
                        </div>
                        <div class="pr-meta"><span class="pr-mono" style="font-size:12px;font-weight:600;color:var(--text-sub)">{{ $linkedSale->sale_number }}</span> · {{ local_time($linkedSale->sale_date)->format('d M Y, H:i') }} · {{ number_format($linkedSale->total) }} RWF</div>
                    </div>
                    <button type="button" wire:click="changeSale" class="pr-link">Change</button>
                </div>
            @endif

            <div class="pr-panel">
                <div class="pr-ph">
                    <div class="pr-ph-ico">{!! $svg($steps[$step][1], 20) !!}</div>
                    <div style="min-width:0">
                        <h2 class="pr-ph-ttl">{{ $title[$step][0] }}</h2>
                        <div class="pr-ph-sub">{{ $title[$step][1] }}</div>
                    </div>
                </div>
                <div class="pr-pb">

            {{-- ── 1 · Sale ── --}}
            @if($step === 1)
                <div class="pr-seg">
                    @foreach(['today' => 'Today', 'yesterday' => 'Yesterday', 'this_week' => 'This week', 'this_month' => 'This month'] as $key => $label)
                        <button type="button" wire:click="loadSalesByPeriod('{{ $key }}')" class="{{ $salePeriod === $key && $showQuickSales ? 'on' : '' }}">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="pr-search">
                    {!! $svg('search', 16) !!}
                    <input type="text" wire:model.live.debounce.300ms="saleSearch" wire:focus="$set('showSaleSearchDropdown', true)"
                           placeholder="Sale number, customer name or phone…" class="pr-inp ico">
                </div>

                @if(count($saleSearchResults) > 0)
                    <div class="pr-sales">
                        @foreach($saleSearchResults as $result)
                            <button type="button" class="pr-sale" wire:click="selectSale({{ $result['id'] }})" wire:key="sale-{{ $result['id'] }}">
                                <span class="pr-av">{{ $initials($result['customer_name'] ?: 'Walk in') }}</span>
                                <span class="pr-sale-main">
                                    <span class="pr-sale-top"><span class="pr-sale-name">{{ $result['customer_name'] ?: 'Walk-in customer' }}</span></span>
                                    <span class="pr-meta" style="display:block"><span class="pr-mono" style="font-size:12px;font-weight:600;color:var(--text-sub)">{{ $result['sale_number'] }}</span> · {{ $result['created_at'] }} · {{ $plural($result['items_count'], 'line', 'lines') }}</span>
                                </span>
                                <span class="pr-amt">{{ number_format($result['total']) }}<small>RWF</small></span>
                                <span class="pr-chev">{!! $svg('chev', 16) !!}</span>
                            </button>
                        @endforeach
                    </div>
                @else
                    <div class="pr-empty">
                        <div class="pr-empty-ico">{!! $svg('receipt', 22) !!}</div>
                        <div style="font-weight:700;color:var(--text-sub);margin-bottom:4px">{{ $showQuickSales || strlen($saleSearch) >= 2 ? 'No sales found' : 'Find the sale' }}</div>
                        <div>{{ $showQuickSales || strlen($saleSearch) >= 2 ? 'Try another day or a different search.' : 'Pick a day above or type to search.' }}</div>
                    </div>
                @endif
            @endif

            {{-- ── 2 · What happened ── --}}
            @if($step === 2)
                @php $hasWholeBox = collect($groups)->contains(fn ($g) => $g['kind'] === 'box' && $g['short_max'] > 0); @endphp
                <div class="pr-choices three">
                    @foreach([
                        'back'       => ['swap', 'accent', 'Customer brings goods back', 'They don\'t want them, or they are faulty or damaged.'],
                        'wrong_item' => ['box', 'amber', 'Wrong item in the box', 'Some pieces in the box are not what they bought.'],
                        'short'      => ['warn', 'red', 'Box was short', 'The box had fewer pieces than it should.'],
                    ] as $pKey => $pCard)
                        @php [$pIcon, $pTone, $pTitle, $pText] = $pCard; $off = $pKey === 'short' && ! $hasWholeBox; @endphp
                        <button type="button" class="pr-choice big {{ $problem === $pKey ? 'on' : '' }}" wire:click="chooseProblem('{{ $pKey }}')" @disabled($off)>
                            <span class="pr-c-ico" style="background:var(--{{ $pTone }}-dim);color:var(--{{ $pTone }})">{!! $svg($pIcon, 20) !!}</span>
                            <span class="pr-c-body">
                                <span class="pr-c-ttl">{{ $pTitle }}</span>
                                <span class="pr-c-sub">{{ $off ? 'Only for a box bought whole. This sale has none.' : $pText }}</span>
                            </span>
                            <span class="pr-check">{!! $svg('tick', 12, 3) !!}</span>
                        </button>
                    @endforeach
                </div>
            @endif

            {{-- ── 3 · Items ── --}}
            @if($step === 3)
                @if($existingReturnWarning)
                    <div class="pr-al amber">{!! $svg('warn', 16) !!}<span>{{ $existingReturnWarning }}</span></div>
                @endif
                @if($saleAgeWarning)
                    <div class="pr-al amber">{!! $svg('warn', 16) !!}<span>This sale is over 7 days old.</span></div>
                @endif
                @if($linkedSale)
                            <div x-data="{
                                    open: false, saving: false, err: '', g: null, existing: false,
                                    boxes: 0, pieces: 0, damaged: 0, notes: '',
                                    clamp(v, lo, hi) { v = parseInt(v); if (isNaN(v)) v = 0; return Math.max(lo, Math.min(hi, v)); },
                                    short: @js($isShort),
                                    show(g, p) {
                                        this.g = g; this.err = ''; this.existing = !!p;
                                        if (p) { this.boxes = p.boxes; this.pieces = p.pieces; this.damaged = p.damaged; this.notes = p.notes || ''; }
                                        else if (this.short) { this.boxes = 0; this.pieces = 1; this.damaged = 0; this.notes = ''; }
                                        else {
                                            this.boxes = (g.kind === 'box' && g.left_boxes > 0) ? 1 : 0;
                                            this.pieces = this.boxes ? 0 : 1; this.damaged = 0; this.notes = '';
                                        }
                                        this.open = true;
                                    },
                                    canBoxes() { return ! this.short && this.g && this.g.kind === 'box' && this.g.left_boxes > 0; },
                                    maxPieces() { return this.g ? Math.max(0, this.short ? this.g.short_max : this.g.left_pieces - this.boxes * this.g.ipb) : 0; },
                                    total() { return this.g ? this.boxes * this.g.ipb + this.pieces : 0; },
                                    cond() { return this.damaged <= 0 ? 'good' : (this.damaged >= this.total() ? 'full' : 'partial'); },
                                    setBoxes(v) { const all = this.cond() === 'full'; this.boxes = this.clamp(v, 0, this.g.left_boxes); this.pieces = this.clamp(this.pieces, 0, this.maxPieces()); this.fixDamaged(all); },
                                    setPieces(v) { const all = this.cond() === 'full'; this.pieces = this.clamp(v, 0, this.maxPieces()); this.fixDamaged(all); },
                                    setDamaged(v) { this.damaged = this.clamp(v, 0, this.total()); },
                                    fixDamaged(all) { this.damaged = all && this.damaged > 0 ? this.total() : this.clamp(this.damaged, 0, this.total()); },
                                    setCond(c) {
                                        if (c === 'good') this.damaged = 0;
                                        else if (c === 'full') this.damaged = this.total();
                                        else this.damaged = this.clamp(this.damaged > 0 && this.damaged < this.total() ? this.damaged : 1, 1, Math.max(1, this.total() - 1));
                                    },
                                    estimate() { return this.g && this.g.left_pieces > 0 ? Math.round(this.g.left_value * this.total() / this.g.left_pieces) : 0; },
                                    n(v) { return Number(v).toLocaleString('en-US'); },
                                    plural(v, one, many) { return v + ' ' + (v === 1 ? one : many); },
                                    save() {
                                        if (this.total() < 1) { this.err = 'Choose at least one box or piece.'; return; }
                                        if (this.damaged > 0 && !this.notes.trim()) { this.err = 'Describe the damage.'; return; }
                                        this.saving = true;
                                        $wire.savePick(this.g.key, this.boxes, this.pieces, this.damaged, this.notes)
                                            .then(ok => { this.saving = false; if (ok) this.open = false; });
                                    },
                                    remove() { $wire.removePick(this.g.key); this.open = false; },
                                    uploading: false, photoErr: '',
                                    photoCount() { const all = $wire.photos || {}; return this.g && all[this.g.key] ? all[this.g.key].length : 0; },
                                    addPhotos(files) {
                                        if (!files || !files.length || !this.g) return;
                                        this.photoErr = ''; this.uploading = true;
                                        $wire.uploadMultiple('photos.' + this.g.key, Array.from(files).slice(0, 3),
                                            () => { this.uploading = false },
                                            () => { this.uploading = false; this.photoErr = 'The photo could not be uploaded. Try a smaller one.' });
                                    },
                                    clearPhotos() { if (this.g) $wire.clearPhotos(this.g.key); },
                                 }">

                                <div class="pr-rows">
                                    @foreach($groups as $gk => $g)
                                        @php
                                            $pick     = $picks[$gk] ?? null;
                                            $notShort = $isShort && ($g['kind'] !== 'box' || $g['short_max'] <= 0);
                                            $disabled = $g['special'] || $g['left_pieces'] <= 0 || $notShort;
                                            $jsGroup  = [
                                                'key' => $gk, 'name' => $g['name'], 'ipb' => $g['ipb'], 'kind' => $g['kind'],
                                                'left_boxes' => $g['left_boxes'], 'left_pieces' => $g['left_pieces'],
                                                'left_value' => $g['left_value'], 'sold_label' => $g['sold_label'], 'short_max' => $g['short_max'],
                                            ];
                                            $pickLabel = null;
                                            if ($pick) {
                                                $parts = [];
                                                if ($pick['boxes'] > 0) $parts[] = $pick['boxes'] . ' ' . ($pick['boxes'] === 1 ? 'box' : 'boxes');
                                                if ($pick['pieces'] > 0) $parts[] = $pick['pieces'] . ' ' . ($pick['pieces'] === 1 ? 'piece' : 'pieces');
                                                $pickLabel = implode(' + ', $parts);
                                            }
                                        @endphp
                                        <button type="button" class="pr-row {{ $pick ? 'on' : '' }}" @disabled($disabled)
                                                @if(!$disabled) x-on:click="show({{ json_encode($jsGroup) }}, {{ json_encode($pick) }})" @endif>
                                            <span class="pr-row-ico">{{ $initials($g['name']) }}</span>
                                            <span class="pr-row-main">
                                                <span class="pr-row-name">{{ $g['name'] }}</span>
                                                <span class="pr-row-meta">
                                                    {{ $g['sold_label'] }} · {{ $g['ipb'] }} pcs/box
                                                    @if($g['special'])
                                                        · <span style="color:var(--amber);font-weight:700">special sale, final</span>
                                                    @elseif($g['left_pieces'] <= 0)
                                                        · <span style="color:var(--red);font-weight:700">already returned in full</span>
                                                    @elseif($notShort)
                                                        · not sold as a whole box
                                                    @elseif($g['returned_pieces'] > 0)
                                                        · <span style="color:var(--amber);font-weight:700">{{ $g['returned_pieces'] }} pcs already returned</span>
                                                    @endif
                                                </span>
                                                @if($pick)
                                                    <span class="pr-row-pick">
                                                        {{ $pickLabel }} {{ $itemsWord }}
                                                        @if($isShort)
                                                        @elseif($pick['damaged'] > 0)
                                                            · <span style="color:var(--red)">{{ $pick['damaged'] }} {{ $pick['damaged'] === 1 ? 'piece' : 'pieces' }} damaged</span>
                                                        @else
                                                            · <span style="color:var(--green)">good condition</span>
                                                        @endif
                                                    </span>
                                                @endif
                                            </span>
                                            <span class="pr-row-side">
                                                @if($pick)
                                                    <span class="pr-row-amt">{{ number_format($totals['by_row'][$gk] ?? 0) }} <small>RWF</small></span>
                                                    <span class="pr-row-edit">Edit</span>
                                                @elseif(!$disabled)
                                                    <span class="pr-row-cta">{{ $problem === 'back' ? 'Return' : 'Select' }}</span>
                                                @endif
                                            </span>
                                        </button>
                                    @endforeach
                                </div>

                                {{-- What comes back: one small sheet per product --}}
                                <div class="m-sheet-overlay" x-show="open" x-cloak x-on:click="open = false"></div>
                                <div class="m-sheet" x-show="open" x-cloak role="dialog" aria-modal="true" aria-labelledby="pr-sheet-title"
                                     x-on:keydown.escape.window="open = false">
                                    <div class="m-sheet-handle"></div>
                                    <div class="m-sheet-head">
                                        <div style="min-width:0">
                                            <h2 class="m-sheet-title" id="pr-sheet-title" x-text="g ? g.name : ''"></h2>
                                            <div style="font-size:11px;color:var(--text-dim);margin-top:2px" x-text="g ? g.sold_label + ' · ' + g.ipb + ' pcs/box' : ''"></div>
                                        </div>
                                        <button type="button" class="pr-x m-tap" x-on:click="open = false" aria-label="Close">✕</button>
                                    </div>
                                    <div class="m-sheet-body">
                                        <template x-if="g">
                                            <div>
                                                <div class="pr-q" x-show="canBoxes()">
                                                    <div>
                                                        <div class="pr-q-lbl">Whole boxes</div>
                                                        <div class="pr-q-hint" x-text="'up to ' + g.left_boxes + ' · ' + g.ipb + ' pcs each'"></div>
                                                    </div>
                                                    <div class="pr-stp">
                                                        <button type="button" class="pr-stp-btn" x-on:click="setBoxes(boxes - 1)" :disabled="boxes <= 0" aria-label="One box less">−</button>
                                                        <input type="text" inputmode="numeric" class="pr-stp-in" :value="boxes"
                                                               x-on:change="setBoxes($event.target.value); $event.target.value = boxes" x-on:focus="$event.target.select()">
                                                        <button type="button" class="pr-stp-btn" x-on:click="setBoxes(boxes + 1)" :disabled="boxes >= g.left_boxes" aria-label="One box more">+</button>
                                                    </div>
                                                </div>

                                                <div class="pr-q">
                                                    <div>
                                                        <div class="pr-q-lbl" x-text="short ? 'Missing pieces' : (canBoxes() ? 'Loose pieces' : 'Pieces')"></div>
                                                        <div class="pr-q-hint" x-text="canBoxes() ? 'single items out of a box · up to ' + maxPieces() : 'up to ' + maxPieces()"></div>
                                                    </div>
                                                    <div class="pr-stp">
                                                        <button type="button" class="pr-stp-btn" x-on:click="setPieces(pieces - 1)" :disabled="pieces <= 0" aria-label="One piece less">−</button>
                                                        <input type="text" inputmode="numeric" class="pr-stp-in" :value="pieces"
                                                               x-on:change="setPieces($event.target.value); $event.target.value = pieces" x-on:focus="$event.target.select()">
                                                        <button type="button" class="pr-stp-btn" x-on:click="setPieces(pieces + 1)" :disabled="pieces >= maxPieces()" aria-label="One piece more">+</button>
                                                    </div>
                                                </div>

                                                <div class="pr-total" x-show="canBoxes() && boxes > 0">
                                                    <span x-text="'= ' + plural(total(), 'piece', 'pieces') + ' in all'"></span>
                                                </div>

                                                <div class="pr-q-lbl" style="margin:18px 0 8px" x-show="!short">{{ $isWrongItem ? 'Condition of the wrong pieces' : 'Condition' }}</div>
                                                <div class="pr-cond" x-show="!short">
                                                    <button type="button" class="pr-cond-btn" :class="cond() === 'good' && 'good'" x-on:click="setCond('good')">All good</button>
                                                    <button type="button" class="pr-cond-btn" :class="cond() === 'partial' && 'partial'" x-on:click="setCond('partial')" :disabled="total() < 2">Some damaged</button>
                                                    <button type="button" class="pr-cond-btn" :class="cond() === 'full' && 'full'" x-on:click="setCond('full')" :disabled="total() < 1">All damaged</button>
                                                </div>

                                                <div class="pr-q" x-show="cond() !== 'good'" style="margin-top:12px">
                                                    <div>
                                                        <div class="pr-q-lbl">Damaged pieces</div>
                                                        <div class="pr-q-hint" x-text="'of the ' + plural(total(), 'piece', 'pieces') + ' coming back'"></div>
                                                    </div>
                                                    <div class="pr-stp">
                                                        <button type="button" class="pr-stp-btn" x-on:click="setDamaged(damaged - 1)" :disabled="damaged <= 0" aria-label="One damaged less">−</button>
                                                        <input type="text" inputmode="numeric" class="pr-stp-in" :value="damaged"
                                                               x-on:change="setDamaged($event.target.value); $event.target.value = damaged" x-on:focus="$event.target.select()">
                                                        <button type="button" class="pr-stp-btn" x-on:click="setDamaged(damaged + 1)" :disabled="damaged >= total()" aria-label="One damaged more">+</button>
                                                    </div>
                                                </div>

                                                <div class="pr-outc" x-show="!short && total() > 0">
                                                    <span x-show="total() - damaged > 0" style="color:var(--green)" x-text="plural(total() - damaged, 'piece', 'pieces') + ' in good condition'"></span>
                                                    <span x-show="damaged > 0" style="color:var(--red)" x-text="plural(damaged, 'piece', 'pieces') + ' damaged'"></span>
                                                </div>
                                                <div class="pr-outc-note" x-show="boxes > 0 && damaged > pieces && damaged < total()">
                                                    A box with damaged pieces comes back opened. The shop decides under Returned Items what happens to each piece.
                                                </div>

                                                <textarea x-show="damaged > 0" x-model="notes" rows="2" class="pr-inp" style="margin-top:12px;resize:vertical"
                                                          placeholder="Describe the damage (required)…"></textarea>

                                                <div x-show="damaged > 0" class="pr-photo">
                                                    <label class="pr-photo-btn">
                                                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                                        <span x-text="uploading ? 'Uploading…' : (photoCount() ? 'Replace photos' : 'Add photos of the damage')"></span>
                                                        <input type="file" accept="image/*" multiple class="sr-only" x-on:change="addPhotos($event.target.files); $event.target.value = ''" :disabled="uploading">
                                                    </label>
                                                    <span class="pr-photo-n" x-show="photoCount() > 0">
                                                        <span x-text="photoCount() + (photoCount() === 1 ? ' photo' : ' photos')"></span>
                                                        · <button type="button" class="pr-link" style="padding:0" x-on:click="clearPhotos()">Remove</button>
                                                    </span>
                                                    <div class="pr-hint" style="flex-basis:100%">Optional, up to 3. They are kept with the returned items for whoever decides.</div>
                                                    <div x-show="photoErr" x-text="photoErr" style="flex-basis:100%;font-size:12px;font-weight:600;color:var(--red)"></div>
                                                </div>

                                                <div class="pr-est">
                                                    <span>Worth about</span>
                                                    <span class="pr-est-amt" x-text="n(estimate()) + ' RWF'"></span>
                                                </div>
                                                <div x-show="err" x-text="err" style="font-size:12px;font-weight:600;color:var(--red);margin-top:8px"></div>
                                            </div>
                                        </template>
                                    </div>
                                    <div class="m-sheet-foot">
                                        <button type="button" class="pr-btn pr-btn-gh" x-show="existing" x-on:click="remove()" style="color:var(--red)">Remove</button>
                                        <button type="button" class="pr-btn pr-btn-gh" x-show="!existing" x-on:click="open = false">Cancel</button>
                                        <button type="button" class="pr-btn pr-btn-pr" x-on:click="save()" :disabled="saving">
                                            <span x-text="saving ? 'Saving…' : 'Done'"></span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                    @if($isWrongItem && count($picks))
                        <div x-data="{ open: false, key: null, forName: '' }" style="margin-top:22px">
                            <div class="pr-sec">What was in the box instead?</div>
                            @foreach($picks as $pk => $pick)
                                @php $pg = $groups[$pk] ?? null; @endphp
                                @continue(!$pg)
                                <div class="pr-repl {{ empty($pick['actual_product_id']) ? 'missing' : '' }}" wire:key="wrong-{{ $pk }}">
                                    <span class="pr-repl-arrow">{!! $svg('swap', 15) !!}</span>
                                    <div class="pr-repl-main">
                                        <div class="pr-repl-for">Instead of <b>{{ $pg['name'] }}</b> · {{ $pickText($pick) }}</div>
                                        @if(!empty($pick['actual_product_id']))
                                            <div class="pr-repl-name">{{ $pick['actual_name'] }}</div>
                                        @else
                                            <div class="pr-repl-name" style="color:var(--amber);font-size:14px">Not chosen yet</div>
                                        @endif
                                    </div>
                                    <button type="button" class="pr-btn pr-btn-sm {{ empty($pick['actual_product_id']) ? 'pr-btn-pr' : 'pr-btn-gh' }}" x-on:click="key = @js($pk); forName = @js($pg['name']); open = true; $nextTick(() => $refs.q && $refs.q.focus())">{{ empty($pick['actual_product_id']) ? 'Choose' : 'Change' }}</button>
                                </div>
                            @endforeach

                            <div class="m-sheet-overlay" x-show="open" x-cloak x-on:click="open = false"></div>
                            <div class="m-sheet" x-show="open" x-cloak role="dialog" aria-modal="true" x-on:keydown.escape.window="open = false">
                                <div class="m-sheet-handle"></div>
                                <div class="m-sheet-head">
                                    <div style="min-width:0">
                                        <h2 class="m-sheet-title">What was in the box?</h2>
                                        <div class="pr-hint" x-text="'Instead of ' + forName"></div>
                                    </div>
                                    <button type="button" class="pr-x m-tap" x-on:click="open = false" aria-label="Close">✕</button>
                                </div>
                                <div class="m-sheet-body" style="padding-top:0">
                                    <div class="pr-search" style="position:sticky;top:0;background:var(--surface);padding:10px 0;z-index:1">
                                        {!! $svg('search', 16) !!}
                                        <input type="text" x-ref="q" wire:model.live.debounce.300ms="actualSearch" class="pr-inp ico" placeholder="Search product, SKU or barcode…">
                                    </div>
                                    @forelse($this->actualResults as $a)
                                        <button type="button" class="pr-opt" wire:key="actual-{{ $a->id }}" x-on:click="$wire.chooseActual(key, {{ $a->id }}); open = false">
                                            <div class="pr-opt-name">{{ $a->name }}</div>
                                            <div class="pr-hint">{{ $a->sku }}</div>
                                        </button>
                                    @empty
                                        <div class="pr-empty">No product matches.</div>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    @endif
                @endif
            @endif

            {{-- ── 4 · What the customer gets ── --}}
            @if($step === 4)
                <div class="pr-choices" style="margin-bottom:20px">
                    <button type="button" class="pr-choice big {{ $remedy === 'money' ? 'on' : '' }}" wire:click="chooseRemedy('money')">
                        <span class="pr-c-ico" style="background:var(--green-dim);color:var(--green)">{!! $svg('cash', 20) !!}</span>
                        <span class="pr-c-body">
                            <span class="pr-c-ttl">Money back</span>
                            <span class="pr-c-sub">About {{ number_format($worth) }} RWF {{ $isShort ? 'for the missing pieces' : ($isWrongItem ? 'for the pieces they did not get' : 'for what they bring back') }}.</span>
                        </span>
                        <span class="pr-check">{!! $svg('tick', 12, 3) !!}</span>
                    </button>
                    <button type="button" class="pr-choice big {{ $remedy === 'goods' ? 'on' : '' }}" wire:click="chooseRemedy('goods')">
                        <span class="pr-c-ico" style="background:var(--violet-dim);color:var(--violet)">{!! $svg($isShort || $isWrongItem ? 'box' : 'swap', 20) !!}</span>
                        <span class="pr-c-body">
                            <span class="pr-c-ttl">{{ $goodsLabel }}</span>
                            <span class="pr-c-sub">{{ $isShort ? 'They get the pieces that were not in the box. No money moves.' : ($isWrongItem ? 'They get what they paid for, same quantity. No money moves.' : 'Something else of the same value. No money moves.') }}</span>
                        </span>
                        <span class="pr-check">{!! $svg('tick', 12, 3) !!}</span>
                    </button>
                </div>
                @if($remedy === 'money')
                    <div class="pr-sec">How is the money paid back?</div>
                @elseif($remedy === 'goods' && $problem === 'back')
                    <div class="pr-hint" style="margin-bottom:16px">Different price? Choose "Money back" instead, then sell the new product at the till.</div>
                @endif
            @endif

            {{-- ── 4 · Refund method ── --}}
            @if($step === 4 && $remedy === 'money')
                <div class="pr-choices">
                    @foreach($this->refundMethodOptions as $val => $opt)
                        <button type="button" class="pr-choice {{ $refundMethod === $val ? 'on' : '' }}" wire:click="$set('refundMethod', '{{ $val }}')">
                            <span class="pr-c-ico" style="background:var(--accent-dim);color:var(--accent)">{!! $svg($methodIcon[$val] ?? 'cash', 18) !!}</span>
                            <span class="pr-c-body">
                                <span class="pr-c-ttl">{{ $opt['label'] }}</span>
                                @if($opt['paid_with'])<span class="pr-tag">{!! $svg('tick', 10, 3) !!} Paid this way</span>@endif
                            </span>
                            <span class="pr-check">{!! $svg('tick', 12, 3) !!}</span>
                        </button>
                    @endforeach
                    @if($this->creditRefundAvailable > 0)
                        <button type="button" class="pr-choice {{ $refundMethod === 'credit_balance' ? 'on' : '' }}" wire:click="$set('refundMethod', 'credit_balance')">
                            <span class="pr-c-ico" style="background:var(--amber-dim);color:var(--amber)">{!! $svg('debt', 18) !!}</span>
                            <span class="pr-c-body">
                                <span class="pr-c-ttl">Reduce debt</span>
                                <span class="pr-c-sub">Off the {{ number_format($this->creditRefundAvailable) }} RWF owed to this shop. No money paid out.</span>
                            </span>
                            <span class="pr-check">{!! $svg('tick', 12, 3) !!}</span>
                        </button>
                    @endif
                </div>
                @error('refundMethod') <div class="pr-err">{{ $message }}</div> @enderror
            @endif

            {{-- ── 4 · Replacement ── --}}
            @if($step === 4 && $isExchange)
                <div x-data="{ open: false, key: null, forName: '', q: '',
                        show(k, n) { this.key = k; this.forName = n; this.q = ''; this.open = true; $nextTick(() => this.$refs.q && this.$refs.q.focus()) },
                        hit(t) { return !this.q.trim() || t.includes(this.q.trim().toLowerCase()) } }">
                    @if($this->shopWarehouse || $isWrongItem || $isShort)
                        <div class="pr-sec">{{ $isWrongItem ? 'Where do the right ones come from?' : ($isShort ? 'Where do the pieces come from?' : 'Where does it come from?') }}</div>
                        <div class="pr-choices" style="margin-bottom:20px">
                            <button type="button" class="pr-choice sm {{ $replacementSource === 'shop' ? 'on' : '' }}" wire:click="$set('replacementSource','shop')">
                                <span class="pr-c-ico" style="background:var(--accent-dim);color:var(--accent)">{!! $svg('store', 16) !!}</span>
                                <span class="pr-c-body"><span class="pr-c-ttl">This shop</span></span>
                                <span class="pr-check">{!! $svg('tick', 12, 3) !!}</span>
                            </button>
                            @if($this->shopWarehouse)
                                <button type="button" class="pr-choice sm {{ $replacementSource === 'warehouse' ? 'on' : '' }}" wire:click="$set('replacementSource','warehouse')">
                                    <span class="pr-c-ico" style="background:var(--violet-dim);color:var(--violet)">{!! $svg('box', 16) !!}</span>
                                    <span class="pr-c-body"><span class="pr-c-ttl">{{ $this->shopWarehouse->name }}</span></span>
                                    <span class="pr-check">{!! $svg('tick', 12, 3) !!}</span>
                                </button>
                            @endif
                            @if($isWrongItem || $isShort)
                                <button type="button" class="pr-choice sm {{ $replacementSource === 'mixed_box' ? 'on' : '' }}" wire:click="$set('replacementSource','mixed_box')">
                                    <span class="pr-c-ico" style="background:var(--amber-dim);color:var(--amber)">{!! $svg('swap', 16) !!}</span>
                                    <span class="pr-c-body"><span class="pr-c-ttl">{{ $isShort ? 'Found here' : 'Found in a mixed box' }}</span><span class="pr-c-sub">{{ $isShort ? 'The missing pieces turned up in another box or on a shelf. Stock stays the same.' : 'They were inside another box here: swap them over. Stock stays the same.' }}</span></span>
                                    <span class="pr-check">{!! $svg('tick', 12, 3) !!}</span>
                                </button>
                            @endif
                        </div>
                    @endif

                    <div class="pr-sec">{{ $isShort || $isWrongItem ? 'The customer gets' : 'Which product do they take?' }}</div>
                    @if($isShort || $isWrongItem)
                        @foreach($picks as $pk => $pick)
                            @php
                                $pg    = $groups[$pk] ?? null;
                                $right = $pg ? ($options[$pg['product_id']] ?? null) : null;
                            @endphp
                            @continue(!$pg)
                            <div class="pr-repl" wire:key="gets-{{ $pk }}">
                                <span class="pr-repl-arrow">{!! $svg('box', 15) !!}</span>
                                <div class="pr-repl-main">
                                    <div class="pr-repl-name">{{ $pickText($pick) }} of {{ $pg['name'] }}</div>
                                    @if($replacementSource !== 'mixed_box')
                                        <div class="pr-hint">{{ $right ? number_format($right['pieces']) . ' pcs' : 'No stock' }} {{ $replacementSource === 'warehouse' ? 'at the warehouse' : 'at this shop' }}</div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    @else
                    @foreach($picks as $pk => $pick)
                        @php
                            $pg  = $groups[$pk] ?? null;
                            $sel = $options[$pick['replacement_product_id'] ?? 0] ?? null;
                        @endphp
                        @continue(!$pg)
                        <div class="pr-repl {{ $sel ? '' : 'missing' }}" wire:key="repl-{{ $pk }}">
                            <span class="pr-repl-arrow">{!! $svg('swap', 15) !!}</span>
                            <div class="pr-repl-main">
                                <div class="pr-repl-for">In place of <b>{{ $pg['name'] }}</b> · {{ $pickText($pick) }}</div>
                                @if($sel)
                                    <div class="pr-repl-name">{{ $sel['name'] }}</div>
                                    <div class="pr-stock">
                                        <span class="pr-pill {{ $sel['sealed'] ? 'sealed' : 'none' }}">{!! $svg('box', 11) !!} {{ $sel['sealed'] ? $plural($sel['sealed'], 'sealed box', 'sealed boxes') . ' · ' . $sel['ipb'] . ' pcs each' : 'No sealed box' }}</span>
                                        @if(count($sel['opened']))<span class="pr-pill opened">{{ $plural(count($sel['opened']), 'opened box', 'opened boxes') }}</span>@endif
                                    </div>
                                    @if(count($sel['opened']))
                                        <div class="pr-chips">@foreach(array_slice($sel['opened'], 0, 8) as $pcs)<span class="pr-chip">{{ $pcs }} pcs</span>@endforeach @if(count($sel['opened']) > 8)<span class="pr-hint">+{{ count($sel['opened']) - 8 }} more</span>@endif</div>
                                    @endif
                                @else
                                    <div class="pr-repl-name" style="color:var(--amber);font-size:14px">Not chosen yet</div>
                                @endif
                            </div>
                            <button type="button" class="pr-btn pr-btn-sm {{ $sel ? 'pr-btn-gh' : 'pr-btn-pr' }}" x-on:click="show(@js($pk), @js($pg['name']))">{{ $sel ? 'Change' : 'Choose' }}</button>
                        </div>
                    @endforeach
                    @endif

                    @if($replacementSource === 'warehouse' && $this->shopWarehouse)
                        <div class="pr-sec" style="margin-top:20px">How the customer gets it</div>
                        <div class="pr-choices" style="margin-bottom:16px">
                            <button type="button" class="pr-choice sm {{ $fulfillmentMethod === 'pickup' ? 'on' : '' }}" wire:click="$set('fulfillmentMethod','pickup')">
                                <span class="pr-c-ico" style="background:var(--accent-dim);color:var(--accent)">{!! $svg('user', 16) !!}</span>
                                <span class="pr-c-body"><span class="pr-c-ttl">Pickup at the warehouse</span></span>
                                <span class="pr-check">{!! $svg('tick', 12, 3) !!}</span>
                            </button>
                            <button type="button" class="pr-choice sm {{ $fulfillmentMethod === 'transporter' ? 'on' : '' }}" wire:click="$set('fulfillmentMethod','transporter')">
                                <span class="pr-c-ico" style="background:var(--accent-dim);color:var(--accent)">{!! $svg('truck', 16) !!}</span>
                                <span class="pr-c-body"><span class="pr-c-ttl">Transporter</span></span>
                                <span class="pr-check">{!! $svg('tick', 12, 3) !!}</span>
                            </button>
                        </div>
                        @if($fulfillmentMethod === 'transporter')
                            <div class="pr-field">
                                <label class="pr-lbl">Transporter <span>*</span></label>
                                <select wire:model.live="fulfillmentTransporterId" class="pr-inp">
                                    <option value="">Choose a transporter…</option>
                                    @foreach($this->transporters as $t)
                                        <option value="{{ $t->id }}">{{ $t->name }}{{ $t->company_name ? ' (' . $t->company_name . ')' : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="pr-field" style="margin-bottom:0">
                            <label class="pr-lbl">Note for the warehouse</label>
                            <input type="text" wire:model.blur="fulfillmentNotes" class="pr-inp" placeholder="Optional">
                            <div class="pr-hint" style="margin-top:6px">The warehouse hands it over with a signature. Give the customer the pickup code shown after saving.</div>
                        </div>
                    @endif

                    {{-- Product picker: sealed boxes, opened boxes and the pieces in each --}}
                    <div class="m-sheet-overlay" x-show="open" x-cloak x-on:click="open = false"></div>
                    <div class="m-sheet" x-show="open" x-cloak role="dialog" aria-modal="true" x-on:keydown.escape.window="open = false">
                        <div class="m-sheet-handle"></div>
                        <div class="m-sheet-head">
                            <div style="min-width:0">
                                <h2 class="m-sheet-title">Choose the replacement</h2>
                                <div class="pr-hint" x-text="'In place of ' + forName"></div>
                            </div>
                            <button type="button" class="pr-x m-tap" x-on:click="open = false" aria-label="Close">✕</button>
                        </div>
                        <div class="m-sheet-body" style="padding-top:0">
                            <div class="pr-search" style="position:sticky;top:0;background:var(--surface);padding:10px 0;z-index:1">
                                {!! $svg('search', 16) !!}
                                <input type="text" x-ref="q" x-model="q" class="pr-inp ico" placeholder="Search product or SKU…">
                            </div>
                            @if($options->isEmpty())
                                <div class="pr-empty">Nothing in stock {{ $replacementSource === 'warehouse' ? 'at the warehouse' : 'at this shop' }}.</div>
                            @else
                                @foreach($options as $o)
                                    <button type="button" class="pr-opt" wire:key="opt-{{ $replacementSource }}-{{ $o['id'] }}"
                                            x-show="hit(@js(mb_strtolower($o['name'] . ' ' . $o['sku'])))"
                                            :class="key && $wire.picks[key] && $wire.picks[key].replacement_product_id == {{ $o['id'] }} ? 'on' : ''"
                                            x-on:click="$wire.chooseReplacement(key, {{ $o['id'] }}); open = false">
                                        <div class="pr-opt-name">{{ $o['name'] }}</div>
                                        <div class="pr-stock">
                                            <span class="pr-pill {{ $o['sealed'] ? 'sealed' : 'none' }}">{!! $svg('box', 11) !!} {{ $o['sealed'] ? $plural($o['sealed'], 'sealed box', 'sealed boxes') . ' · ' . $o['ipb'] . ' pcs each' : 'No sealed box' }}</span>
                                            @if(count($o['opened']))<span class="pr-pill opened">{{ $plural(count($o['opened']), 'opened box', 'opened boxes') }}</span>@endif
                                        </div>
                                        @if(count($o['opened']))
                                            <div class="pr-chips">@foreach(array_slice($o['opened'], 0, 8) as $pcs)<span class="pr-chip">{{ $pcs }} pcs</span>@endforeach @if(count($o['opened']) > 8)<span class="pr-hint">+{{ count($o['opened']) - 8 }} more</span>@endif</div>
                                        @endif
                                    </button>
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>
            @endif

            {{-- ── 5 · Customer & reason ── --}}
            @if($step === 5)
                <div class="pr-sec">Reason</div>
                @if($problem === 'back')
                    <div class="pr-choices three reasons" style="margin-bottom:22px">
                        @foreach(array_filter($returnReasons, fn ($c) => ! in_array($c->value, ['wrong_item', 'short_box'], true)) as $reasonCase)
                            <button type="button" class="pr-choice sm {{ $reason === $reasonCase->value ? 'on' : '' }}" wire:click="$set('reason', '{{ $reasonCase->value }}')">
                                <span class="pr-c-body"><span class="pr-c-ttl" style="font-size:13px">{{ $reasonCase->label() }}</span></span>
                                <span class="pr-check">{!! $svg('tick', 12, 3) !!}</span>
                            </button>
                        @endforeach
                    </div>
                @else
                    <div class="pr-hint" style="margin-bottom:22px"><b style="color:var(--text)">{{ $reasonLabel }}</b> · already filled in from "What happened?"</div>
                @endif
                <div class="pr-sec">Customer</div>
                <div class="pr-2col">
                    <div>
                        <label class="pr-lbl">Name</label>
                        <input type="text" wire:model.blur="customerName" placeholder="Optional" class="pr-inp">
                    </div>
                    <div>
                        <label class="pr-lbl">Phone</label>
                        <input type="tel" wire:model.blur="customerPhone" placeholder="Optional" class="pr-inp">
                    </div>
                </div>
                <div class="pr-field" style="margin-bottom:0">
                    <label class="pr-lbl">Notes</label>
                    <textarea wire:model.blur="notes" rows="3" placeholder="Anything the owner should know (optional)" class="pr-inp" style="resize:vertical"></textarea>
                </div>
            @endif

            {{-- ── 6 · Review ── --}}
            @if($step === 6)
                @if($this->holdNotice)
                    <div class="pr-al amber">{!! $svg('warn', 16) !!}<span>{{ $this->holdNotice }}</span></div>
                @endif

                @php
                    $names = fn (string $field) => collect($picks)->map(function ($pick, $pk) use ($groups, $options, $pickText, $field) {
                        $pg = $groups[$pk] ?? null;
                        if (! $pg) {
                            return null;
                        }
                        $name = match ($field) {
                            'actual'      => $pick['actual_name'] ?? '—',
                            'replacement' => $options[$pick['replacement_product_id'] ?? 0]['name'] ?? '—',
                            default       => $pg['name'],
                        };
                        return $field === 'replacement' ? $name . ' (in place of ' . $pg['name'] . ')' : $pickText($pick) . ' of ' . $name;
                    })->filter()->implode(', ');
                    $from = $replacementSource === 'mixed_box' ? ($isShort ? 'from where they were found here' : 'from the mixed box')
                        : ($replacementSource === 'warehouse' && $this->shopWarehouse ? 'from ' . $this->shopWarehouse->name : 'from this shop');
                    $todo = [];
                    if ($isShort) {
                        $todo[] = 'Nothing comes back from the customer.';
                    } else {
                        $todo[] = 'Take back ' . $names($isWrongItem ? 'actual' : 'bought') . '.';
                    }
                    if ($this->holdNotice) {
                        $todo[] = 'Wait for the owner to approve before you give anything.';
                    }
                    if (! $isExchange) {
                        $todo[] = $refundMethod === 'credit_balance'
                            ? 'Take ' . number_format($sumRefund) . ' RWF off what they owe. Pay nothing out.'
                            : 'Pay the customer ' . number_format($sumRefund) . ' RWF by ' . $methodLabel . '.';
                    } elseif ($replacementSource === 'warehouse' && $this->shopWarehouse) {
                        $todo[] = 'Give the customer the pickup code. ' . $this->shopWarehouse->name . ' hands over ' . $names($isShort || $isWrongItem ? 'bought' : 'replacement') . '.';
                    } else {
                        $todo[] = 'Give ' . $names($isShort || $isWrongItem ? 'bought' : 'replacement') . ' ' . $from . '.';
                    }
                @endphp
                <div class="pr-hero {{ $isExchange ? 'exchange' : 'refund' }}">
                    <div style="min-width:0">
                        <div class="pr-hero-lbl" style="color:{{ $isExchange ? 'var(--violet)' : 'var(--green)' }}">{{ $problemLabel }} · {{ $getsLabel }}</div>
                        <div class="pr-hero-val" style="color:{{ $isExchange ? 'var(--violet)' : 'var(--green)' }}">
                            @if($isExchange){{ $plural($sumPieces, 'piece', 'pieces') }}@else{{ number_format($sumRefund) }} <span style="font-size:14px;font-weight:600">RWF</span>@endif
                        </div>
                        <div class="pr-hero-sub">{{ $isExchange ? 'No money moves.' : 'Estimate: the exact amount is confirmed on saving.' }}</div>
                    </div>
                    <span class="pr-c-ico" style="width:48px;height:48px;border-radius:14px;background:var(--surface);color:{{ $isExchange ? 'var(--violet)' : 'var(--green)' }}">{!! $svg($isExchange ? 'swap' : 'cash', 22) !!}</span>
                </div>

                <div class="pr-sec">What to do</div>
                <ol style="margin:0 0 18px;padding-left:20px;font-size:14px;line-height:1.7;color:var(--text)">
                    @foreach($todo as $line)<li>{{ $line }}</li>@endforeach
                </ol>

                <div class="pr-rv">
                    <div class="pr-rv-head"><span class="pr-rv-ttl">{{ $isShort ? 'Missing from the box' : 'Coming back' }}</span><button type="button" class="pr-link" wire:click="goToStep(3)">Edit</button></div>
                    @foreach($picks as $pk => $pick)
                        @php $pg = $groups[$pk] ?? null; $sel = $options[$pick['replacement_product_id'] ?? 0] ?? null; @endphp
                        @continue(!$pg)
                        <div class="pr-sc-item" style="padding:6px 0">
                            <span class="pr-row-ico" style="width:34px;height:34px;border-radius:9px;font-size:11px">{{ $initials($pg['name']) }}</span>
                            <div style="flex:1;min-width:0">
                                <div style="font-size:13px;font-weight:700;color:var(--text)">{{ $pg['name'] }}</div>
                                <div class="pr-hint">{{ $pickText($pick) }}@if($isShort) · missing @elseif($pick['damaged'] > 0) · <span style="color:var(--red);font-weight:600">{{ $plural($pick['damaged'], 'piece', 'pieces') }} damaged</span>@else · <span style="color:var(--green);font-weight:600">good condition</span>@endif
                                    @if($isShort)
                                    @elseif($isWrongItem) · it was <b style="color:var(--amber)">{{ $pick['actual_name'] ?? '—' }}</b>
                                    @elseif($isExchange) · for <b style="color:var(--violet)">{{ $sel['name'] ?? '—' }}</b>@endif</div>
                            </div>
                            @if(!$isExchange)<span class="pr-rv-val">{{ number_format($totals['by_row'][$pk] ?? 0) }}</span>@endif
                        </div>
                    @endforeach
                    <div class="pr-hint" style="margin-top:8px">{{ $isShort ? 'Nothing comes back, so nothing waits under Returned Items.' : ($isExchange && $isWrongItem && $replacementSource === 'mixed_box' ? 'Put these into the box the right ones came from. Stock stays the same.' : 'Returned pieces wait under Returned Items for a decision: back in stock, sell as is, send to the warehouse, or dismiss.') }}</div>
                </div>

                <div class="pr-rv">
                    <div class="pr-rv-head"><span class="pr-rv-ttl">{{ $isExchange ? 'Hand-over' : 'Money back' }}</span><button type="button" class="pr-link" wire:click="goToStep(4)">Edit</button></div>
                    @if($isExchange)
                        <div class="pr-rv-line"><span>Given from</span><b>{{ $replacementSource === 'mixed_box' ? ($isShort ? 'Found here' : 'A mixed box here') : ($replacementSource === 'warehouse' && $this->shopWarehouse ? $this->shopWarehouse->name : 'This shop') }}</b></div>
                        @if($replacementSource === 'warehouse' && $this->shopWarehouse)
                            <div class="pr-rv-line"><span>Hand-over</span><b>{{ $fulfillmentMethod === 'transporter' ? 'Transporter' : 'Pickup at the warehouse' }}</b></div>
                        @endif
                    @else
                        <div class="pr-rv-line"><span>Method</span><b>{{ $methodLabel }}</b></div>
                        <div class="pr-rv-line"><span>Amount (estimate)</span><span class="pr-rv-val" style="color:var(--green)">{{ number_format($sumRefund) }} RWF</span></div>
                    @endif
                </div>

                <div class="pr-rv" style="padding-bottom:0">
                    <div class="pr-rv-head"><span class="pr-rv-ttl">Reason & customer</span><button type="button" class="pr-link" wire:click="goToStep(5)">Edit</button></div>
                    <div class="pr-rv-line"><span>Reason</span><b>{{ $reasonLabel }}</b></div>
                    <div class="pr-rv-line"><span>Customer</span><b>{{ trim($customerName) !== '' ? $customerName : 'Walk-in' }}{{ trim($customerPhone) !== '' ? ' · ' . $customerPhone : '' }}</b></div>
                    @if(trim((string) $notes) !== '')
                        <div class="pr-rv-line"><span>Notes</span><b style="font-weight:500">{{ $notes }}</b></div>
                    @endif
                </div>
            @endif

                </div>
            </div>
        </div>

        {{-- Summary (wide screens) --}}
        <div class="pr-side">
            <div class="pr-sc">
                <div class="pr-sc-top">
                    <div class="pr-sc-lbl">{{ $undecided ? 'Worth about' : ($isExchange ? 'Customer gets goods' : 'Money back (estimate)') }}</div>
                    <div class="pr-sc-big" style="color:{{ $isExchange ? 'var(--violet)' : ($undecided || $sumRefund <= 0 ? 'var(--text-dim)' : 'var(--green)') }}">
                        @if($isExchange){{ number_format($sumPieces) }} <small>pieces</small>@else{{ number_format($sumRefund) }} <small>RWF</small>@endif
                    </div>
                </div>
                <div class="pr-sc-body">
                    @if($totals['rows'] > 0)
                        <div class="pr-d-row"><span class="pr-d-lbl">Pieces {{ $itemsWord }}</span><span class="pr-d-val mono">{{ number_format($sumPieces) }}</span></div>
                        @if(! $isShort)<div class="pr-d-row"><span class="pr-d-lbl">In good condition</span><span class="pr-d-val mono" style="color:var(--green)">{{ number_format($totals['good']) }}</span></div>@endif
                        @if($totals['damaged'] > 0)
                            <div class="pr-d-row"><span class="pr-d-lbl">Damaged</span><span class="pr-d-val mono" style="color:var(--red)">{{ number_format($totals['damaged']) }}</span></div>
                        @endif
                        @if($step > 3 && $remedy === 'money')
                            <div class="pr-d-row"><span class="pr-d-lbl">Paid back by</span><span class="pr-d-val">{{ $methodLabel }}</span></div>
                        @endif
                        <div class="pr-sc-items">
                            @foreach($picks as $pk => $pick)
                                @php $pg = $groups[$pk] ?? null; @endphp
                                @continue(!$pg)
                                <div class="pr-sc-item">
                                    <span class="pr-row-ico">{{ $initials($pg['name']) }}</span>
                                    <div style="flex:1;min-width:0">
                                        <div style="font-weight:700;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $pg['name'] }}</div>
                                        <div class="pr-hint">{{ $pickText($pick) }}</div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        @if($this->holdNotice)
                            <div class="pr-al amber" style="margin:14px 0 0;font-size:12px">{!! $svg('warn', 14) !!}<span>{{ $this->holdNotice }}</span></div>
                        @endif
                    @else
                        <div class="pr-empty" style="padding:18px 6px">
                            <div class="pr-empty-ico">{!! $svg('box', 20) !!}</div>
                            <div>Choose the items to see the summary.</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Floating action bar --}}
    <div class="pr-bar">
        <div class="pr-bar-info">
            @if($totals['rows'] > 0)
                <span class="pr-bar-ico" style="background:{{ $isExchange ? 'var(--violet-dim)' : 'var(--green-dim)' }};color:{{ $isExchange ? 'var(--violet)' : 'var(--green)' }}">{!! $svg($isExchange ? 'swap' : 'cash', 18) !!}</span>
                <div style="min-width:0">
                    <div class="pr-bar-main" style="color:{{ $isExchange ? 'var(--violet)' : 'var(--green)' }}">{{ $isExchange ? $plural($sumPieces, 'piece', 'pieces') : number_format($sumRefund) . ' RWF' }}</div>
                    <div class="pr-bar-sub">{{ $getsLabel ?? $plural($sumPieces, 'piece', 'pieces') . ' ' . $itemsWord }}{{ $this->holdNotice ? ' · needs the owner' : '' }}</div>
                </div>
            @else
                <div class="pr-bar-sub">{{ $step === 1 ? 'Choose a sale to start' : 'Nothing chosen yet' }}</div>
            @endif
        </div>
        <div class="pr-bar-btns">
            @if($step > 1)
                <button type="button" class="pr-btn pr-btn-gh" wire:click="previousStep" aria-label="Back">{!! $svg('arrowl', 15) !!}<span class="pr-btn-back-txt">Back</span></button>
            @endif
            @if($step === 6)
                <button type="button" class="pr-btn pr-btn-gr" wire:click="submitReturn" wire:loading.attr="disabled" wire:target="submitReturn">
                    <span wire:loading.remove wire:target="submitReturn" style="display:inline-flex;align-items:center;gap:7px">{!! $svg('tick', 15, 3) !!} {{ $this->holdNotice ? 'Send to the owner' : 'Confirm return' }}</span>
                    <span wire:loading wire:target="submitReturn" style="display:none">Saving…</span>
                </button>
            @elseif($step > 1)
                <button type="button" class="pr-btn pr-btn-pr" wire:click="nextStep" @disabled(($step === 2 && $problem === '') || ($step === 3 && count($picks) === 0) || ($step === 4 && $remedy === ''))>
                    Continue<span class="pr-next-lbl">to {{ $steps[$step + 1][0] }}</span> {!! $svg('arrowr', 15, 2.5) !!}
                </button>
            @endif
        </div>
    </div>

    @endif

</div>
