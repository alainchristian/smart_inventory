@extends('transfers.thermal.layout')
{{--
    Pick note: printed by the warehouse manager once a request is approved and
    handed to the operator, who goes and finds the boxes. Big numbers, one
    block per product, the exact boxes to take (oldest first), tick boxes.
--}}
@php
    $totalToPick = $lines->sum('to_pick');
    $totalApproved = $lines->sum('approved');
    $late = $transfer->needed_by && $transfer->needed_by->lte(business_today());
@endphp
@section('title', 'Pick note ' . $transfer->transfer_number)
@section('route', $transfer->fromWarehouse?->name)
@section('doc', 'Pick note')
@section('content')
    <div class="center" style="font-size:12px">For the warehouse operator — find these boxes</div>
    <hr class="d">

    <div class="h">Take to</div>
    <div style="font-size:17px">{{ $transfer->toShop?->name ?? '—' }}</div>
    @if ($transfer->needed_by)
        <div class="{{ $late ? 'alert' : 'kv' }}" @if(! $late) @endif>
            @if ($late)NEEDED {{ $transfer->needed_by->isToday() ? 'TODAY' : 'BY ' . $transfer->needed_by->format('d M') }}
            @else<span>Needed by</span><span>{{ $transfer->needed_by->format('D d M') }}</span>@endif
        </div>
    @endif
    <div class="kv"><span>Approved</span><span>{{ $transfer->reviewed_at ? local_time($transfer->reviewed_at)->format('d M H:i') : '—' }}</span></div>
    @if ($transfer->reviewedBy)<div class="kv"><span>By</span><span>{{ $transfer->reviewedBy->name }}</span></div>@endif

    <div class="tot" style="margin-top:8px"><span>TO PICK</span><span>{{ $totalToPick }} {{ Str::plural('box', $totalToPick) }}</span></div>
    @if ($totalToPick !== $totalApproved)<div class="kv"><span>Approved</span><span>{{ $totalApproved }} · {{ $totalApproved - $totalToPick }} already packed</span></div>@endif
    <hr class="s">

    @foreach ($lines as $line)
        <div class="line" style="padding:6px 0">
            <div style="display:flex;justify-content:space-between;align-items:baseline;gap:8px">
                <span class="nm" style="font-size:14px"><span class="chk"></span>{{ $line['product']?->name }}</span>
                <span style="font-size:20px;flex-shrink:0">×{{ $line['to_pick'] }}</span>
            </div>
            <div class="dt"><span>{{ $line['product']?->items_per_box }} per box @if($line['product']?->sku)· {{ $line['product']->sku }}@endif</span></div>
            @if ($line['product']?->barcode)<div class="nt">Barcode {{ $line['product']->barcode }}</div>@endif
            @if ($line['to_pick'] === 0)
                <div class="nt">All packed</div>
            @elseif ($line['suggested']->isEmpty())
                <div class="alert" style="margin:4px 0 0">None in stock</div>
            @else
                <div class="nt" style="margin-top:3px">Boxes (oldest first):</div>
                @foreach ($line['suggested'] as $code)
                    <div class="nt" style="font-size:12px"><span class="chk" style="width:10px;height:10px"></span>{{ $code }}</div>
                @endforeach
                @if ($line['suggested']->count() < $line['to_pick'])<div class="nt">ONLY {{ $line['suggested']->count() }} IN STOCK</div>@endif
            @endif
        </div>
    @endforeach

    @if ($transfer->notes || $transfer->review_notes)
        <div class="h">Notes</div>
        @if ($transfer->notes)<div class="nt">Shop: {{ $transfer->notes }}</div>@endif
        @if ($transfer->review_notes)<div class="nt">Manager: {{ $transfer->review_notes }}</div>@endif
    @endif

    <hr class="d">
    <div class="center" style="font-size:12px">Bring the boxes to the packing area, then hand this note back.</div>
    <div class="sig"><div class="ln"></div><div class="lb">Picked by (operator)</div></div>
    <div class="sig"><div class="ln"></div><div class="lb">Time picked</div></div>
@endsection
