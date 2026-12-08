<div class="pr-page" style="font-family:var(--font);color:var(--text)">
<style>
.pr-page { padding-bottom:80px }

/* ── Header ── */
.pr-hdr     { display:flex;align-items:center;justify-content:space-between;margin-bottom:28px;gap:16px;flex-wrap:wrap }
.pr-hdr-ttl { font-size:22px;font-weight:800;letter-spacing:-.4px;margin:0 0 3px }
.pr-hdr-sub { font-size:13px;color:var(--text-dim);margin:0 }
.pr-back-btn { display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;font-size:13px;font-weight:600;border:1px solid var(--border);background:transparent;color:var(--text-dim);text-decoration:none;transition:all var(--tr) }
.pr-back-btn:hover { color:var(--accent);border-color:var(--accent) }

/* ── Layout ── */
.pr-grid    { display:grid;grid-template-columns:2fr 1fr;gap:24px;align-items:start }
.pr-grid > * { min-width:0 }   /* the period pills' scroller must not widen the column on phones */
.pr-sidebar { position:sticky;top:24px;display:flex;flex-direction:column;gap:16px }

/* ── Step bar ── */
.pr-steps   { background:var(--surface);border-radius:var(--r);box-shadow:var(--shadow-card);
              padding:16px 24px;margin-bottom:20px;display:flex;align-items:center }
.pr-step    { display:flex;align-items:center;gap:9px;flex-shrink:0 }
.pr-step-n  { width:26px;height:26px;border-radius:50%;display:flex;align-items:center;justify-content:center;
              font-size:11px;font-weight:800;flex-shrink:0;transition:all var(--tr) }
