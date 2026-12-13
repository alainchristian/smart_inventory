@extends('transfers.thermal.layout')
@php
    $totalToPick = $lines->sum('to_pick');
    $totalApproved = $lines->sum('approved');
@endphp
@section('title', 'Picking List ' . $transfer->transfer_number)
@section('route', ($transfer->fromWarehouse?->name ?? '—') . ' → ' . ($transfer->toShop?->name ?? '—'))
@section('doc', 'Picking list')
@section('content')
    <div class="kv"><span>Approved</span><span>{{ $transfer->reviewed_at ? local_time($transfer->reviewed_at)->format('d M H:i') : '—' }}</span></div>
    @if ($transfer->needed_by)<div class="kv"><span>Needed by</span><span>{{ $transfer->needed_by->format('d M') }}</span></div>@endif
    <div class="kv"><span>Boxes to pick</span><span>{{ $totalToPick }} of {{ $totalApproved }}</span></div>

    <hr class="d">
    @foreach ($lines as $line)
        <div class="line">
            <div class="nm"><span class="chk"></span>{{ $line['product']?->name }}</div>
            <div class="dt"><span>{{ $line['product']?->items_per_box }}/box @if($line['product']?->barcode)· {{ $line['product']->barcode }}@endif</span></div>
            <div class="dt"><span>Approved {{ $line['approved'] }} · Packed {{ $line['packed'] }}</span><span>PICK {{ $line['to_pick'] }}</span></div>
            @if ($line['to_pick'] === 0)
                <div class="nt">Done</div>
            @elseif ($line['suggested']->isEmpty())
                <div class="nt">NONE IN STOCK</div>
            @else
                <div class="nt">{{ $line['suggested']->implode(' · ') }}</div>
                @if ($line['suggested']->count() < $line['to_pick'])<div class="nt">Only {{ $line['suggested']->count() }} in stock</div>@endif
            @endif
        </div>
    @endforeach

    @if ($transfer->notes || $transfer->review_notes)
        <div class="h">Notes</div>
        @if ($transfer->notes)<div class="nt">Shop: {{ $transfer->notes }}</div>@endif
        @if ($transfer->review_notes)<div class="nt">Approval: {{ $transfer->review_notes }}</div>@endif
    @endif

    <hr class="d">
    <div class="sig"><div class="ln"></div><div class="lb">Picked by</div></div>
    <div class="sig"><div class="ln"></div><div class="lb">Checked by</div></div>
@endsection
