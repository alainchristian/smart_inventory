{{--
    "Where the money is" — each channel from opening to closing (+ credit).
    Included right after the Summary on the owner and shop Daily Report.
    $trail = MoneyTrailService::build(); $canRecord = owner can add balance entries. Prefix mt-.
--}}
@php
    $mtCols = ['cash' => 'Cash', 'momo' => 'MoMo', 'bank' => 'Bank / card'];
    $mtN    = fn ($v) => number_format(abs($v));
    $mtS    = fn ($v, $plus = false) => ($v < 0 ? '−' : ($plus && $v > 0 ? '+' : '')) . number_format(abs($v));
    $mtSvc = app(\App\Services\DayClose\MoneyTrailService::class);
    $mtBlocks = $trail['too_long'] ? [] : $mtSvc->sections($trail);
    // "All locations" first; the per-shop sections open on demand
    usort($mtBlocks, fn ($a, $b) => ($b['scope'] === 'business') <=> ($a['scope'] === 'business'));
    $mtHasAll   = collect($mtBlocks)->contains(fn ($b) => $b['scope'] === 'business');
    $mtShopCnt  = collect($mtBlocks)->filter(fn ($b) => $b['scope'] !== 'business')->count();
@endphp
<div class="mt-wrap">
<style>
.mt-wrap { grid-column:1 / -1;min-width:0;display:flex;flex-direction:column;gap:20px }
.mt-card { background:var(--surface);border:none;border-radius:var(--r);box-shadow:var(--shadow-card);min-width:0 }
.mt-head { padding:14px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap }
.mt-title { font-size:13px;font-weight:700;color:var(--text);margin:0 }
.mt-sub { font-size:12px;color:var(--text-dim);margin-top:2px }
.mt-scroll { overflow-x:auto;-webkit-overflow-scrolling:touch }
.mt-table { width:100%;border-collapse:collapse;min-width:720px }
.mt-table thead tr { border-bottom:2px solid var(--border) }
.mt-table th { padding:10px 16px;font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim);white-space:nowrap;text-align:right }
.mt-table th:first-child { text-align:left }
.mt-table td { padding:10px 16px;font-size:13px;color:var(--text-sub);white-space:nowrap;text-align:right;border-bottom:1px solid var(--border) }
.mt-table td:first-child { text-align:left }
.mt-table tbody tr:last-child td { border-bottom:none }
.mt-v { font-family:var(--mono);font-weight:500;font-size:13.5px;color:var(--text);letter-spacing:0 }
.mt-v.neg { color:var(--red) } .mt-v.pos { color:var(--green) } .mt-v.dim { color:var(--text-dim) }
.mt-row-open td:first-child, .mt-row-close td:first-child { font-weight:700;color:var(--text) }
.mt-row-open td, .mt-row-close td { color:var(--text) }
.mt-row-close td { border-top:2px solid var(--border);border-bottom:none }
.mt-lbl-sub { font-size:11px;color:var(--text-dim);font-weight:500;margin-left:6px }
.mt-moves td { padding:8px 16px;font-size:12px;color:var(--text-dim);text-align:left !important;border-bottom:1px solid var(--border) }
.mt-sec td { padding:9px 16px;font-size:12px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;color:var(--text);background:var(--surface2);border-bottom:1px solid var(--border);text-align:left }
.mt-sec.all td { color:var(--accent) }
.mt-sec-sub { font-size:11px;font-weight:500;color:var(--text-dim);text-transform:none;letter-spacing:0;margin-left:8px }
.mt-credit-tbl { border-top:2px solid var(--border) }
.mt-credit-tbl .mt-cap { padding:10px 16px 0;font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim) }
.mt-notes { padding:12px 20px;border-top:1px solid var(--border);display:flex;flex-direction:column;gap:6px }
.mt-note { font-size:12px;color:var(--text-dim);line-height:1.5 }
.mt-note.warn { color:var(--amber) } .mt-note.bad { color:var(--red) }
.mt-note a { color:var(--accent);font-weight:600;text-decoration:none }
.mt-credit { display:grid;grid-template-columns:repeat(5,minmax(0,1fr));border-top:1px solid var(--border) }
.mt-credit > div { padding:12px 20px;min-width:0 }
.mt-credit > div + div { border-left:1px solid var(--border) }
.mt-credit-l { font-size:11px;color:var(--text-dim);white-space:nowrap }
.mt-credit-v { font:500 14px var(--mono);color:var(--text);margin-top:2px;white-space:nowrap }
.mt-toggle { display:inline-flex;align-items:center;gap:6px;padding:6px 12px;font-size:12px;font-weight:600;color:var(--text-sub);background:var(--surface);border:1px solid var(--border);border-radius:var(--r-sm, 8px);cursor:pointer }
.mt-toggle:hover { background:var(--surface2);color:var(--text) }
.mt-toggle svg { transition:transform .15s }
.mt-toggle.open svg { transform:rotate(180deg) }
.mt-too-long { padding:20px;font-size:13px;color:var(--text-dim) }
@media (max-width:900px) { .mt-credit { grid-template-columns:repeat(2,minmax(0,1fr)) } .mt-credit > div:nth-child(odd) { border-left:none } .mt-credit > div { border-top:1px solid var(--border) } }
@media (max-width:640px) { .mt-head, .mt-notes, .mt-credit > div { padding-left:12px;padding-right:12px } .mt-table th, .mt-table td { padding-left:10px;padding-right:10px } }
/* Phones: the table scrolls sideways, but the account name stays on the left and Balance on the right */
@media (max-width:640px) {
    .mt-table th:first-child, .mt-table td:first-child { position:sticky;left:0;z-index:1;background:var(--surface);min-width:64px }
    .mt-acct th, .mt-acct td { padding-left:8px;padding-right:8px }
    .mt-acct .mt-v { font-size:12.5px }
    .mt-acct { min-width:0;width:max-content }
    .mt-acct th { white-space:normal;line-height:1.25;vertical-align:bottom;max-width:84px }
    .mt-acct th:last-child, .mt-acct td:last-child { position:sticky;right:0;z-index:1;background:var(--surface);box-shadow:-8px 0 8px -8px rgba(0,0,0,.25) }
    .mt-table tr.mt-sec td, .mt-table tr.mt-moves td { position:static;box-shadow:none;min-width:0 }
    .mt-table tr.mt-sec td { background:var(--surface2) }
    .mt-table tr.mt-moves td { background:var(--surface) }
}
</style>

