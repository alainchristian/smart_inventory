{{--
  "Where the money is" for the browser-print Daily Report (owner + shop). Uses the
  host page's .cell / table styles; full width. Vars: $trail, $variant ('owner'|'shop').
--}}
@php
    $mt   = app(\App\Services\DayClose\MoneyTrailService::class);
    $mtF  = fn ($v, $plus) => ($v < 0 ? '−' : ($plus && $v > 0 ? '+' : '')) . number_format(abs($v));
    $mtBlocks = collect($trail['total'] ? [$trail['total']] : [])->concat($trail['shops']);
@endphp
<style>
.mtp td, .mtp th { white-space:nowrap; text-align:right; }
.mtp td:first-child, .mtp th:first-child { text-align:left; }
.mtp tr.mtp-strong td { font-weight:700; }
.mtp tr.mtp-close td { font-weight:800; border-top:2px solid var(--line); }
.mtp .mtp-note { font-size:11px; padding:6px 14px 0; white-space:normal; text-align:left; }
.mtp .mtp-credit { font-size:11px; padding:8px 14px 10px; white-space:normal; text-align:left; }
</style>
@if($trail['too_long'])
    <div class="cell span-2 mtp" style="margin-bottom:22px">
        @if($variant === 'owner')<div class="cell-head"><span class="dot c-green"></span><span class="cell-title">Where the money is</span></div>@else<div class="section-heading">Where the money is</div>@endif
        <p class="mtp-note">Pick {{ \App\Services\DayClose\MoneyTrailService::MAX_SESSIONS }} days or fewer to see how each channel moved.</p>
    </div>
@else
@foreach($mtBlocks as $b)
    @php $estimated = $b['channels']['cash']['estimated'] || $b['channels']['momo']['estimated'] || $b['channels']['bank']['estimated']; @endphp
    <div class="cell span-2 mtp" style="margin-bottom:22px">
        @php $mtTitle = 'Where the money is' . (count($mtBlocks) > 1 || $b['shop_id'] === null ? ' — ' . $b['shop_name'] : ''); @endphp
        @if($variant === 'owner')<div class="cell-head"><span class="dot c-green"></span><span class="cell-title">{{ $mtTitle }}</span></div>@else<div class="section-heading">{{ $mtTitle }}</div>@endif
        <table>
            <thead><tr><th>&nbsp;</th><th>Cash</th><th>MoMo</th><th>Bank / card</th><th>Total</th></tr></thead>
            <tbody>
                @foreach($mt->rows($b) as $r)
                    <tr class="{{ $r['kind'] === 'close' ? 'mtp-close' : (in_array($r['kind'], ['open', 'gap'], true) ? 'mtp-strong' : '') }}">
                        <td>{{ $r['label'] }}@if($r['kind'] === 'close' && $estimated) (expected)@endif</td>
                        @foreach($r['values'] as $v)
                            <td>{{ $v === null || ($v === 0 && ! in_array($r['kind'], ['open', 'close', 'net'], true)) ? '—' : $mtF($v, $r['plus']) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        @foreach($mt->notes($b) as [$tone, $text, $link])<div class="mtp-note">{{ $text }}</div>@endforeach
        <div class="mtp-credit">
            Credit given (not money yet) {{ number_format($b['credit']['given']) }} · repaid {{ number_format($b['credit']['repaid']) }} ·
            written off {{ number_format($b['credit']['written_off']) }} · still owed today {{ number_format($b['credit']['owed_now']) }}
            (of which from before the system {{ number_format($b['credit']['old_owed']) }})
        </div>
    </div>
@endforeach
@endif