.pr-step-n.done    { background:var(--text);color:var(--surface) }
.pr-step-n.active  { background:var(--accent);color:#fff }
.pr-step-n.pending { background:transparent;color:var(--text-dim);border:1.5px solid var(--border) }
.pr-step-lbl  { font-size:12px;font-weight:700 }
.pr-step-hint { font-size:10px;color:var(--text-dim);margin-top:1px }
.pr-step-line { flex:1;height:1px;background:var(--border);margin:0 14px }
.pr-step-line.done { background:var(--text) }

/* ── Cards ── */
.pr-card      { background:var(--surface);border-radius:var(--r);box-shadow:var(--shadow-card);margin-bottom:20px }
.pr-card-head { padding:16px 20px;border-bottom:1px solid var(--border) }
.pr-card-ttl  { font-size:14px;font-weight:700;margin:0 }
.pr-card-sub  { font-size:12px;color:var(--text-dim);margin-top:2px }
.pr-card-body { padding:20px }

/* ── Form ── */
.pr-lbl      { display:block;font-size:10px;font-weight:700;color:var(--text-dim);letter-spacing:.6px;text-transform:uppercase;margin-bottom:7px }
.pr-lbl span { color:var(--red) }
.pr-field    { margin-bottom:16px }
.pr-2col     { display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px }
.pr-inp      { width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:8px;font-size:13px;background:var(--surface);color:var(--text);outline:none;box-sizing:border-box;font-family:var(--font);transition:border-color var(--tr) }
.pr-inp:focus { border-color:var(--accent) }
.pr-inp.ico  { padding-left:38px }
.pr-inp-wrap { position:relative }
.pr-inp-icon { position:absolute;left:12px;top:50%;transform:translateY(-50%);width:15px;height:15px;color:var(--text-dim);pointer-events:none }

/* ── Dropdown ── */
.pr-drop     { margin-top:4px;border-radius:8px;border:1px solid var(--border);background:var(--surface);box-shadow:0 4px 16px rgba(0,0,0,.08);overflow:hidden }
.pr-drop-btn { width:100%;padding:11px 16px;text-align:left;border:none;border-bottom:1px solid var(--border);background:transparent;cursor:pointer;transition:background var(--tr);font-family:var(--font);display:flex;justify-content:space-between;align-items:center }
.pr-drop-btn:hover { background:var(--surface2) }
.pr-drop-btn:last-child { border-bottom:none }

/* ── Buttons ── */
.pr-btn     { display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:9px 18px;border-radius:8px;font-size:13px;font-weight:700;border:none;cursor:pointer;transition:all var(--tr);font-family:var(--font) }
.pr-btn-pr  { background:var(--accent);color:#fff }
.pr-btn-pr:hover { opacity:.88 }
.pr-btn-gh  { background:transparent;color:var(--text-dim);border:1px solid var(--border) }
.pr-btn-gh:hover { color:var(--text);border-color:var(--text-dim) }
.pr-btn-gr  { background:var(--green);color:#fff;border:none }
.pr-chg-btn { padding:4px 10px;border-radius:6px;font-size:11px;font-weight:600;border:1px solid var(--border);background:transparent;color:var(--text-dim);cursor:pointer;font-family:var(--font);transition:all var(--tr) }
.pr-chg-btn:hover { color:var(--text);border-color:var(--text-dim) }

/* ── Step 2: one row per product ── */
.pr-rows      { display:flex;flex-direction:column;gap:8px }
.pr-row       { width:100%;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px;border-radius:10px;border:1px solid var(--border);background:var(--surface);cursor:pointer;text-align:left;font-family:var(--font);color:var(--text);transition:border-color var(--tr);touch-action:manipulation }
.pr-row:hover:not(:disabled) { border-color:var(--text-dim) }
.pr-row.on    { border-color:var(--accent);border-left:3px solid var(--accent) }
.pr-row:disabled { cursor:not-allowed;opacity:.6 }
.pr-row-main  { display:flex;flex-direction:column;gap:3px;min-width:0 }
.pr-row-name  { font-size:13px;font-weight:700 }
.pr-row-meta  { font-size:11px;color:var(--text-dim) }
.pr-row-pick  { font-size:12px;font-weight:600;color:var(--text);margin-top:2px }
.pr-row-side  { display:flex;flex-direction:column;align-items:flex-end;gap:3px;flex-shrink:0 }
.pr-row-amt   { font-family:var(--mono);font-size:13px;font-weight:700;white-space:nowrap }
.pr-row-amt small { font-size:10px;font-weight:400;color:var(--text-dim) }
.pr-row-edit  { font-size:11px;font-weight:600;color:var(--accent) }
.pr-row-cta   { padding:6px 12px;border-radius:7px;border:1px solid var(--accent);color:var(--accent);font-size:12px;font-weight:700;white-space:nowrap }

/* ── Sheet: quantities + condition ── */
.pr-x       { border:none;background:transparent;color:var(--text-dim);font-size:16px;cursor:pointer;padding:6px;flex-shrink:0 }
.pr-q       { display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 0 }
.pr-q + .pr-q { border-top:1px solid var(--border) }
.pr-q-lbl   { font-size:13px;font-weight:700;color:var(--text) }
.pr-q-hint  { font-size:11px;color:var(--text-dim);margin-top:2px }
.pr-stp     { display:flex;align-items:center;border:1px solid var(--border);border-radius:10px;flex-shrink:0 }
.pr-stp-btn { width:44px;height:44px;border:none;background:transparent;color:var(--text);font-size:20px;font-weight:600;cursor:pointer;font-family:var(--font);touch-action:manipulation;user-select:none;-webkit-user-select:none;display:flex;align-items:center;justify-content:center }
.pr-stp-btn:hover:not(:disabled) { background:var(--surface2) }
.pr-stp-btn:disabled { color:var(--border-hi);cursor:not-allowed }
.pr-stp-in  { width:56px;height:44px;border:none;border-left:1px solid var(--border);border-right:1px solid var(--border);text-align:center;font-size:18px;font-weight:800;font-family:var(--mono);color:var(--text);background:var(--surface);outline:none;padding:0 }
.pr-total   { font-size:12px;color:var(--text-dim);text-align:right;padding-bottom:4px }
.pr-cond    { display:flex;gap:6px }
.pr-cond-btn { flex:1;padding:10px 6px;border-radius:8px;border:1.5px solid var(--border);background:var(--surface);color:var(--text-dim);font-size:12px;font-weight:700;font-family:var(--font);cursor:pointer;touch-action:manipulation }
.pr-cond-btn:disabled { opacity:.45;cursor:not-allowed }
.pr-cond-btn.good    { border-color:var(--green);color:var(--green) }
.pr-cond-btn.partial { border-color:var(--amber);color:var(--amber) }
.pr-cond-btn.full    { border-color:var(--red);color:var(--red) }
.pr-outc    { display:flex;flex-wrap:wrap;gap:4px 14px;font-size:12px;font-weight:600;margin-top:12px }
.pr-outc-note { font-size:11px;color:var(--text-dim);margin-top:6px;line-height:1.45 }
.pr-est     { display:flex;align-items:center;justify-content:space-between;margin-top:14px;padding-top:12px;border-top:1px solid var(--border);font-size:12px;color:var(--text-dim) }
.pr-est-amt { font-family:var(--mono);font-size:16px;font-weight:800;color:var(--text) }
@media(max-width:640px) { .pr-stp-in { font-size:18px } .m-sheet .pr-inp { font-size:16px } }

/* ── Segmented control ── */
.pr-seg     { display:flex;border:1px solid var(--border);border-radius:8px;padding:3px;gap:2px }
.pr-seg-btn { flex:1;padding:7px 10px;border:none;border-radius:6px;background:transparent;color:var(--text-dim);font-size:12px;font-weight:600;font-family:var(--font);cursor:pointer;transition:all var(--tr) }
.pr-seg-btn.on { background:var(--accent);color:#fff;font-weight:700 }
.pr-seg-btn:hover:not(.on) { color:var(--text) }

/* ── Sidebar cards ── */
.pr-sc { background:var(--surface);border-radius:var(--r);box-shadow:var(--shadow-card) }
.pr-sc-head { padding:14px 18px;border-bottom:1px solid var(--border) }
.pr-sc-ttl  { font-size:13px;font-weight:700;margin:0 }
.pr-sc-body { padding:16px 18px }

/* ── Summary data rows ── */
.pr-sale-strip { display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border);margin-bottom:14px }
.pr-d-row  { display:flex;align-items:center;justify-content:space-between;padding:7px 0;font-size:12px }
.pr-d-row + .pr-d-row { border-top:1px solid var(--border) }
.pr-d-lbl  { color:var(--text-dim);font-weight:500 }
.pr-d-val  { font-family:var(--mono);font-weight:700;color:var(--text) }

/* ── Refund total ── */
.pr-ref-total { padding:14px 0 4px;border-top:1px solid var(--border);margin-top:4px }
.pr-ref-lbl   { font-size:10px;font-weight:700;letter-spacing:.6px;text-transform:uppercase;color:var(--text-dim);margin-bottom:5px }
.pr-ref-amt   { font-size:28px;font-weight:800;font-family:var(--mono);color:var(--green);letter-spacing:-1px;line-height:1.1 }
.pr-ref-warn  { display:flex;align-items:center;gap:5px;font-size:11px;font-weight:600;color:var(--amber);margin-top:7px }

/* ── Refund method ── */
.pr-mth-lbl { font-size:10px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim);margin:14px 0 8px }
.pr-mth-seg { display:flex;border:1px solid var(--border);border-radius:8px;padding:3px;gap:2px }
.pr-mth-btn { flex:1;padding:6px 4px;font-size:11px;font-weight:600;border:none;border-radius:6px;cursor:pointer;font-family:var(--font);background:transparent;color:var(--text-dim);transition:all var(--tr) }
.pr-mth-btn.on { background:var(--accent);color:#fff;font-weight:700 }
.pr-mth-btn:hover:not(.on) { color:var(--text) }

/* ── Confirm block ── */
.pr-confirm { padding:12px 14px;border-radius:8px;border:1px solid var(--amber);margin-bottom:12px }
.pr-conf-ttl { font-size:13px;font-weight:700;color:var(--amber);margin-bottom:3px }
.pr-conf-sub { font-size:12px;color:var(--text-dim) }

/* ── Alerts ── */
.pr-al-amber { margin-top:12px;padding:10px 14px;border-radius:8px;background:var(--amber-dim);border:1px solid var(--amber);display:flex;align-items:flex-start;gap:8px }
.pr-al-red   { margin-top:12px;padding:10px 14px;border-radius:8px;background:var(--red-dim);border:1px solid var(--red);display:flex;align-items:flex-start;gap:8px }

/* ── Responsive ── */
@media(max-width:900px) { .pr-grid { grid-template-columns:1fr } .pr-sidebar { position:static } }
@media(max-width:640px) { .pr-2col { grid-template-columns:1fr } }
/* Step bar: three labels + hints overlapped each other on phones */
@media(max-width:640px) {
    .pr-steps     { padding:12px 14px }
    .pr-step      { gap:7px;flex-shrink:1;min-width:0 }
    .pr-step-hint { display:none }
    .pr-step-lbl  { white-space:nowrap }
    .pr-step-line { margin:0 8px;min-width:10px }
    /* period pills scroll sideways instead of wrapping to a second row */
    .pr-period-pills { flex-wrap:nowrap !important;overflow-x:auto;scrollbar-width:none;-webkit-overflow-scrolling:touch }
    .pr-period-pills::-webkit-scrollbar { display:none }
    .pr-period-pills > button { flex-shrink:0;white-space:nowrap }
}
@media(max-width:480px) {
    .pr-step:not(.is-current) .pr-step-lbl { display:none }
}
</style>

    @if($sessionBlocked)
        <x-session-gate-blocked
            :reason="$sessionBlockReason"
            :session-date="$blockedSessionDate"
            :session-id="$blockedSessionId"
        />
    @else

    @if(session()->has('error'))
        <div style="margin-bottom:16px;padding:12px 16px;border-radius:8px;background:var(--red-dim);border:1px solid var(--red);font-size:13px;font-weight:600;color:var(--red)">{{ session('error') }}</div>
    @endif
    @if(session()->has('success'))
        <div style="margin-bottom:16px;padding:12px 16px;border-radius:8px;background:var(--green-dim);border:1px solid var(--green);font-size:13px;font-weight:600;color:var(--green)">{{ session('success') }}</div>
    @endif

    {{-- Header --}}
    <div class="pr-hdr">
        <div>
            <h1 class="pr-hdr-ttl">Process Return</h1>
            <p class="pr-hdr-sub">{{ $shopName }}</p>
        </div>
        <a href="{{ route('shop.returns.index') }}" class="pr-back-btn">
            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7-7l-7 7 7 7"/></svg>
            Back to Returns
        </a>
    </div>

    <div class="pr-grid">

        {{-- ── LEFT COLUMN ── --}}
        <div>

            {{-- Step indicator --}}
            <div class="pr-steps">
                @foreach([[1,'Find Sale','Search by sale or customer'],[2,'Select Items','Choose what to return'],[3,'Return Details','Reason and notes']] as [$sn,$sl,$sh])
                    <div style="display:flex;align-items:center;{{ !$loop->last ? 'flex:1' : '' }}">
                        <div class="pr-step {{ $currentStep === $sn ? 'is-current' : '' }}">
                            <div class="pr-step-n {{ $currentStep > $sn ? 'done' : ($currentStep === $sn ? 'active' : 'pending') }}">
                                @if($currentStep > $sn)
                                    <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                @else
                                    {{ $sn }}
                                @endif
                            </div>
                            <div>
                                <div class="pr-step-lbl" style="color:{{ $currentStep === $sn ? 'var(--text)' : 'var(--text-dim)' }}">{{ $sl }}</div>
                                <div class="pr-step-hint">{{ $sh }}</div>
                            </div>
                        </div>
                        @if(!$loop->last)
                            <div class="pr-step-line {{ $currentStep > $sn ? 'done' : '' }}"></div>
                        @endif
                    </div>
                @endforeach
            </div>

            {{-- ── STEP 1 — Find Sale ── --}}
            @if($currentStep === 1)
                <div class="pr-card">
                    <div class="pr-card-head">
                        <div class="pr-card-ttl">Find Sale</div>
                        <div class="pr-card-sub">Browse by period or search by sale number, customer name or phone</div>
                    </div>
                    <div class="pr-card-body">

                        {{-- Period filter pills --}}
                        <div class="pr-period-pills" style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:14px">
                            @foreach(['today' => 'Today', 'yesterday' => 'Yesterday', 'this_week' => 'This Week', 'this_month' => 'This Month'] as $key => $label)
                                <button type="button"
                                        wire:click="loadSalesByPeriod('{{ $key }}')"
                                        style="padding:6px 14px;border-radius:20px;font-size:12px;font-weight:600;border:1.5px solid {{ $salePeriod === $key && $showQuickSales ? 'var(--accent)' : 'var(--border)' }};background:{{ $salePeriod === $key && $showQuickSales ? 'var(--accent)' : 'transparent' }};color:{{ $salePeriod === $key && $showQuickSales ? '#fff' : 'var(--text-dim)' }};cursor:pointer;font-family:var(--font);transition:all var(--tr)">
                                    {{ $label }}
                                </button>
                            @endforeach
                        </div>

                        {{-- Search input --}}
                        <div style="position:relative;margin-bottom:14px">
                            <input type="text"
                                   wire:model.live.debounce.300ms="saleSearch"
                                   wire:focus="$set('showSaleSearchDropdown', true)"
                                   placeholder="Search by sale number, customer name or phone…"
                                   class="pr-inp ico">
                            <svg class="pr-inp-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>

                        {{-- Results list --}}
                        @if(count($saleSearchResults) > 0)
                            @php $isSearch = $showSaleSearchDropdown && strlen($saleSearch) >= 2; @endphp
                            <div style="font-size:10px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim);margin-bottom:8px">
                                @if($isSearch)
                                    {{ count($saleSearchResults) }} result{{ count($saleSearchResults) !== 1 ? 's' : '' }} for "{{ $saleSearch }}"
                                @else
                                    {{ count($saleSearchResults) }} sale{{ count($saleSearchResults) !== 1 ? 's' : '' }} —
                                    {{ ['today'=>'Today','yesterday'=>'Yesterday','this_week'=>'This Week','this_month'=>'This Month'][$salePeriod] ?? '' }}
                                @endif
                            </div>
                            <div style="border:1px solid var(--border);border-radius:10px;overflow:hidden">
                                @foreach($saleSearchResults as $result)
                                    <button type="button" wire:click="selectSale({{ $result['id'] }})"
                                            style="width:100%;padding:12px 16px;text-align:left;border:none;border-bottom:1px solid var(--border);background:transparent;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:12px;font-family:var(--font);transition:background var(--tr)"
                                            onmouseover="this.style.background='var(--surface2)'" onmouseout="this.style.background='transparent'">
                                        <div style="min-width:0">
                                            <div style="display:flex;align-items:center;gap:8px;margin-bottom:3px">
                                                <span style="font-size:13px;font-weight:700;font-family:var(--mono);color:var(--text)">{{ $result['sale_number'] }}</span>
                                                @if($result['customer_name'])
                                                    <span style="font-size:11px;color:var(--text-dim)">· {{ $result['customer_name'] }}</span>
                                                @endif
                                            </div>
                                            <div style="font-size:11px;color:var(--text-dim)">
                                                {{ $result['created_at'] }}
                                                @if($result['sold_by'])
                                                    · by {{ $result['sold_by'] }}
                                                @endif
                                                · {{ $result['items_count'] }} item{{ $result['items_count'] !== 1 ? 's' : '' }}
                                            </div>
                                        </div>
                                        <div style="flex-shrink:0;text-align:right">
                                            <div style="font-size:13px;font-weight:700;font-family:var(--mono);color:var(--text)">{{ number_format($result['total']) }}</div>
                                            <div style="font-size:10px;color:var(--text-dim)">RWF</div>
                                        </div>
                                    </button>
                                @endforeach
                            </div>
                        @elseif($showQuickSales)
                            <div style="text-align:center;padding:28px 0;color:var(--text-dim);font-size:13px;border:1px solid var(--border);border-radius:10px">
                                No sales found for this period
                            </div>
                        @endif

                        @if($saleAgeWarning)
                            <div class="pr-al-amber" style="margin-top:14px">
                                <svg style="width:14px;height:14px;color:var(--amber);flex-shrink:0;margin-top:1px" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-1.964-1.333-2.732 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                <div>
                                    <div style="font-size:12px;font-weight:700;color:var(--amber)">Sale is over 7 days old</div>
                                    <div style="font-size:11px;color:var(--text-dim);margin-top:2px">Returns older than 7 days may require owner approval.</div>
                                </div>
                            </div>
                        @endif

                        @if($existingReturnWarning)
                            <div class="pr-al-red" style="margin-top:14px">
                                <svg style="width:14px;height:14px;color:var(--red);flex-shrink:0;margin-top:1px" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-1.964-1.333-2.732 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                <div style="font-size:12px;color:var(--red)">{{ $existingReturnWarning }}</div>
                            </div>
                        @endif

                    </div>
                </div>
            @endif

            {{-- ── STEP 2 — Select Items ── --}}
            @if($currentStep === 2)
                <div class="pr-card">
                    <div class="pr-card-head">
                        <div class="pr-card-ttl">Select Items to Return</div>
                    </div>
                    <div class="pr-card-body">

                        @if($linkedSale)
                            {{-- Linked sale strip --}}
                            <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 14px;border-radius:8px;border:1px solid var(--border);margin-bottom:16px">
                                <div>
                                    <div style="font-size:13px;font-weight:700;font-family:var(--mono);color:var(--text)">{{ $linkedSale->sale_number }}</div>
                                    <div style="font-size:11px;color:var(--text-dim);margin-top:2px">
                                        {{ $linkedSale->customer_name ?? 'Walk-in' }} · {{ $linkedSale->sale_date->format('d M Y') }} · {{ number_format($linkedSale->total) }} RWF
                                    </div>
                                </div>
                                <button type="button" wire:click="changeSale" class="pr-chg-btn">Change</button>
                            </div>

                            <div style="font-size:12px;color:var(--text-dim);margin-bottom:10px">Tap a product to say how much comes back and in what condition.</div>

                            <div x-data="{
                                    open: false, saving: false, err: '', g: null, existing: false,
                                    boxes: 0, pieces: 0, damaged: 0, notes: '',
                                    clamp(v, lo, hi) { v = parseInt(v); if (isNaN(v)) v = 0; return Math.max(lo, Math.min(hi, v)); },
                                    show(g, p) {
                                        this.g = g; this.err = ''; this.existing = !!p;
                                        if (p) { this.boxes = p.boxes; this.pieces = p.pieces; this.damaged = p.damaged; this.notes = p.notes || ''; }
                                        else {
                                            this.boxes = (g.kind === 'box' && g.left_boxes > 0) ? 1 : 0;
                                            this.pieces = this.boxes ? 0 : 1; this.damaged = 0; this.notes = '';
                                        }
                                        this.open = true;
                                    },
                                    canBoxes() { return this.g && this.g.kind === 'box' && this.g.left_boxes > 0; },
                                    maxPieces() { return this.g ? Math.max(0, this.g.left_pieces - this.boxes * this.g.ipb) : 0; },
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
                                 }">

                                <div class="pr-rows">
                                    @foreach($groups as $gk => $g)
                                        @php
                                            $pick     = $picks[$gk] ?? null;
                                            $disabled = $g['special'] || $g['left_pieces'] <= 0;
                                            $jsGroup  = [
                                                'key' => $gk, 'name' => $g['name'], 'ipb' => $g['ipb'], 'kind' => $g['kind'],
                                                'left_boxes' => $g['left_boxes'], 'left_pieces' => $g['left_pieces'],
                                                'left_value' => $g['left_value'], 'sold_label' => $g['sold_label'],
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
                                            <span class="pr-row-main">
                                                <span class="pr-row-name">{{ $g['name'] }}</span>
                                                <span class="pr-row-meta">
                                                    {{ $g['sold_label'] }} · {{ $g['ipb'] }} pcs/box
                                                    @if($g['special'])
                                                        · <span style="color:var(--amber);font-weight:700">special sale, final</span>
                                                    @elseif($g['left_pieces'] <= 0)
                                                        · <span style="color:var(--red);font-weight:700">already returned in full</span>
                                                    @elseif($g['returned_pieces'] > 0)
                                                        · <span style="color:var(--amber);font-weight:700">{{ $g['returned_pieces'] }} pcs already returned</span>
                                                    @endif
                                                </span>
                                                @if($pick)
                                                    <span class="pr-row-pick">
                                                        {{ $pickLabel }} back
                                                        @if($pick['damaged'] > 0)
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
                                                    <span class="pr-row-cta">Return</span>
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
                                                        <div class="pr-q-lbl" x-text="canBoxes() ? 'Loose pieces' : 'Pieces'"></div>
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

                                                <div class="pr-q-lbl" style="margin:18px 0 8px">Condition</div>
                                                <div class="pr-cond">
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

                                                <div class="pr-outc" x-show="total() > 0">
                                                    <span x-show="total() - damaged > 0" style="color:var(--green)" x-text="plural(total() - damaged, 'piece', 'pieces') + ' back to stock'"></span>
                                                    <span x-show="damaged > 0" style="color:var(--red)" x-text="plural(damaged, 'piece', 'pieces') + ' to Damaged Goods'"></span>
                                                </div>
                                                <div class="pr-outc-note" x-show="boxes > 0 && damaged > pieces && damaged < total()">
                                                    Good pieces from a damaged box go back as an opened box. Its pieces can be sold one by one; see Loose boxes.
                                                </div>

                                                <textarea x-show="damaged > 0" x-model="notes" rows="2" class="pr-inp" style="margin-top:12px;resize:vertical"
                                                          placeholder="Describe the damage (required)…"></textarea>

                                                <div class="pr-est">
                                                    <span>Refund (estimate)</span>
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
                        @endif

                    </div>
                </div>
            @endif

            {{-- ── STEP 3 — Return Details ── --}}
            @if($currentStep === 3)
                <div class="pr-card">
                    <div class="pr-card-head">
                        <div class="pr-card-ttl">Return Details</div>
                    </div>
                    <div class="pr-card-body">

                        <div class="pr-2col">
                            <div>
                                <label class="pr-lbl">Customer Name</label>
                                <input type="text" wire:model="customerName" placeholder="Optional…" class="pr-inp">
                            </div>
                            <div>
                                <label class="pr-lbl">Phone Number</label>
                                <input type="text" wire:model="customerPhone" placeholder="Optional…" class="pr-inp">
                            </div>
                        </div>

                        <div class="pr-field">
                            <label class="pr-lbl">Return Reason <span>*</span></label>
                            <select wire:model="reason" class="pr-inp">
                                @foreach($returnReasons as $reasonCase)
                                    <option value="{{ $reasonCase->value }}">{{ $reasonCase->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="pr-field">
                            <label class="pr-lbl">Notes</label>
                            <textarea wire:model="notes" rows="3" placeholder="Any additional notes…" class="pr-inp" style="resize:vertical"></textarea>
                        </div>

                    </div>
                </div>
            @endif

            @if($currentStep === 3 && $isExchange)
                <div class="pr-card">
                    <div class="pr-card-head">
                        <div class="pr-card-ttl">What does the customer take instead?</div>
                    </div>
                    <div class="pr-card-body">
                        <div style="font-size:12px;color:var(--text-dim);margin-bottom:12px;line-height:1.5">
                            An exchange is a like-for-like swap of the same value. If the new product costs more or less, refund this return and sell the new product instead.
                        </div>
                        @if($this->shopWarehouse)
                            <div class="pr-field">
                                <label class="pr-lbl">Give it from</label>
                                <div class="pr-mth-seg">
                                    <button type="button" wire:click="$set('replacementSource','shop')" class="pr-mth-btn {{ $replacementSource === 'shop' ? 'on' : '' }}">This shop</button>
                                    <button type="button" wire:click="$set('replacementSource','warehouse')" class="pr-mth-btn {{ $replacementSource === 'warehouse' ? 'on' : '' }}">{{ $this->shopWarehouse->name }}</button>
                                </div>
                            </div>
                            @if($replacementSource === 'warehouse')
                                <div class="pr-field">
                                    <label class="pr-lbl">How the customer gets it</label>
                                    <div class="pr-mth-seg">
                                        <button type="button" wire:click="$set('fulfillmentMethod','pickup')" class="pr-mth-btn {{ $fulfillmentMethod === 'pickup' ? 'on' : '' }}">Pickup at the warehouse</button>
                                        <button type="button" wire:click="$set('fulfillmentMethod','transporter')" class="pr-mth-btn {{ $fulfillmentMethod === 'transporter' ? 'on' : '' }}">Transporter</button>
                                    </div>
                                </div>
                                @if($fulfillmentMethod === 'transporter')
                                    <div class="pr-field">
                                        <label class="pr-lbl">Transporter <span>*</span></label>
                                        <select wire:model="fulfillmentTransporterId" class="pr-inp">
                                            <option value="">Choose a transporter…</option>
                                            @foreach($this->transporters as $t)
                                                <option value="{{ $t->id }}">{{ $t->name }}@if($t->company_name) ({{ $t->company_name }})@endif</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                                <div class="pr-field">
                                    <label class="pr-lbl">Note for the warehouse</label>
                                    <input type="text" wire:model="fulfillmentNotes" class="pr-inp" placeholder="Optional">
                                </div>
                                <div style="font-size:12px;color:var(--text-dim);margin-bottom:12px;line-height:1.5">
                                    The warehouse hands it over from its Fulfillment queue, with a signature. Give the customer the pickup code shown after saving.
                                </div>
                            @endif
                        @endif
                        @foreach($picks as $pk => $pick)
                            @php
                                $pg = $groups[$pk] ?? null;
                                $pPieces = $pg ? $pick['boxes'] * $pg['ipb'] + $pick['pieces'] : 0;
                            @endphp
                            @continue(!$pg)
                            <div class="pr-field">
                                <label class="pr-lbl">In place of {{ $pg['name'] }} ({{ $pick['boxes'] > 0 ? $pick['boxes'] . ' ' . ($pick['boxes'] === 1 ? 'box' : 'boxes') . ($pick['pieces'] > 0 ? ' + ' : '') : '' }}{{ $pick['pieces'] > 0 ? $pick['pieces'] . ' ' . ($pick['pieces'] === 1 ? 'piece' : 'pieces') : '' }}) <span>*</span></label>
                                <select wire:model="picks.{{ $pk }}.replacement_product_id" class="pr-inp">
                                    <option value="">Choose a product…</option>
                                    @foreach($this->replacementOptions as $opt)
                                        <option value="{{ $opt['id'] }}">{{ $opt['name'] }} — {{ number_format($opt['pieces']) }} in stock{{ $opt['box_only'] ? ' · ' . number_format($opt['loose']) . ' loose in opened boxes' : '' }}</option>
                                    @endforeach
                                </select>
                                @error('picks.' . $pk . '.replacement_product_id') <div style="font-size:12px;color:var(--red);margin-top:4px">{{ $message }}</div> @enderror
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Navigation --}}
            <div style="display:flex;justify-content:space-between;gap:12px">
                @if($currentStep > 1)
                    <button wire:click="goToStep({{ $currentStep - 1 }})" class="pr-btn pr-btn-gh">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7-7l-7 7 7 7"/></svg>
                        Back
                    </button>
                @else
                    <div></div>
                @endif
                @if($currentStep < 3)
                    <button wire:click="goToStep({{ $currentStep + 1 }})" class="pr-btn pr-btn-pr">
                        Continue
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-7-7l7 7-7 7"/></svg>
                    </button>
                @endif
            </div>

        </div>{{-- end left --}}

        {{-- ── RIGHT SIDEBAR ── --}}
        <div class="pr-sidebar">

            {{-- Return Type + Refund Method --}}
            <div class="pr-sc">
                <div class="pr-sc-head">
                    <div class="pr-sc-ttl">Return Type</div>
                </div>
                <div class="pr-sc-body">
                    <div class="pr-seg">
                        <button type="button" wire:click="$set('isExchange', false)"
                                class="pr-seg-btn {{ !$isExchange ? 'on' : '' }}">
                            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="display:inline;vertical-align:middle;margin-right:4px"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            Refund
                        </button>
                        <button type="button" wire:click="$set('isExchange', true)"
                                class="pr-seg-btn {{ $isExchange ? 'on' : '' }}">
                            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="display:inline;vertical-align:middle;margin-right:4px"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                            Exchange
                        </button>
                    </div>

                    @if(!$isExchange)
                        <div class="pr-mth-lbl">Refund Method</div>
                        <div class="pr-mth-seg">
                            @foreach($this->refundMethodOptions as $val => $opt)
                                <button type="button"
                                        wire:click="$set('refundMethod', '{{ $val }}')"
                                        class="pr-mth-btn {{ $refundMethod === $val ? 'on' : '' }}"
                                        @if($opt['paid_with']) title="The customer paid this way" @endif>
                                    {{ $opt['label'] }}@if($opt['paid_with']) ✓@endif
                                </button>
                            @endforeach
                            @if($this->creditRefundAvailable > 0)
                                <button type="button"
                                        wire:click="$set('refundMethod', 'credit_balance')"
                                        class="pr-mth-btn {{ $refundMethod === 'credit_balance' ? 'on' : '' }}"
                                        title="Take the refund off what the customer owes this shop instead of paying it out">
                                    Reduce debt
                                </button>
                            @endif
                        </div>
                        @if($this->creditRefundAvailable > 0)
                            <div style="font-size:12px;color:var(--text-dim);margin-top:6px">
                                This sale was on credit — the customer owes this shop {{ number_format($this->creditRefundAvailable) }} RWF.
                            </div>
                        @endif
                        @error('refundMethod') <div style="font-size:12px;color:var(--red);margin-top:6px">{{ $message }}</div> @enderror
                    @endif
                </div>
            </div>

            {{-- Summary --}}
            <div class="pr-sc">
                <div class="pr-sc-head">
                    <div class="pr-sc-ttl">Summary</div>
                </div>
                <div class="pr-sc-body">

                    @if($linkedSale)
                        <div class="pr-sale-strip">
                            <div>
                                <div style="font-size:13px;font-weight:700;font-family:var(--mono)">{{ $linkedSale->sale_number }}</div>
                                <div style="font-size:11px;color:var(--text-dim);margin-top:2px">{{ $linkedSale->sale_date->format('d M Y') }}</div>
                            </div>
                            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="color:var(--text-dim);flex-shrink:0"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </div>
                    @endif

                    @php
                        $sumItems   = $totals['rows'];
                        $sumQty     = $totals['pieces'];
                        $sumDamaged = $totals['damaged'];
                        $sumGood    = $totals['good'];
                        $sumRefund  = $isExchange ? 0 : $totals['refund'];
                    @endphp

                    @if($sumItems > 0)

                        <div class="pr-d-row">
                            <span class="pr-d-lbl">Products</span>
                            <span class="pr-d-val">{{ $sumItems }}</span>
                        </div>
                        <div class="pr-d-row">
                            <span class="pr-d-lbl">Pieces coming back</span>
                            <span class="pr-d-val">{{ $sumQty }}</span>
                        </div>
                        @if($sumDamaged > 0)
                            <div class="pr-d-row">
                                <span class="pr-d-lbl">Damaged pieces</span>
                                <span class="pr-d-val" style="color:var(--red)">{{ $sumDamaged }}</span>
                            </div>
                        @endif
                        <div class="pr-d-row">
                            <span class="pr-d-lbl">Type</span>
                            <span class="pr-d-val">{{ $isExchange ? 'Exchange' : 'Refund' }}</span>
                        </div>
                        @if(!$isExchange)
                            <div class="pr-d-row">
                                <span class="pr-d-lbl">Method</span>
                                <span class="pr-d-val">{{ $refundMethod === 'credit_balance' ? 'Reduce customer debt' : ucwords(str_replace('_', ' ', $refundMethod)) }}</span>
                            </div>
                        @endif

                        @if($sumGood > 0 || $sumDamaged > 0)
                            <div style="padding:10px 0;border-top:1px solid var(--border);margin-top:4px">
                                @if($sumGood > 0)
                                    <div style="display:flex;align-items:center;gap:6px;font-size:11px;font-weight:600;color:var(--green);padding:3px 0">
                                        <svg width="10" height="10" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        {{ $sumGood }} {{ $sumGood === 1 ? 'piece' : 'pieces' }} back to stock
                                    </div>
                                @endif
                                @if($sumDamaged > 0)
                                    <div style="display:flex;align-items:center;gap:6px;font-size:11px;font-weight:600;color:var(--red);padding:3px 0">
                                        <svg width="10" height="10" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                        {{ $sumDamaged }} {{ $sumDamaged === 1 ? 'piece' : 'pieces' }} to Damaged Goods
                                    </div>
                                @endif
                            </div>
                        @endif

                        @if(!$isExchange && $sumRefund > 0)
                            <div class="pr-ref-total">
                                <div class="pr-ref-lbl">Estimated Refund</div>
                                <div class="pr-ref-amt">{{ number_format($sumRefund) }} <span style="font-size:14px;font-weight:500;color:var(--text-dim)">RWF</span></div>
                            </div>
                        @endif

                        @if($this->holdNotice)
                            <div class="pr-ref-warn" style="align-items:flex-start;line-height:1.45;margin:10px 0 0">
                                <svg width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" style="flex-shrink:0;margin-top:2px"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-1.964-1.333-2.732 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                <span>{{ $this->holdNotice }}</span>
                            </div>
                        @endif

                    @else
                        <div style="text-align:center;padding:24px 0;color:var(--text-dim);font-size:13px">
                            Choose what comes back to see the summary
                        </div>
                    @endif

                    @if($currentStep === 3)
                        <div style="margin-top:14px;padding-top:14px;border-top:1px solid var(--border)">
                            @if(!$showConfirmation)
                                <button wire:click="confirmSubmit" class="pr-btn pr-btn-pr" style="width:100%;padding:12px;font-size:14px">
                                    Review &amp; Submit
                                </button>
                            @else
                                <div class="pr-confirm">
                                    <div class="pr-conf-ttl">{{ $this->holdNotice ? 'Send this return to the owner?' : 'Confirm this return?' }}</div>
                                    <div class="pr-conf-sub">
                                        {{ $isExchange ? 'Exchange' : 'Refund' }} · {{ $sumQty }} {{ $sumQty === 1 ? 'piece' : 'pieces' }}
                                        @if(!$isExchange && $sumRefund > 0)
                                            · {{ number_format($sumRefund) }} RWF
                                        @endif
                                    </div>
                                </div>
                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
                                    <button wire:click="cancelSubmit" class="pr-btn pr-btn-gh" style="padding:10px">Cancel</button>
                                    <button wire:click="submitReturn"
                                            wire:loading.attr="disabled"
                                            wire:target="submitReturn"
                                            class="pr-btn pr-btn-gr"
                                            style="padding:10px">
                                        <span wire:loading.remove wire:target="submitReturn">Confirm</span>
                                        <span wire:loading wire:target="submitReturn" style="display:none">Processing…</span>
                                    </button>
                                </div>
                            @endif
                        </div>
                    @endif

                </div>
            </div>

        </div>{{-- end sidebar --}}

    </div>{{-- end grid --}}

    @endif

</div>