@if($trail['too_long'])
    <div class="mt-card"><div class="mt-too-long"><strong style="color:var(--text)">Where the money is</strong> — pick {{ \App\Services\DayClose\MoneyTrailService::MAX_SESSIONS }} days or fewer to see how each channel moved.</div></div>
@else
@php
    $estimated = collect($mtBlocks)->contains(fn ($b) => $b['channels']['cash']['estimated'] || $b['channels']['momo']['estimated'] || $b['channels']['bank']['estimated']);
    $hasAll = collect($mtBlocks)->contains(fn ($b) => $b['scope'] === 'business');
    // Only what needs attention; the explanations are gone
    $mtNotes = collect($mtBlocks)->flatMap(fn ($b) => collect($mtSvc->notes($b))->filter(fn ($n) => in_array($n[0], ['warn', 'bad'], true))->map(fn ($n) => [$n[0], (count($mtBlocks) > 1 ? $b['title'] . ': ' : '') . $n[1], $n[2]]))->all();
@endphp
<div class="mt-card" wire:key="mt-card" x-data="{ shops: {{ $mtHasAll ? 'false' : 'true' }} }">
    <div class="mt-head">
        <div>
            <h2 class="mt-title">Where the money is</h2>
            @if($estimated)<div class="mt-sub">Includes today's open register (expected, not counted yet)</div>@endif
        </div>
        <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">
        @if($canRecord && $hasAll)
            <a href="{{ route('owner.finance.balances') }}" wire:navigate style="font-size:12px;font-weight:600;color:var(--accent);text-decoration:none">Record a real balance →</a>
        @endif
        @if($mtHasAll && $mtShopCnt > 0)
            <button type="button" class="mt-toggle" :class="{ open: shops }" x-on:click="shops = ! shops" :aria-expanded="shops">
                <span x-text="shops ? 'Hide locations' : 'Show {{ $mtShopCnt }} {{ \Illuminate\Support\Str::plural('location', $mtShopCnt) }}'">Show {{ $mtShopCnt }} {{ \Illuminate\Support\Str::plural('location', $mtShopCnt) }}</span>
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
        @endif
        </div>
    </div>
    @php $mtCols2 = $mtSvc->accountColumns($mtBlocks); @endphp
    <div class="mt-scroll m-scroll">
    <table class="mt-table mt-acct">
        <thead><tr><th>Account</th>@foreach($mtCols2 as $k => $label)<th>{{ $label }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach($mtBlocks as $b)
                @php $bEst = $b['channels']['cash']['estimated'] || $b['channels']['momo']['estimated'] || $b['channels']['bank']['estimated']; $acc = $mtSvc->accounts($b); $hide = $b['scope'] !== 'business' && $mtHasAll; @endphp
                <tr class="mt-sec {{ $b['scope'] === 'business' ? 'all' : '' }}" wire:key="mt-sec-{{ $b['shop_id'] ?? 'all' }}" @if($hide) x-show="shops" x-cloak @endif>
                    <td colspan="{{ count($mtCols2) + 1 }}">{{ $b['title'] }}@if($bEst)<span class="mt-sec-sub">includes today's open register</span>@endif</td>
                </tr>
                @foreach($acc['rows'] as $r)
                    <tr class="{{ $r['total'] ? 'mt-row-close' : '' }}" wire:key="mt-r-{{ $b['shop_id'] ?? 'all' }}-{{ $loop->index }}" @if($hide) x-show="shops" x-cloak @endif>
                        <td>{{ $r['label'] }}</td>
                        @foreach($mtCols2 as $k => $label)
                            @php $v = $r['cells'][$k] ?? null; $txt = $mtSvc->accountCell($k, $v, $r['total']); @endphp
                            <td><span class="mt-v {{ $txt === '—' ? 'dim' : ($k === 'unexplained' && $v ? 'neg' : '') }}">{{ $txt }}</span></td>
                        @endforeach
                    </tr>
                @endforeach
                @if($acc['moves'])
                    <tr class="mt-moves" wire:key="mt-m-{{ $b['shop_id'] ?? 'all' }}" @if($hide) x-show="shops" x-cloak @endif><td colspan="{{ count($mtCols2) + 1 }}">Moved: {{ implode(' · ', $acc['moves']) }}</td></tr>
                @endif
            @endforeach
        </tbody>
    </table>
    </div>

    @if($mtNotes)
    <div class="mt-notes">
        @foreach($mtNotes as [$tone, $text, $link])
            <div class="mt-note {{ $tone }}">{{ $text }} @if($link === 'record' && $canRecord)<a href="{{ route('owner.finance.balances') }}" wire:navigate>Record it</a>@elseif($link === 'record')Ask the owner.@endif</div>
        @endforeach
    </div>
    @endif

    {{-- Credit: one table, a row per location (the all-locations row is the total) --}}
    <div class="mt-credit-tbl">
        <div class="mt-cap">Credit</div>
        <div class="mt-scroll">
        <table class="mt-table" style="min-width:640px">
            <thead><tr><th>&nbsp;</th><th>Given <span style="text-transform:none;font-weight:500">(not money yet)</span></th><th>Repaid</th><th>Written off</th><th>Still owed today</th><th>Of which before the system</th></tr></thead>
            <tbody>
                @foreach($mtBlocks as $b)
                    <tr class="{{ $b['scope'] === 'business' && $mtShopCnt > 0 ? 'mt-row-close' : '' }}" wire:key="mt-c-{{ $b['shop_id'] ?? 'all' }}" @if($b['scope'] !== 'business') x-show="shops" x-cloak @endif>
                        <td>{{ $b['title'] }}</td>
                        <td><span class="mt-v">{{ number_format($b['credit']['given']) }}</span></td>
                        <td><span class="mt-v">{{ number_format($b['credit']['repaid']) }}</span></td>
                        <td><span class="mt-v">{{ number_format($b['credit']['written_off']) }}</span></td>
                        <td><span class="mt-v">{{ number_format($b['credit']['owed_now']) }}</span></td>
                        <td><span class="mt-v">{{ number_format($b['credit']['old_owed']) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </div>
</div>
@endif
</div>
