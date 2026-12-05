{{-- Several entries per form (add expense / withdrawal / deposit). Prefix rw- --}}
@once
<style>
.rw-row    { border:1px solid var(--border);border-radius:var(--r);padding:14px 14px 2px;margin-bottom:12px; }
.rw-head   { display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:12px; }
.rw-title  { font-size:12px;font-weight:800;color:var(--text);letter-spacing:.3px; }
.rw-remove { border:none;background:transparent;color:var(--text-dim);font-size:12px;font-weight:600;cursor:pointer;font-family:var(--font);padding:2px 4px; }
.rw-remove:hover { color:var(--red); }
.rw-add    { width:100%;padding:10px;border:1.5px dashed var(--border-hi);border-radius:var(--r);background:transparent;color:var(--accent);
             font-size:13px;font-weight:700;cursor:pointer;font-family:var(--font);margin-bottom:14px; }
.rw-add:hover { background:var(--accent-dim);border-color:var(--accent); }
.rw-foot   { background:var(--surface); }
.rw-foot.stick { position:sticky;bottom:-22px;margin:0 -22px -22px;padding:0 22px 18px;z-index:2; }
.rw-sum    { display:flex;flex-direction:column;gap:4px;padding:10px 0 12px;border-top:1px solid var(--border); }
.rw-sum > div { display:flex;justify-content:space-between;gap:12px;font-size:12px;color:var(--text-dim); }
.rw-sum b  { font-family:var(--mono);color:var(--text);white-space:nowrap; }
@media (max-width:768px) {
    .rw-foot.stick { bottom:-16px;margin:0 -16px -16px;padding:0 16px 14px; }
}
</style>
@endonce
