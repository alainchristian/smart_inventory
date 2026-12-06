{{--
    Cash Reconciliation verification: does it balance, and does it agree with "Where the money is"?
    Vars: $reconciliation (getCashReconciliation), $moneyTrail (MoneyTrailService::build or null). Prefix cck-.
--}}
@php
    $cckRows = app(\App\Services\DayClose\MoneyTrailService::class)->verifyCash($reconciliation, ! empty($moneyTrail) && ! $moneyTrail['too_long'] ? $moneyTrail : null);
    $cckBad  = collect($cckRows)->where('ok', false)->count();
@endphp
@if(count($cckRows))
<style>
.cck { border-top:1px solid var(--border);padding:12px 20px;display:flex;flex-direction:column;gap:8px }
.cck-head { display:flex;align-items:center;gap:10px;flex-wrap:wrap;font-size:12px;font-weight:700;color:var(--text) }
.cck-row { display:flex;align-items:flex-start;gap:10px;font-size:12px;color:var(--text-sub);line-height:1.5 }
.cck-pill { display:inline-flex;align-items:center;font-size:11px;font-weight:700;padding:2px 8px;border-radius:6px;white-space:nowrap;flex-shrink:0 }
.cck-pill.ok { background:var(--green-dim);color:var(--green) } .cck-pill.bad { background:var(--red-dim);color:var(--red) }
.cck-issues { margin:2px 0 0;padding-left:16px;color:var(--red) }
@media (max-width:640px) { .cck { padding-left:12px;padding-right:12px } }
</style>
<div class="cck">
    <div class="cck-head">
        Verification
        <span class="cck-pill {{ $cckBad ? 'bad' : 'ok' }}">{{ $cckBad ? $cckBad . ' to check' : 'Balanced' }}</span>
        <span style="font-weight:500;color:var(--text-dim)">Opening + cash in − cash out = expected, and the figures agree with Where the money is.</span>
    </div>
    @foreach($cckRows as $c)
        <div class="cck-row">
            <span class="cck-pill {{ $c['ok'] ? 'ok' : 'bad' }}">{{ $c['ok'] ? '✓' : '!' }}</span>
            <div>
                <strong style="color:var(--text)">{{ $c['shop_name'] }}</strong>
                @if($c['ok']) balances
                @else
                    <ul class="cck-issues">@foreach($c['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>
                @endif
            </div>
        </div>
    @endforeach
</div>
@endif
