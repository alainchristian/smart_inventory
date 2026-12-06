{{--
  "Where the money is" for the browser-print Daily Report (owner + shop). Uses the
  host page's .cell / table styles; full width. Vars: $trail, $variant ('owner'|'shop').
--}}
@php
    $mt   = app(\App\Services\DayClose\MoneyTrailService::class);
    $mtF  = fn ($v, $plus) => ($v < 0 ? '−' : ($plus && $v > 0 ? '+' : '')) . number_format(abs($v));
    $mtBlocks = $trail['too_long'] ? [] : $mt->sections($trail);
    usort($mtBlocks, fn ($a, $b) => ($b['scope'] === 'business') <=> ($a['scope'] === 'business')); // All locations first
@endphp
<style>
.mtp td, .mtp th { white-space:nowrap; text-align:right; }
.mtp td:first-child, .mtp th:first-child { text-align:left; }
.mtp tr.mtp-strong td:first-child { font-weight:700; }
.mtp tr.mtp-sec td { font-weight:800; text-transform:uppercase; letter-spacing:.4px; text-align:left; border-bottom:1px solid var(--line); padding-top:10px; }
.mtp tr.mtp-close td { border-top:2px solid var(--line); }
.mtp tr.mtp-close td:first-child { font-weight:800; }
.mtp .mtp-note { font-size:11px; padding:6px 14px 0; white-space:normal; text-align:left; }
.mtp .mtp-credit { font-size:11px; padding:8px 14px 10px; white-space:normal; text-align:left; }
</style>
@if($trail['too_long'])
    <div class="cell span-2 mtp" style="margin-bottom:22px">
        @if($variant === 'owner')<div class="cell-head"><span class="dot c-green"></span><span class="cell-title">Where the money is</span></div>@else<div class="section-heading">Where the money is</div>@endif
        <p class="mtp-note">Pick {{ \App\Services\DayClose\MoneyTrailService::MAX_SESSIONS }} days or fewer to see how each channel moved.</p>
    </div>
@else
@php
    $mtEstAny = collect($mtBlocks)->contains(fn ($b) => $b['channels']['cash']['estimated'] || $b['channels']['momo']['estimated'] || $b['channels']['bank']['estimated']);
    $mtTitle = 'Where the money is';
@endphp
<div class="cell span-2 mtp" style="margin-bottom:22px">
    @if($variant === 'owner')<div class="cell-head"><span class="dot c-green"></span><span class="cell-title">{{ $mtTitle }}</span></div>@else<div class="section-heading">{{ $mtTitle }}</div>@endif
    @php $mtCols2 = $mt->accountColumns($mtBlocks); @endphp
    <table>
        <thead><tr><th>Account</th>@foreach($mtCols2 as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach($mtBlocks as $b)
                @php $acc = $mt->accounts($b); @endphp
                <tr class="mtp-sec"><td colspan="{{ count($mtCols2) + 1 }}">{{ $b['title'] }}@if($b['channels']['cash']['estimated'] || $b['channels']['momo']['estimated'] || $b['channels']['bank']['estimated']) (includes today's open register, expected)@endif</td></tr>
                @foreach($acc['rows'] as $r)
                    <tr class="{{ $r['total'] ? 'mtp-close' : '' }}">
                        <td>{{ $r['label'] }}</td>
                        @foreach($mtCols2 as $k => $label)<td>{{ $mt->accountCell($k, $r['cells'][$k] ?? null, $r['total']) }}</td>@endforeach
                    </tr>
                @endforeach
                @if($acc['moves'])<tr><td colspan="{{ count($mtCols2) + 1 }}" class="mtp-note" style="text-align:left">Moved: {{ implode(' · ', $acc['moves']) }}</td></tr>@endif
            @endforeach
        </tbody>
    </table>
    @foreach($mtBlocks as $b)
        @foreach(collect($mt->notes($b))->filter(fn ($n) => in_array($n[0], ['warn', 'bad'], true)) as [$tone, $text, $link])<div class="mtp-note">{{ count($mtBlocks) > 1 ? $b['title'] . ': ' : '' }}{{ $text }}</div>@endforeach
    @endforeach
    <table style="margin-top:10px">
        <thead><tr><th>Credit</th><th>Given (not money yet)</th><th>Repaid</th><th>Written off</th><th>Still owed today</th><th>Before the system</th></tr></thead>
        <tbody>
            @foreach($mtBlocks as $b)
                <tr class="{{ $b['scope'] === 'business' ? 'mtp-close' : '' }}">
                    <td>{{ $b['title'] }}</td>
                    <td>{{ number_format($b['credit']['given']) }}</td><td>{{ number_format($b['credit']['repaid']) }}</td>
                    <td>{{ number_format($b['credit']['written_off']) }}</td><td>{{ number_format($b['credit']['owed_now']) }}</td><td>{{ number_format($b['credit']['old_owed']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif
