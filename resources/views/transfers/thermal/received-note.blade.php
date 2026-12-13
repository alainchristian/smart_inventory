@extends('transfers.thermal.layout')
@php
    $fmt = fn ($at) => $at ? local_time($at)->format('d M H:i') : '—';
    $boxes = $transfer->boxes;
    $good = $boxes->where('is_received', true)->where('is_damaged', false);
    $damaged = $boxes->where('is_damaged', true);
    $missing = $boxes->where('is_received', false);
    $byProduct = $boxes->groupBy(fn ($tb) => $tb->box?->product_id);
    $resolved = ['found' => 'Found at the warehouse', 'lost' => 'Written off as lost', 'received_late' => 'Arrived late'];
    $issues = $boxes->filter(fn ($tb) => $tb->is_damaged || ! $tb->is_received)
        ->groupBy(fn ($tb) => implode('|', [$tb->box?->product_id, (int) $tb->is_damaged, $tb->damage_notes, $tb->resolution]));
@endphp
@section('title', 'Goods Received Note ' . $transfer->transfer_number)
@section('route', ($transfer->fromWarehouse?->name ?? '—') . ' → ' . ($transfer->toShop?->name ?? '—'))
@section('doc', 'Goods received')
@section('content')
    <div class="alert">{{ $damaged->isNotEmpty() || $missing->isNotEmpty() ? 'Received with issues' : 'Received in full' }}</div>

    <div class="kv"><span>Dispatched</span><span>{{ $fmt($transfer->shipped_at) }}</span></div>
    <div class="kv"><span>Arrived</span><span>{{ $fmt($transfer->delivered_at) }}</span></div>
    <div class="kv"><span>Received</span><span>{{ $fmt($transfer->received_at) }}</span></div>
    <div class="kv"><span>By</span><span>{{ $transfer->received_by_name ?? $transfer->receivedBy?->name }}</span></div>
    <div class="kv"><span>Transporter</span><span>{{ $transfer->transporter?->name ?? '—' }}</span></div>

    <hr class="d">
    <div class="kv"><span>Boxes shipped</span><span>{{ $boxes->count() }}</span></div>
    <div class="kv"><span>Into stock</span><span>{{ $good->count() }}</span></div>
    <div class="kv"><span>Damaged</span><span>{{ $damaged->count() }}</span></div>
    <div class="kv"><span>Missing</span><span>{{ $missing->count() }}</span></div>

    <hr class="d">
    <div class="h">By product</div>
    @foreach ($transfer->items as $item)
        @php $pb = $byProduct[$item->product_id] ?? collect(); @endphp
        <div class="line">
            <div class="nm">{{ $item->product?->name }}</div>
            <div class="dt"><span>Shipped {{ $pb->count() }}</span><span>In {{ $pb->where('is_received', true)->where('is_damaged', false)->count() }}@if ($pb->where('is_damaged', true)->count()) · Dmg {{ $pb->where('is_damaged', true)->count() }}@endif @if ($pb->where('is_received', false)->count()) · Miss {{ $pb->where('is_received', false)->count() }}@endif</span></div>
            @if ($item->short_reason)<div class="nt">Packed short: {{ $item->short_reason }}</div>@endif
        </div>
    @endforeach

    @if ($issues->isNotEmpty())
        <hr class="d">
        <div class="h">Damaged and missing</div>
        @foreach ($issues as $group)
            @php
                $tb = $group->first();
                $detail = collect([$tb->is_damaged ? $tb->damage_notes : null, $resolved[$tb->resolution] ?? null])->filter()->implode(' · ');
            @endphp
            <div class="line">
                <div class="nm">{{ $tb->box?->product?->name }}</div>
                <div class="dt"><span>{{ $tb->is_damaged ? 'Damaged' : 'Missing' }}</span><span>{{ $group->count() }} {{ Str::plural('box', $group->count()) }}</span></div>
                @if ($detail !== '')<div class="nt">{{ $detail }}</div>@endif
            </div>
        @endforeach
    @endif

    <hr class="d">
    <div class="sig"><div class="ln">@if ($transfer->handover_signature)<img src="{{ $transfer->handover_signature }}" alt="">@endif</div><div class="lb">Delivered by · {{ $transfer->handed_to_name ?? $transfer->transporter?->name }}</div></div>
    <div class="sig"><div class="ln">@if ($transfer->receipt_signature)<img src="{{ $transfer->receipt_signature }}" alt="">@endif</div><div class="lb">Received by · {{ $transfer->received_by_name ?? $transfer->receivedBy?->name }}</div></div>
@endsection
