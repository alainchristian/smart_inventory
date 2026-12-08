<div class="pr-page" style="font-family:var(--font);color:var(--text)">
<style>
.pr-page { padding-bottom:24px }

/* ── Header ── */
.pr-hdr     { display:flex;align-items:center;justify-content:space-between;margin-bottom:18px;gap:16px;flex-wrap:wrap }
.pr-hdr-ttl { font-size:22px;font-weight:800;letter-spacing:-.4px;margin:0 0 3px }
.pr-hdr-sub { font-size:13px;color:var(--text-dim);margin:0 }
.pr-back-btn { display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;font-size:13px;font-weight:600;border:1px solid var(--border);background:transparent;color:var(--text-dim);text-decoration:none;transition:all var(--tr) }
.pr-back-btn:hover { color:var(--accent);border-color:var(--accent) }

/* ── Layout: wizard + summary (desktop) ── */
.pr-grid    { display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:20px;align-items:start }
.pr-grid > * { min-width:0 }
.pr-side    { position:sticky;top:calc(var(--topbar-height) + 16px);display:flex;flex-direction:column;gap:14px }

/* ── Stepper ── */
.pr-steps    { background:var(--surface);border-radius:var(--r);box-shadow:var(--shadow-card);padding:12px 14px;margin-bottom:16px }
.pr-steps-list { display:flex;gap:4px;overflow-x:auto;scrollbar-width:none }
.pr-steps-list::-webkit-scrollbar { display:none }
.pr-step     { display:flex;align-items:center;gap:8px;padding:6px 10px;border-radius:8px;border:none;background:transparent;font-family:var(--font);flex-shrink:0;cursor:default;text-align:left }
.pr-step.can { cursor:pointer }
.pr-step.can:hover { background:var(--surface2) }
.pr-step-n   { width:24px;height:24px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;flex-shrink:0 }
.pr-step-n.done    { background:var(--green-dim);color:var(--green) }
.pr-step-n.active  { background:var(--accent);color:#fff }
.pr-step-n.todo    { color:var(--text-dim);border:1.5px solid var(--border) }
.pr-step-lbl { font-size:12px;font-weight:700;color:var(--text-dim);white-space:nowrap }
.pr-step.on .pr-step-lbl { color:var(--text) }
.pr-steps-m  { display:none }
.pr-steps-m-top { display:flex;justify-content:space-between;align-items:baseline;gap:8px;margin-bottom:8px }
.pr-steps-m-ttl { font-size:15px;font-weight:800;color:var(--text) }
.pr-steps-m-of  { font-size:11px;font-weight:700;color:var(--text-dim);white-space:nowrap }
.pr-prog     { height:4px;border-radius:4px;background:var(--surface2) }
.pr-prog > div { height:100%;border-radius:4px;background:var(--accent);transition:width var(--tr) }

/* ── Cards ── */
.pr-card      { background:var(--surface);border-radius:var(--r);box-shadow:var(--shadow-card);margin-bottom:16px }
.pr-card-head { padding:16px 20px;border-bottom:1px solid var(--border) }
.pr-card-ttl  { font-size:15px;font-weight:800;margin:0;color:var(--text) }
.pr-card-sub  { font-size:12px;color:var(--text-dim);margin-top:3px;line-height:1.45 }
.pr-card-body { padding:18px 20px }

/* ── Form ── */
.pr-lbl      { display:block;font-size:12px;font-weight:700;color:var(--text-sub);margin-bottom:6px }
.pr-lbl span { color:var(--red) }
.pr-field    { margin-bottom:16px }
.pr-2col     { display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px }
.pr-inp      { width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:14px;background:var(--surface);color:var(--text);outline:none;box-sizing:border-box;font-family:var(--font);transition:border-color var(--tr) }
.pr-inp:focus { border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-dim) }
.pr-inp.ico  { padding-left:38px }
.pr-inp-icon { position:absolute;left:12px;top:50%;transform:translateY(-50%);width:15px;height:15px;color:var(--text-dim);pointer-events:none }
.pr-hint     { font-size:12px;color:var(--text-dim);line-height:1.5 }
.pr-err      { font-size:12px;color:var(--red);margin-top:6px;font-weight:600 }

