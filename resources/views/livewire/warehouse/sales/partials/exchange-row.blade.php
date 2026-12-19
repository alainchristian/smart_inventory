{{-- One exchange replacement waiting at this warehouse. Expects: $ret (ReturnModel). --}}
@php
    $exProds  = \App\Livewire\Warehouse\Sales\FulfillmentQueue::exchangePackList($ret);
    $exSince  = $ret->approved_at ?? $ret->processed_at;
    $exMin    = $exSince ? (int) $exSince->diffInMinutes(now()) : 0;
    $exTone   = $exMin >= 120 ? 'red' : ($exMin >= 30 ? 'amber' : 'dim');
    $exLabel  = $exMin < 60 ? "{$exMin}m" : floor($exMin / 60) . 'h ' . str_pad($exMin % 60, 2, '0', STR_PAD_LEFT) . 'm';
@endphp
<div class="fq-row" wire:key="ex-row-{{ $ret->id }}">
    <div class="fq-c-ref">
        <div class="fq-ref">
            <span class="fq-dot" style="background:var(--{{ $exTone === 'dim' ? 'border-hi' : $exTone }})"></span>
            {{ $ret->return_number }}
        </div>
        <div class="fq-sub">
            {{ $ret->typeLabel() }} · <span style="color:var(--{{ $exTone === 'dim' ? 'text-dim' : $exTone }});font-weight:{{ $exTone === 'dim' ? 500 : 700 }}">{{ $exLabel }} waiting</span>
        </div>
    </div>

    <div class="fq-c-cust">
        <div class="fq-main fq-ellip">{{ $ret->customer_name ?: 'Walk-in customer' }}</div>
        <div class="fq-sub fq-ellip">
            {{ $ret->shop?->name ?? '—' }}@if($ret->customer_phone) · <span style="font-family:var(--mono)">{{ $ret->customer_phone }}</span>@endif
        </div>
    </div>

    <div class="fq-c-items">
        <div class="fq-main fq-ellip" title="{{ $exProds->map(fn ($p) => $p['name'] . ' ' . $p['qty'])->implode(', ') }}">
            @foreach($exProds as $p){{ $p['name'] }} <span class="fq-x">{{ $p['qty'] }}</span>{{ $loop->last ? '' : ', ' }}@endforeach
        </div>
        <div class="fq-sub">
            Code <span style="font-family:var(--mono);font-weight:700;color:var(--text)">{{ $ret->fulfillment_pickup_code }}</span>
            @if($ret->fulfillment_notes) · <span class="fq-note" title="{{ $ret->fulfillment_notes }}">{{ $ret->fulfillment_notes }}</span>@endif
        </div>
    </div>

    <div class="fq-c-via">
        @if($ret->fulfillment_method === 'transporter')
            <span class="fq-badge" style="background:var(--violet-dim);color:var(--violet)">{{ $ret->fulfillmentTransporter?->name ?? 'Transporter' }}</span>
        @else
            <span class="fq-badge" style="background:var(--accent-dim);color:var(--accent)">Customer pickup</span>
        @endif
    </div>

    <div class="fq-c-act">
        <a class="fq-icon-btn" href="{{ route('warehouse.sales.fulfillment.exchange-picking-slip', $ret->id) }}" target="_blank" rel="noopener"
           title="Print pick note" aria-label="Print pick note for {{ $ret->return_number }}">
            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
        </a>
        <button type="button" class="fq-btn fq-btn-primary fq-btn-sm" wire:click="requestExchangeHandover({{ $ret->id }})">Hand over</button>
    </div>
</div>
