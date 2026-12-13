@extends('transfers.thermal.layout')
@php
    $transfer->loadMissing(['fromWarehouse', 'toShop', 'transporter', 'shippedBy', 'packingDoneBy', 'packedBy', 'receivedBy', 'boxes.box.product']);
    $fmt = fn ($at) => $at ? local_time($at)->format('d M H:i') : null;
    $boxesByProduct = $transfer->boxes->groupBy(fn ($tb) => $tb->box?->product_id);
    $totalBoxes = $transfer->boxes->count();
@endphp
@section('title', 'Delivery Note ' . $transfer->transfer_number)
@section('route', ($transfer->fromWarehouse?->name ?? '—') . ' → ' . ($transfer->toShop?->name ?? '—'))
@section('doc', 'Delivery note')
@section('content')
    <div class="kv"><span>Status</span><span>{{ $transfer->status->label() }}</span></div>
    @if ($fmt($transfer->shipped_at))<div class="kv"><span>Dispatched</span><span>{{ $fmt($transfer->shipped_at) }}</span></div>@endif
    @if ($transfer->shippedBy)<div class="kv"><span>By</span><span>{{ $transfer->shippedBy->name }}</span></div>@endif
    @if ($transfer->expected_arrival_at)<div class="kv"><span>Expected</span><span>{{ $fmt($transfer->expected_arrival_at) }}</span></div>@endif
    @if ($transfer->needed_by)<div class="kv"><span>Needed by</span><span>{{ $transfer->needed_by->format('d M') }}</span></div>@endif

    <div class="h">To</div>
    <div>{{ $transfer->toShop?->name ?? '—' }}</div>
    @if ($transfer->toShop?->address)<div class="kv"><span>{{ $transfer->toShop->address }}</span></div>@endif
    @if ($transfer->toShop?->manager_name || $transfer->toShop?->phone)
        <div class="kv"><span>Receiver</span><span>{{ collect([$transfer->toShop->manager_name, $transfer->toShop->phone])->filter()->implode(' ') }}</span></div>
    @endif

    @if ($transfer->transporter || $transfer->handed_to_name)
        <div class="h">Transporter</div>
        <div>{{ $transfer->transporter?->name ?? $transfer->handed_to_name }}</div>
        @if ($transfer->transporter?->phone)<div class="kv"><span>Tel</span><span>{{ $transfer->transporter->phone }}</span></div>@endif
        @if ($transfer->transporter?->vehicle_number)<div class="kv"><span>Vehicle</span><span>{{ $transfer->transporter->vehicle_number }}</span></div>@endif
        @if ($transfer->handed_to_name)<div class="kv"><span>Handed to</span><span>{{ $transfer->handed_to_name }}</span></div>@endif
        @if ($transfer->transporter_instructions)<div class="box">{{ $transfer->transporter_instructions }}</div>@endif
    @endif

    <hr class="d">
    <div class="h">Products</div>
    @forelse ($boxesByProduct as $pb)
        <div class="line">
            <div class="nm">{{ $pb->first()->box?->product?->name ?? '—' }}</div>
            <div class="dt"><span>Boxes</span><span>{{ number_format($pb->count()) }}</span></div>
        </div>
    @empty
        <div class="center">No boxes recorded</div>
    @endforelse
    <hr class="s">
    <div class="tot"><span>TOTAL</span><span>{{ number_format($totalBoxes) }} {{ Str::plural('box', $totalBoxes) }}</span></div>

    @if ($transfer->notes || $transfer->review_notes)
        <div class="h">Notes</div>
        @if ($transfer->notes)<div class="nt">Shop: {{ $transfer->notes }}</div>@endif
        @if ($transfer->review_notes)<div class="nt">Approval: {{ $transfer->review_notes }}</div>@endif
    @endif

    <hr class="d">
    <div class="center" style="margin:6px 0 2px">
        <div style="font-size:11px;text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px">Transfer code</div>
        <img src="{{ app(\App\Services\Inventory\BarcodeService::class)->generateBarcodeImage($transfer->transfer_number, 1, 40) }}" alt="" style="max-width:100%;height:auto">
        <div style="font-size:12px;letter-spacing:1.5px;margin-top:3px">{{ $transfer->transfer_number }}</div>
    </div>
    <div class="sig"><div class="ln"></div><div class="lb">Dispatched by · {{ ($transfer->shippedBy ?? $transfer->packingDoneBy ?? $transfer->packedBy)?->name }}</div></div>
    <div class="sig"><div class="ln">@if ($transfer->handover_signature)<img src="{{ $transfer->handover_signature }}" alt="">@endif</div><div class="lb">Transporter · {{ $transfer->handed_to_name ?? $transfer->transporter?->name }}</div></div>
    <div class="sig"><div class="ln">@if ($transfer->receipt_signature)<img src="{{ $transfer->receipt_signature }}" alt="">@endif</div><div class="lb">Received by · {{ $transfer->received_by_name ?? $transfer->receivedBy?->name }}</div></div>
@endsection