/* ── Buttons ── */
.pr-btn     { display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 18px;border-radius:9px;font-size:13px;font-weight:700;border:none;cursor:pointer;transition:all var(--tr);font-family:var(--font);white-space:nowrap }
.pr-btn:disabled { opacity:.5;cursor:not-allowed }
.pr-btn-pr  { background:var(--accent);color:#fff;box-shadow:0 3px 10px rgba(59,111,212,.25) }
.pr-btn-pr:hover:not(:disabled) { opacity:.88 }
.pr-btn-gh  { background:var(--surface);color:var(--text-sub);border:1.5px solid var(--border) }
.pr-btn-gh:hover { color:var(--text);border-color:var(--border-hi) }
.pr-btn-gr  { background:var(--green);color:#fff }
.pr-btn-gr:hover:not(:disabled) { opacity:.9 }
.pr-chg-btn { padding:5px 11px;border-radius:7px;font-size:12px;font-weight:600;border:1.5px solid var(--border);background:transparent;color:var(--text-sub);cursor:pointer;font-family:var(--font);white-space:nowrap }
.pr-chg-btn:hover { color:var(--accent);border-color:var(--accent) }

/* ── Step 1: sales ── */
.pr-pills  { display:flex;gap:6px;overflow-x:auto;scrollbar-width:none;margin-bottom:14px }
.pr-pills::-webkit-scrollbar { display:none }
.pr-pill   { padding:7px 14px;border-radius:20px;font-size:12px;font-weight:600;border:1.5px solid var(--border);background:transparent;color:var(--text-dim);cursor:pointer;font-family:var(--font);white-space:nowrap;flex-shrink:0 }
.pr-pill.on { background:var(--accent);border-color:var(--accent);color:#fff }
.pr-list   { border:1px solid var(--border);border-radius:10px }
.pr-sale   { width:100%;padding:12px 14px;text-align:left;border:none;border-bottom:1px solid var(--border);background:transparent;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:12px;font-family:var(--font);transition:background var(--tr) }
.pr-sale:last-child { border-bottom:none }
.pr-sale:hover { background:var(--surface2) }
.pr-sale-no  { font-size:13px;font-weight:700;font-family:var(--mono);color:var(--text) }
.pr-sale-meta { font-size:11px;color:var(--text-dim);margin-top:3px }
.pr-amt     { font-size:13px;font-weight:700;font-family:var(--mono);color:var(--text);white-space:nowrap }
.pr-amt small { font-size:10px;font-weight:500;color:var(--text-dim) }
.pr-empty   { text-align:center;padding:28px 12px;color:var(--text-dim);font-size:13px;border:1px dashed var(--border);border-radius:10px }

/* ── Linked sale strip ── */
.pr-salebar { display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 14px;border-radius:10px;border:1px solid var(--border);margin-bottom:14px }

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

/* ── Choice cards (type, refund method, reason, source) ── */
.pr-choices { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px }
.pr-choices.one { grid-template-columns:minmax(0,1fr) }
.pr-choice  { display:flex;align-items:flex-start;gap:12px;padding:14px;border-radius:10px;border:1.5px solid var(--border);background:var(--surface);cursor:pointer;text-align:left;font-family:var(--font);color:var(--text);transition:border-color var(--tr);touch-action:manipulation;width:100% }
.pr-choice:hover { border-color:var(--border-hi) }
.pr-choice.on { border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-dim) }
.pr-radio   { width:18px;height:18px;border-radius:50%;border:2px solid var(--border-hi);flex-shrink:0;margin-top:1px;display:flex;align-items:center;justify-content:center }
.pr-choice.on .pr-radio { border-color:var(--accent) }
.pr-choice.on .pr-radio::after { content:'';width:8px;height:8px;border-radius:50%;background:var(--accent) }
.pr-choice-ttl { font-size:14px;font-weight:700;color:var(--text) }
.pr-choice-sub { font-size:12px;color:var(--text-dim);margin-top:3px;line-height:1.45 }
.pr-tag     { display:inline-block;font-size:10px;font-weight:700;padding:2px 7px;border-radius:20px;background:var(--green-dim);color:var(--green);margin-left:6px;vertical-align:1px }

/* ── Replacement ── */
.pr-repl     { border:1px solid var(--border);border-radius:10px;padding:12px 14px;margin-bottom:10px }
.pr-repl.missing { border-color:var(--amber) }
.pr-repl-for { font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;color:var(--text-dim) }
.pr-repl-row { display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:6px }
.pr-repl-name { font-size:14px;font-weight:700;color:var(--text) }
.pr-stock    { font-size:12px;color:var(--text-sub);margin-top:3px;line-height:1.5 }
.pr-stock b  { font-family:var(--mono);color:var(--text) }
.pr-opt      { width:100%;display:block;text-align:left;padding:12px 14px;border:none;border-bottom:1px solid var(--border);background:transparent;cursor:pointer;font-family:var(--font) }
.pr-opt:hover { background:var(--surface2) }
.pr-opt.on   { box-shadow:inset 3px 0 0 var(--accent) }
.pr-opt-name { font-size:13px;font-weight:700;color:var(--text) }
.pr-chip     { display:inline-block;font-size:11px;font-family:var(--mono);font-weight:600;padding:1px 6px;border-radius:5px;background:var(--amber-dim);color:var(--amber);margin:2px 3px 0 0 }

/* ── Review ── */
.pr-rv       { padding:14px 0;border-bottom:1px solid var(--border) }
.pr-rv:first-child { padding-top:0 }
.pr-rv:last-child { border-bottom:none;padding-bottom:0 }
.pr-rv-head  { display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:8px }
.pr-rv-ttl   { font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--accent) }
.pr-rv-line  { display:flex;justify-content:space-between;gap:12px;font-size:13px;padding:3px 0;color:var(--text-sub) }
.pr-rv-line b { color:var(--text);font-weight:700 }
.pr-rv-val   { font-family:var(--mono);font-weight:700;color:var(--text);white-space:nowrap }

/* ── Summary (desktop side) ── */
.pr-sc      { background:var(--surface);border-radius:var(--r);box-shadow:var(--shadow-card) }
.pr-sc-head { padding:14px 18px;border-bottom:1px solid var(--border);font-size:13px;font-weight:700 }
.pr-sc-body { padding:14px 18px }
.pr-d-row   { display:flex;align-items:center;justify-content:space-between;gap:10px;padding:6px 0;font-size:12px }
.pr-d-row + .pr-d-row { border-top:1px solid var(--border) }
.pr-d-lbl   { color:var(--text-dim) }
.pr-d-val   { font-family:var(--mono);font-weight:700;color:var(--text);text-align:right }
.pr-ref-amt { font-size:26px;font-weight:800;font-family:var(--mono);color:var(--green);letter-spacing:-1px;line-height:1.1;margin-top:4px }

/* ── Notices ── */
.pr-al       { padding:10px 14px;border-radius:8px;display:flex;align-items:flex-start;gap:8px;font-size:12px;line-height:1.45;margin-bottom:12px }
.pr-al.amber { background:var(--amber-dim);color:var(--amber) }
.pr-al.red   { background:var(--red-dim);color:var(--red) }
.pr-al.info  { background:var(--accent-dim);color:var(--accent) }

/* ── Bottom action bar ── */
.pr-bar      { position:sticky;bottom:0;z-index:20;background:var(--surface);border-radius:var(--r) var(--r) 0 0;
               box-shadow:0 -4px 16px rgba(26,31,54,.08), 0 0 0 1px var(--border);
               padding:12px 16px calc(12px + var(--m-safe-bottom, 0px));display:flex;align-items:center;justify-content:space-between;gap:12px }
.pr-bar-info { min-width:0 }
.pr-bar-main { font-size:14px;font-weight:800;font-family:var(--mono);color:var(--text);white-space:nowrap }
.pr-bar-sub  { font-size:11px;color:var(--text-dim);white-space:nowrap;overflow:hidden;text-overflow:ellipsis }
.pr-bar-btns { display:flex;gap:8px;flex-shrink:0 }

@media(max-width:1000px) {
    .pr-grid { grid-template-columns:minmax(0,1fr) }
    .pr-side { display:none }
}
@media(max-width:640px) {
    .pr-hdr { margin-bottom:12px }
    .pr-steps-list { display:none }
    .pr-steps-m { display:block }
    .pr-card-head { padding:14px 16px }
    .pr-card-body { padding:14px 16px }
    .pr-2col, .pr-choices { grid-template-columns:minmax(0,1fr) }
    .pr-inp, .m-sheet .pr-inp { font-size:16px }
    .pr-bar { margin:0 -8px;border-radius:0 }
    .pr-bar-btns .pr-btn { padding:11px 16px }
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
        $stepNames = [
            1 => 'Sale',
            2 => 'Products',
            3 => 'Refund or exchange',
            4 => $isExchange ? 'Replacement' : 'Refund method',
            5 => 'Customer & reason',
            6 => 'Review',
        ];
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
        $options   = collect($this->replacementOptions)->keyBy('id');
        $stockText = function ($o) use ($plural) {
            $t = $o['sealed'] > 0 ? $plural($o['sealed'], 'sealed box', 'sealed boxes') . ' of ' . $o['ipb'] . ' pcs' : 'No sealed box';
            $n = count($o['opened']);
            if ($n > 0) $t .= ' · ' . $plural($n, 'opened box', 'opened boxes');
            return $t;
        };
        $methodLabel = $refundMethod === 'credit_balance'
            ? 'Reduce debt'
            : ($this->refundMethodOptions[$refundMethod]['label'] ?? ucwords(str_replace('_', ' ', $refundMethod)));
    @endphp

    @if(session()->has('error'))
        <div class="pr-al red" style="font-weight:600">{{ session('error') }}</div>
    @endif

    {{-- Header --}}
    <div class="pr-hdr m-page-head">
        <div>
            <h1 class="pr-hdr-ttl m-dup-title">Process Return</h1>
            <p class="pr-hdr-sub">{{ $shopName }}</p>
        </div>
        <a href="{{ route('shop.returns.index') }}" class="pr-back-btn">
            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7-7l-7 7 7 7"/></svg>
            Back to Returns
        </a>
    </div>

    {{-- Stepper: every step on wide screens, "Step n of 6" on phones --}}
    <div class="pr-steps">
        <div class="pr-steps-list">
            @foreach($stepNames as $n => $label)
                <button type="button" class="pr-step {{ $n === $step ? 'on' : '' }} {{ $n < $step ? 'can' : '' }}"
                        @if($n < $step) wire:click="goToStep({{ $n }})" @else disabled @endif>
                    <span class="pr-step-n {{ $n < $step ? 'done' : ($n === $step ? 'active' : 'todo') }}">
                        @if($n < $step)
                            <svg width="11" height="11" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        @else
                            {{ $n }}
                        @endif
                    </span>
                    <span class="pr-step-lbl">{{ $label }}</span>
                </button>
            @endforeach
        </div>
        <div class="pr-steps-m">
            <div class="pr-steps-m-top">
                <span class="pr-steps-m-ttl">{{ $stepNames[$step] }}</span>
                <span class="pr-steps-m-of">Step {{ $step }} of {{ count($stepNames) }}</span>
            </div>
            <div class="pr-prog"><div style="width:{{ round($step / count($stepNames) * 100) }}%"></div></div>
        </div>
    </div>

    <div class="pr-grid">
        <div>

            {{-- Linked sale, on every step after the first --}}
            @if($step > 1 && $linkedSale)
                <div class="pr-salebar">
                    <div style="min-width:0">
                        <div class="pr-sale-no">{{ $linkedSale->sale_number }}</div>
                        <div class="pr-sale-meta">{{ $linkedSale->customer_name ?: 'Walk-in' }} · {{ local_time($linkedSale->sale_date)->format('d M Y') }} · {{ number_format($linkedSale->total) }} RWF</div>
                    </div>
                    <button type="button" wire:click="changeSale" class="pr-chg-btn">Change sale</button>
                </div>
            @endif

            {{-- ── 1 · Sale ── --}}
            @if($step === 1)
                <div class="pr-card">
                    <div class="pr-card-head">
                        <div class="pr-card-ttl">Which sale is it from?</div>
                        <div class="pr-card-sub">Browse by day, or search by sale number, customer name or phone.</div>
                    </div>
                    <div class="pr-card-body">
                        <div class="pr-pills">
                            @foreach(['today' => 'Today', 'yesterday' => 'Yesterday', 'this_week' => 'This week', 'this_month' => 'This month'] as $key => $label)
                                <button type="button" wire:click="loadSalesByPeriod('{{ $key }}')" class="pr-pill {{ $salePeriod === $key && $showQuickSales ? 'on' : '' }}">{{ $label }}</button>
                            @endforeach
                        </div>

                        <div style="position:relative;margin-bottom:14px">
                            <input type="text" wire:model.live.debounce.300ms="saleSearch" wire:focus="$set('showSaleSearchDropdown', true)"
                                   placeholder="Sale number, customer name or phone…" class="pr-inp ico">
                            <svg class="pr-inp-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>

                        @if(count($saleSearchResults) > 0)
                            <div class="pr-list">
                                @foreach($saleSearchResults as $result)
                                    <button type="button" class="pr-sale" wire:click="selectSale({{ $result['id'] }})" wire:key="sale-{{ $result['id'] }}">
                                        <div style="min-width:0">
                                            <div class="pr-sale-no">{{ $result['sale_number'] }}</div>
                                            <div class="pr-sale-meta">
                                                {{ $result['customer_name'] ?: 'Walk-in' }} · {{ $result['created_at'] }}
                                                · {{ $result['items_count'] }} {{ $result['items_count'] === 1 ? 'line' : 'lines' }}
                                            </div>
                                        </div>
                                        <span class="pr-amt">{{ number_format($result['total']) }} <small>RWF</small></span>
                                    </button>
                                @endforeach
                            </div>
                        @elseif($showQuickSales || strlen($saleSearch) >= 2)
                            <div class="pr-empty">No sales found. Try another day or search.</div>
                        @else
                            <div class="pr-empty">Pick a day above or type to search.</div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- ── 2 · Products ── --}}
            @if($step === 2)
                <div class="pr-card">
                    <div class="pr-card-head">
                        <div class="pr-card-ttl">What comes back?</div>
                        <div class="pr-card-sub">Tap a product to say how much comes back and in what condition.</div>
                    </div>
                    <div class="pr-card-body">
                        @if($existingReturnWarning)
                            <div class="pr-al amber">{{ $existingReturnWarning }}</div>
                        @endif
                        @if($saleAgeWarning)
                            <div class="pr-al amber">This sale is over 7 days old.</div>
                        @endif
                        @if($linkedSale)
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
                                                    <span x-show="total() - damaged > 0" style="color:var(--green)" x-text="plural(total() - damaged, 'piece', 'pieces') + ' in good condition'"></span>
                                                    <span x-show="damaged > 0" style="color:var(--red)" x-text="plural(damaged, 'piece', 'pieces') + ' damaged'"></span>
                                                </div>
                                                <div class="pr-outc-note" x-show="boxes > 0 && damaged > pieces && damaged < total()">
                                                    A box with damaged pieces comes back opened. The shop decides under Damaged Goods what happens to each piece.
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

            {{-- ── 3 · Refund or exchange ── --}}
            @if($step === 3)
                <div class="pr-card">
                    <div class="pr-card-head">
                        <div class="pr-card-ttl">Refund or exchange?</div>
                    </div>
                    <div class="pr-card-body">
                        <div class="pr-choices">
                            <button type="button" class="pr-choice {{ !$isExchange ? 'on' : '' }}" wire:click="$set('isExchange', false)">
                                <span class="pr-radio"></span>
                                <span>
                                    <span class="pr-choice-ttl">Refund</span>
                                    <span class="pr-choice-sub" style="display:block">The customer gets the money back{{ $totals['refund'] > 0 ? ': about ' . number_format($totals['refund']) . ' RWF' : '' }}.</span>
                                </span>
                            </button>
                            <button type="button" class="pr-choice {{ $isExchange ? 'on' : '' }}" wire:click="$set('isExchange', true)">
                                <span class="pr-radio"></span>
                                <span>
                                    <span class="pr-choice-ttl">Exchange</span>
                                    <span class="pr-choice-sub" style="display:block">The customer takes another product of the same value instead.</span>
                                </span>
                            </button>
                        </div>
                        <div class="pr-hint" style="margin-top:12px">
                            Different price? Refund this return, then sell the new product at the till.
                        </div>
                    </div>
                </div>
            @endif

            {{-- ── 4 · Refund method ── --}}
            @if($step === 4 && !$isExchange)
                <div class="pr-card">
                    <div class="pr-card-head">
                        <div class="pr-card-ttl">How does the money go back?</div>
                        <div class="pr-card-sub">Refund {{ number_format($totals['refund']) }} RWF (estimate). The way the customer paid is marked.</div>
                    </div>
                    <div class="pr-card-body">
                        <div class="pr-choices">
                            @foreach($this->refundMethodOptions as $val => $opt)
                                <button type="button" class="pr-choice {{ $refundMethod === $val ? 'on' : '' }}" wire:click="$set('refundMethod', '{{ $val }}')">
                                    <span class="pr-radio"></span>
                                    <span class="pr-choice-ttl">{{ $opt['label'] }}@if($opt['paid_with'])<span class="pr-tag">Paid this way</span>@endif</span>
                                </button>
                            @endforeach
                            @if($this->creditRefundAvailable > 0)
                                <button type="button" class="pr-choice {{ $refundMethod === 'credit_balance' ? 'on' : '' }}" wire:click="$set('refundMethod', 'credit_balance')">
                                    <span class="pr-radio"></span>
                                    <span>
                                        <span class="pr-choice-ttl">Reduce debt</span>
                                        <span class="pr-choice-sub" style="display:block">Take it off the {{ number_format($this->creditRefundAvailable) }} RWF the customer owes this shop. No money is paid out.</span>
                                    </span>
                                </button>
                            @endif
                        </div>
                        @error('refundMethod') <div class="pr-err">{{ $message }}</div> @enderror
                    </div>
                </div>
            @endif

            {{-- ── 4 · Replacement ── --}}
            @if($step === 4 && $isExchange)
                <div class="pr-card" x-data="{ open: false, key: null, forName: '', q: '',
                        show(k, n) { this.key = k; this.forName = n; this.q = ''; this.open = true; $nextTick(() => this.$refs.q && this.$refs.q.focus()) },
                        hit(t) { return !this.q.trim() || t.includes(this.q.trim().toLowerCase()) } }">
                    <div class="pr-card-head">
                        <div class="pr-card-ttl">What does the customer take instead?</div>
                        <div class="pr-card-sub">Same value as what comes back. Opened boxes are used first.</div>
                    </div>
                    <div class="pr-card-body">
                        @if($this->shopWarehouse)
                            <div class="pr-field">
                                <label class="pr-lbl">Give it from</label>
                                <div class="pr-choices">
                                    <button type="button" class="pr-choice {{ $replacementSource === 'shop' ? 'on' : '' }}" wire:click="$set('replacementSource','shop')">
                                        <span class="pr-radio"></span><span class="pr-choice-ttl">This shop</span>
                                    </button>
                                    <button type="button" class="pr-choice {{ $replacementSource === 'warehouse' ? 'on' : '' }}" wire:click="$set('replacementSource','warehouse')">
                                        <span class="pr-radio"></span>
                                        <span>
                                            <span class="pr-choice-ttl">{{ $this->shopWarehouse->name }}</span>
                                            <span class="pr-choice-sub" style="display:block">Handed over by the warehouse, with a signature.</span>
                                        </span>
                                    </button>
                                </div>
                            </div>
                        @endif

                        @foreach($picks as $pk => $pick)
                            @php
                                $pg  = $groups[$pk] ?? null;
                                $sel = $options[$pick['replacement_product_id'] ?? 0] ?? null;
                            @endphp
                            @continue(!$pg)
                            <div class="pr-repl {{ $sel ? '' : 'missing' }}" wire:key="repl-{{ $pk }}">
                                <div class="pr-repl-for">In place of {{ $pg['name'] }} · {{ $pickText($pick) }}</div>
                                <div class="pr-repl-row">
                                    <div style="min-width:0">
                                        @if($sel)
                                            <div class="pr-repl-name">{{ $sel['name'] }}</div>
                                            <div class="pr-stock">{{ $stockText($sel) }}</div>
                                            @if(count($sel['opened']))
                                                <div>@foreach(array_slice($sel['opened'], 0, 6) as $pcs)<span class="pr-chip">{{ $pcs }} pcs</span>@endforeach @if(count($sel['opened']) > 6)<span class="pr-hint">+{{ count($sel['opened']) - 6 }} more</span>@endif</div>
                                            @endif
                                        @else
                                            <div class="pr-hint" style="color:var(--amber);font-weight:600">Not chosen yet</div>
                                        @endif
                                    </div>
                                    <button type="button" class="pr-btn {{ $sel ? 'pr-btn-gh' : 'pr-btn-pr' }}" x-on:click="show(@js($pk), @js($pg['name']))">{{ $sel ? 'Change' : 'Choose' }}</button>
                                </div>
                            </div>
                        @endforeach

                        @if($replacementSource === 'warehouse' && $this->shopWarehouse)
                            <div class="pr-field" style="margin-top:16px">
                                <label class="pr-lbl">How the customer gets it</label>
                                <div class="pr-choices">
                                    <button type="button" class="pr-choice {{ $fulfillmentMethod === 'pickup' ? 'on' : '' }}" wire:click="$set('fulfillmentMethod','pickup')">
                                        <span class="pr-radio"></span><span class="pr-choice-ttl">Pickup at the warehouse</span>
                                    </button>
                                    <button type="button" class="pr-choice {{ $fulfillmentMethod === 'transporter' ? 'on' : '' }}" wire:click="$set('fulfillmentMethod','transporter')">
                                        <span class="pr-radio"></span><span class="pr-choice-ttl">Transporter</span>
                                    </button>
                                </div>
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
                                <div class="pr-hint" style="margin-top:6px">Give the customer the pickup code shown after saving.</div>
                            </div>
                        @endif
                    </div>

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
                            <div style="position:sticky;top:0;background:var(--surface);padding:10px 0;z-index:1">
                                <input type="text" x-ref="q" x-model="q" class="pr-inp" placeholder="Search product or SKU…">
                            </div>
                            @if($options->isEmpty())
                                <div class="pr-empty">Nothing in stock {{ $replacementSource === 'warehouse' ? 'at the warehouse' : 'at this shop' }}.</div>
                            @else
                                <div class="pr-list">
                                    @foreach($options as $o)
                                        <button type="button" class="pr-opt" wire:key="opt-{{ $replacementSource }}-{{ $o['id'] }}"
                                                x-show="hit(@js(mb_strtolower($o['name'] . ' ' . $o['sku'])))"
                                                :class="key && $wire.picks[key] && $wire.picks[key].replacement_product_id == {{ $o['id'] }} ? 'on' : ''"
                                                x-on:click="$wire.chooseReplacement(key, {{ $o['id'] }}); open = false">
                                            <div class="pr-opt-name">{{ $o['name'] }}</div>
                                            <div class="pr-stock">
                                                @if($o['sealed'] > 0)
                                                    <b>{{ $o['sealed'] }}</b> sealed {{ $o['sealed'] === 1 ? 'box' : 'boxes' }} of {{ $o['ipb'] }} pcs
                                                @else
                                                    No sealed box
                                                @endif
                                                @if(count($o['opened']))
                                                    · <b>{{ count($o['opened']) }}</b> opened {{ count($o['opened']) === 1 ? 'box' : 'boxes' }}
                                                @endif
                                            </div>
                                            @if(count($o['opened']))
                                                <div>@foreach(array_slice($o['opened'], 0, 6) as $pcs)<span class="pr-chip">{{ $pcs }} pcs</span>@endforeach @if(count($o['opened']) > 6)<span class="pr-hint">+{{ count($o['opened']) - 6 }} more</span>@endif</div>
                                            @endif
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endif

            {{-- ── 5 · Customer & reason ── --}}
            @if($step === 5)
                <div class="pr-card">
                    <div class="pr-card-head">
                        <div class="pr-card-ttl">Why does it come back?</div>
                    </div>
                    <div class="pr-card-body">
                        <div class="pr-choices" style="margin-bottom:18px">
                            @foreach($returnReasons as $reasonCase)
                                <button type="button" class="pr-choice {{ $reason === $reasonCase->value ? 'on' : '' }}" wire:click="$set('reason', '{{ $reasonCase->value }}')" style="padding:12px 14px">
                                    <span class="pr-radio"></span><span class="pr-choice-ttl" style="font-size:13px">{{ $reasonCase->label() }}</span>
                                </button>
                            @endforeach
                        </div>
                        <div class="pr-2col">
                            <div>
                                <label class="pr-lbl">Customer name</label>
                                <input type="text" wire:model.blur="customerName" placeholder="Optional" class="pr-inp">
                            </div>
                            <div>
                                <label class="pr-lbl">Phone</label>
                                <input type="tel" wire:model.blur="customerPhone" placeholder="Optional" class="pr-inp">
                            </div>
                        </div>
                        <div class="pr-field" style="margin-bottom:0">
                            <label class="pr-lbl">Notes</label>
                            <textarea wire:model.blur="notes" rows="3" placeholder="Optional" class="pr-inp" style="resize:vertical"></textarea>
                        </div>
                    </div>
                </div>
            @endif

            {{-- ── 6 · Review ── --}}
            @if($step === 6)
                <div class="pr-card">
                    <div class="pr-card-head">
                        <div class="pr-card-ttl">Check and confirm</div>
                        <div class="pr-card-sub">Nothing is saved until you confirm.</div>
                    </div>
                    <div class="pr-card-body">
                        @if($this->holdNotice)
                            <div class="pr-al amber">{{ $this->holdNotice }}</div>
                        @endif

                        <div class="pr-rv">
                            <div class="pr-rv-head"><span class="pr-rv-ttl">Coming back</span><button type="button" class="pr-chg-btn" wire:click="goToStep(2)">Edit</button></div>
                            @foreach($picks as $pk => $pick)
                                @php $pg = $groups[$pk] ?? null; @endphp
                                @continue(!$pg)
                                <div class="pr-rv-line">
                                    <span><b>{{ $pg['name'] }}</b> · {{ $pickText($pick) }}
                                        @if($pick['damaged'] > 0)
                                            · <span style="color:var(--red)">{{ $plural($pick['damaged'], 'piece', 'pieces') }} damaged</span>
                                        @endif
                                    </span>
                                    @if(!$isExchange)<span class="pr-rv-val">{{ number_format($totals['by_row'][$pk] ?? 0) }}</span>@endif
                                </div>
                            @endforeach
                            <div class="pr-hint" style="margin-top:6px">Returned pieces wait under Damaged Goods until someone decides: back in stock, sell as is, or dismiss.</div>
                        </div>

                        @if($isExchange)
                            <div class="pr-rv">
                                <div class="pr-rv-head"><span class="pr-rv-ttl">Exchange for</span><button type="button" class="pr-chg-btn" wire:click="goToStep(4)">Edit</button></div>
                                @foreach($picks as $pk => $pick)
                                    @php $sel = $options[$pick['replacement_product_id'] ?? 0] ?? null; $pg = $groups[$pk] ?? null; @endphp
                                    @continue(!$pg)
                                    <div class="pr-rv-line"><span>{{ $pg['name'] }} →</span><b>{{ $sel['name'] ?? '—' }}</b></div>
                                @endforeach
                                <div class="pr-rv-line">
                                    <span>Given from</span>
                                    <b>{{ $replacementSource === 'warehouse' && $this->shopWarehouse
                                        ? $this->shopWarehouse->name . ' · ' . ($fulfillmentMethod === 'transporter' ? 'transporter' : 'pickup')
                                        : 'This shop' }}</b>
                                </div>
                            </div>
                        @else
                            <div class="pr-rv">
                                <div class="pr-rv-head"><span class="pr-rv-ttl">Refund</span><button type="button" class="pr-chg-btn" wire:click="goToStep(4)">Edit</button></div>
                                <div class="pr-rv-line"><span>Method</span><b>{{ $methodLabel }}</b></div>
                                <div class="pr-rv-line"><span>Amount (estimate)</span><span class="pr-rv-val" style="color:var(--green)">{{ number_format($sumRefund) }} RWF</span></div>
                            </div>
                        @endif

                        <div class="pr-rv">
                            <div class="pr-rv-head"><span class="pr-rv-ttl">Customer & reason</span><button type="button" class="pr-chg-btn" wire:click="goToStep(5)">Edit</button></div>
                            <div class="pr-rv-line"><span>Reason</span><b>{{ \App\Enums\ReturnReason::tryFrom($reason)?->label() ?? $reason }}</b></div>
                            <div class="pr-rv-line"><span>Customer</span><b>{{ trim($customerName) !== '' ? $customerName : 'Walk-in' }}{{ trim($customerPhone) !== '' ? ' · ' . $customerPhone : '' }}</b></div>
                            @if(trim((string) $notes) !== '')
                                <div class="pr-rv-line"><span>Notes</span><span style="text-align:right">{{ $notes }}</span></div>
                            @endif
                        </div>
                    </div>
                </div>
            @endif

        </div>

        {{-- Summary (wide screens) --}}
        <div class="pr-side">
            <div class="pr-sc">
                <div class="pr-sc-head">Summary</div>
                <div class="pr-sc-body">
                    @if($totals['rows'] > 0)
                        <div class="pr-d-row"><span class="pr-d-lbl">Products</span><span class="pr-d-val">{{ $totals['rows'] }}</span></div>
                        <div class="pr-d-row"><span class="pr-d-lbl">Pieces coming back</span><span class="pr-d-val">{{ number_format($sumPieces) }}</span></div>
                        @if($totals['damaged'] > 0)
                            <div class="pr-d-row"><span class="pr-d-lbl">Damaged pieces</span><span class="pr-d-val" style="color:var(--red)">{{ number_format($totals['damaged']) }}</span></div>
                        @endif
                        @if($step > 3)
                            <div class="pr-d-row"><span class="pr-d-lbl">Type</span><span class="pr-d-val">{{ $isExchange ? 'Exchange' : 'Refund · ' . $methodLabel }}</span></div>
                        @endif
                        @if(!$isExchange && $sumRefund > 0)
                            <div style="margin-top:10px;padding-top:10px;border-top:1px solid var(--border)">
                                <div class="pr-d-lbl" style="font-size:11px">Refund (estimate)</div>
                                <div class="pr-ref-amt">{{ number_format($sumRefund) }} <span style="font-size:13px;font-weight:500;color:var(--text-dim)">RWF</span></div>
                            </div>
                        @endif
                        @if($this->holdNotice)
                            <div class="pr-al amber" style="margin:12px 0 0">{{ $this->holdNotice }}</div>
                        @endif
                    @else
                        <div class="pr-hint" style="text-align:center;padding:16px 0">Choose what comes back to see the summary.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Bottom bar: where you are, the total, and the next move --}}
    <div class="pr-bar">
        <div class="pr-bar-info">
            @if($totals['rows'] > 0)
                <div class="pr-bar-main">{{ $isExchange ? $plural($sumPieces, 'piece', 'pieces') : number_format($sumRefund) . ' RWF' }}</div>
                <div class="pr-bar-sub">{{ $isExchange ? 'Exchange' : $plural($sumPieces, 'piece', 'pieces') . ' back' }}{{ $this->holdNotice ? ' · needs the owner' : '' }}</div>
            @else
                <div class="pr-bar-sub">{{ $step === 1 ? 'Choose a sale to start' : 'Nothing chosen yet' }}</div>
            @endif
        </div>
        <div class="pr-bar-btns">
            @if($step > 1)
                <button type="button" class="pr-btn pr-btn-gh" wire:click="previousStep">Back</button>
            @endif
            @if($step === 6)
                <button type="button" class="pr-btn pr-btn-gr" wire:click="submitReturn" wire:loading.attr="disabled" wire:target="submitReturn">
                    <span wire:loading.remove wire:target="submitReturn">{{ $this->holdNotice ? 'Send to the owner' : 'Confirm return' }}</span>
                    <span wire:loading wire:target="submitReturn" style="display:none">Saving…</span>
                </button>
            @elseif($step > 1)
                <button type="button" class="pr-btn pr-btn-pr" wire:click="nextStep" @disabled($step === 2 && count($picks) === 0)>
                    Continue
                    <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-7-7l7 7-7 7"/></svg>
                </button>
            @endif
        </div>
    </div>

    @endif

</div>
