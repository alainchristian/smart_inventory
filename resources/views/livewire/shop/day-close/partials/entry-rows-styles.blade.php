{{--
    Several entries per form (add expense / withdrawal / deposit), one record
    per line at every width. Prefix rw-. The columns come from --rw-cols and
    their smallest total from --rw-min; a narrower form (phones) scrolls the
    lines sideways, like the app's tables.
--}}
@once
<style>
.rw-form   { container-type:inline-size;font-family:var(--font); }
/* Show / hide optional columns */
.rw-columns { display:flex;justify-content:flex-end;gap:6px;margin-bottom:10px; }
.rw-icon    { position:relative;width:34px;height:34px;border:1.5px solid var(--border);border-radius:var(--rsm);background:var(--surface);
              color:var(--text-dim);cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all var(--tr); }
.rw-icon:hover { color:var(--text);border-color:var(--text-dim); }
.rw-icon.on    { background:var(--accent-dim);border-color:var(--accent);color:var(--accent); }
.rw-icon::after { content:attr(data-tip);position:absolute;top:calc(100% + 6px);right:0;z-index:5;padding:5px 9px;border-radius:var(--rsm);
                  background:var(--text);color:var(--surface);font-size:11px;font-weight:600;white-space:nowrap;opacity:0;pointer-events:none;
                  transition:opacity var(--tr); }
.rw-icon:focus-visible::after { opacity:1; }
@media (hover:hover) { .rw-icon:hover::after { opacity:1; } }
.rw-labels, .rw-line { display:grid;grid-template-columns:var(--rw-cols);gap:6px;align-items:center; }
.rw-labels { margin-bottom:6px;font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;color:var(--text-dim); }
/* The padding keeps the focus ring from being clipped by the scroll box */
.rw-scroll { overflow-x:auto;-webkit-overflow-scrolling:touch;margin:0 -4px;padding:4px 4px 0; }
.rw-inner  { min-width:var(--rw-min); }
.rw-record { margin-bottom:8px; }
.rw-field  { min-width:0; }
.rw-input  { width:100%;height:38px;padding:0 10px;border:1.5px solid var(--border);border-radius:var(--rsm);font-size:13px;background:var(--surface);
             color:var(--text);outline:none;box-sizing:border-box;font-family:var(--font);transition:border-color var(--tr); }
.rw-input:focus    { border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-dim); }
.rw-input:disabled { color:var(--text-dim);cursor:not-allowed;opacity:.5; }
.rw-input.bad      { border-color:var(--red); }
.rw-x      { width:30px;padding:0;height:32px;border:none;border-radius:var(--rsm);background:transparent;color:var(--text-dim);cursor:pointer;
             display:flex;align-items:center;justify-content:center; }
.rw-x:hover { background:var(--red-dim);color:var(--red); }
/* Messages stay in view while the line is scrolled */
.rw-error  { position:sticky;left:0;max-width:100cqi;font-size:12px;color:var(--red);margin-top:4px; }
/* End of a line: × and + stay in view while the line scrolls sideways */
.rw-xcell  { position:sticky;right:0;z-index:1;display:flex;align-items:center;align-self:stretch;min-height:38px;gap:4px;
             background:var(--surface);box-shadow:-6px 0 6px -1px var(--surface); }
.rw-slot   { width:30px;height:32px;display:flex;align-items:center;justify-content:center; }
.rw-new    { width:30px;height:32px;padding:0;display:flex;align-items:center;justify-content:center;border:1.5px solid var(--accent);
             border-radius:var(--rsm);background:var(--accent-dim);color:var(--accent);cursor:pointer; }
.rw-new:hover:not(:disabled) { background:var(--accent);color:#fff; }
.rw-new:disabled { border-color:var(--border);background:var(--surface);color:var(--text-dim);opacity:.55;cursor:not-allowed; }
.rw-foot   { background:var(--surface); }
/* In the drawer only the lines scroll; balances and buttons stay at the bottom */
.rw-in-drawer { flex:1;min-height:0;display:flex;flex-direction:column; }
.rw-in-drawer .rw-main { flex:1;min-height:0;overflow-y:auto;padding:22px 22px 8px; }
.rw-in-drawer .rw-foot { flex-shrink:0;padding:0 22px 18px; }
.rw-sum    { display:flex;flex-direction:column;gap:4px;padding:10px 0 12px;border-top:1px solid var(--border); }
.rw-sum > div { display:flex;justify-content:space-between;gap:12px;font-size:12px;color:var(--text-dim); }
.rw-sum b  { font-family:var(--mono);color:var(--text);white-space:nowrap; }
.rw-actions { display:flex;justify-content:flex-end;gap:8px;padding-top:12px;border-top:1px solid var(--border); }
.rw-btn    { padding:10px 18px;border-radius:var(--rsm);font-size:13px;font-weight:600;cursor:pointer;font-family:var(--font);transition:all var(--tr);
             display:inline-flex;align-items:center;justify-content:center;gap:6px;white-space:nowrap; }
.rw-btn-ghost { background:var(--surface);color:var(--text-sub);border:1px solid var(--border); }
.rw-btn-ghost:hover { background:var(--surface2);color:var(--text); }
.rw-btn-primary { background:var(--accent);color:#fff;border:1px solid var(--accent);box-shadow:0 3px 10px var(--accent-glow); }
.rw-btn-primary:hover { opacity:.88; }
.rw-btn-primary:disabled { opacity:.5;cursor:not-allowed; }
@keyframes rw-spin { to { transform:rotate(360deg) } }

@media (max-width:768px) {
    .rw-in-drawer .rw-main { padding:16px 16px 8px; }
    .rw-in-drawer .rw-foot { padding:0 16px 14px; }
    .rw-input      { font-size:16px; } /* smaller makes iOS zoom in on focus */
}
@media (max-width:480px) {
    .rw-actions .rw-btn { flex:1; }
}
/* Too short to pin the controls (phone on its side): scroll the lot */
@media (max-height:520px) {
    .rw-in-drawer { overflow-y:auto; }
    .rw-in-drawer .rw-main { flex:none;overflow:visible; }
}
</style>
@endonce
