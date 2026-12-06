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
@endphp
<div class="mt-wrap">
<style>
.mt-wrap { grid-column:1 / -1;min-width:0;display:flex;flex-direction:column;gap:20px }
.mt-card { background:var(--surface);border:none;border-radius:var(--r);box-shadow:var(--shadow-card);min-width:0 }
.mt-head { padding:14px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap }
.mt-title { font-size:13px;font-weight:700;color:var(--text);margin:0 }
.mt-sub { font-size:12px;color:var(--text-dim);margin-top:2px }
.mt-scroll { overflow-x:auto;-webkit-overflow-scrolling:touch }
.mt-table { width:100%;border-collapse:collapse;min-width:560px }
.mt-table thead tr { border-bottom:2px solid var(--border) }
.mt-table th { padding:10px 16px;font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim);white-space:nowrap;text-align:right }
.mt-table th:first-child { text-align:left }
.mt-table td { padding:10px 16px;font-size:13px;color:var(--text-sub);white-space:nowrap;text-align:right;border-bottom:1px solid var(--border) }
.mt-table td:first-child { text-align:left }
.mt-table tbody tr:last-child td { border-bottom:none }
.mt-v { font-family:var(--mono);font-weight:700;color:var(--text) }
.mt-v.neg { color:var(--red) } .mt-v.pos { color:var(--green) } .mt-v.dim { color:var(--text-dim);font-weight:500 }
.mt-row-open td, .mt-row-close td { font-weight:700;color:var(--text) }
.mt-row-close td { border-top:2px solid var(--border);border-bottom:none }
.mt-lbl-sub { font-size:11px;color:var(--text-dim);font-weight:500;margin-left:6px }
.mt-gap td { background:var(--red-dim) }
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
.mt-credit-v { font:700 14px var(--mono);color:var(--text);margin-top:2px;white-space:nowrap }
.mt-too-long { padding:20px;font-size:13px;color:var(--text-dim) }
@media (max-width:900px) { .mt-credit { grid-template-columns:repeat(2,minmax(0,1fr)) } .mt-credit > div:nth-child(odd) { border-left:none } .mt-credit > div { border-top:1px solid var(--border) } }
@media (max-width:640px) { .mt-head, .mt-notes, .mt-credit > div { padding-left:12px;padding-right:12px } .mt-table th, .mt-table td { padding-left:10px;padding-right:10px } }
</style>

@if($trail['too_long'])
    <div class="mt-card"><div class="mt-too-long"><strong style="color:var(--text)">Where the money is</strong> — pick {{ \App\Services\DayClose\MoneyTrailService::MAX_SESSIONS }} days or fewer to see how each channel moved.</div></div>
@else
@php
    $estimated = collect($mtBlocks)->contains(fn ($b) => $b['channels']['cash']['estimated'] || $b['channels']['momo']['estimated'] || $b['channels']['bank']['estimated']);
    $hasAll = collect($mtBlocks)->contains(fn ($b) => $b['scope'] === 'business');
    $mtNotes = collect($mtBlocks)->flatMap(fn ($b) => collect($mtSvc->notes($b))->map(fn ($n) => [$n[0], (count($mtBlocks) > 1 ? $b['title'] . ': ' : '') . $n[1], $n[2]]))->all();
@endphp
<div class="mt-card" wire:key="mt-card">
    <div class="mt-head">
        <div>
            <h2 class="mt-title">Where the money is</h2>
            <div class="mt-sub">
                One table, a section per location. Every column adds up: opening + in − out ± moves = balance.
                @if($hasAll) The last section adds the locations up and carries the real MoMo / bank balance.@endif
                @if($estimated) · includes today's open register (expected, not counted yet)@endif
            </div>
        </div>
        @if($canRecord && $hasAll)
            <a href="{{ route('owner.finance.balances') }}" wire:navigate style="font-size:12px;font-weight:600;color:var(--accent);text-decoration:none">Record a real balance →</a>
        @endif
    </div>
    <div class="mt-scroll">
    <table class="mt-table">
        <thead><tr><th>&nbsp;</th>@foreach($mtCols as $label)<th>{{ $label }}</th>@endforeach<th>Total</th></tr></thead>
        <tbody>
            @foreach($mtBlocks as $b)
                @php $bEst = $b['channels']['cash']['estimated'] || $b['channels']['momo']['estimated'] || $b['channels']['bank']['estimated']; @endphp
                <tr class="mt-sec {{ $b['scope'] === 'business' ? 'all' : '' }}" wire:key="mt-sec-{{ $b['shop_id'] ?? 'all' }}">
                    <td colspan="5">{{ $b['title'] }}@if($bEst)<span class="mt-sec-sub">includes today's open register</span>@endif</td>
                </tr>
                @foreach($mtSvc->rows($b) as $r)
                    <tr class="{{ ['open' => 'mt-row-open', 'close' => 'mt-row-close', 'gap' => 'mt-gap', 'net' => 'mt-row-open', 'line' => ''][$r['kind']] }}" wire:key="mt-r-{{ $b['shop_id'] ?? 'all' }}-{{ $loop->index }}">
                        <td>{{ $r['label'] }} @if($r['kind'] === 'close' && $bEst)<span class="mt-lbl-sub">expected</span>@endif</td>
                        @foreach($r['values'] as $v)
                            <td><span class="mt-v {{ $v === null || $v === 0 ? 'dim' : ($r['kind'] === 'gap' ? 'neg' : '') }}">{{ $v === null || ($v === 0 && ! in_array($r['kind'], ['open', 'close', 'net'], true)) ? '—' : $mtS($v, $r['plus']) }}</span></td>
                        @endforeach
                    </tr>
                @endforeach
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
                    <tr class="{{ $b['scope'] === 'business' ? 'mt-row-close' : '' }}" wire:key="mt-c-{{ $b['shop_id'] ?? 'all' }}">
                        <td>{{ $b['title'] }}</td>
                        <td><span class="mt-v" style="color:var(--amber)">{{ number_format($b['credit']['given']) }}</span></td>
                        <td><span class="mt-v" style="color:var(--green)">{{ number_format($b['credit']['repaid']) }}</span></td>
                        <td><span class="mt-v">{{ number_format($b['credit']['written_off']) }}</span></td>
                        <td><span class="mt-v" style="color:var(--amber)">{{ number_format($b['credit']['owed_now']) }}</span></td>
                        <td><span class="mt-v">{{ number_format($b['credit']['old_owed']) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </div>
</div>
<div class="mt-note" style="padding:0 4px">Cash is checked by the count at close. MoMo and bank are one account for the whole business; the owner's recorded balance carries forward. The Summary's Balance leaves out refunds and money moved to the bank, so it can differ from the totals here.</div>
@endif
</div>
