@extends('transfers.thermal.layout')
{{--
    Printed at the shop and carried by the transporter to the warehouse: who it
    is for, which shop, and what to collect by item name and quantity (no
    prices). The pickup code is how the
    warehouse finds the order in the system.
--}}
@section('title', 'Transporter slip ' . $docNumber)
@section('route', $warehouse)
@section('doc', 'Transporter slip')
@section('content')
    <div class="h">Customer</div>
    <div style="font-size:15px">{{ $sale->customer_name ?: 'Walk-in customer' }}</div>
    @if ($sale->customer_phone)<div class="kv"><span>Phone</span><span>{{ $sale->customer_phone }}</span></div>@endif

    <div class="h">Shop</div>
    <div style="font-size:15px">{{ $sale->shop?->name ?? '—' }}</div>
    @php $address = collect([$sale->shop?->address, $sale->shop?->city])->filter()->implode(', '); @endphp
    @if ($address)<div class="kv"><span>Address</span><span>{{ $address }}</span></div>@endif
    @if ($sale->shop?->phone)<div class="kv"><span>Phone</span><span>{{ $sale->shop->phone }}</span></div>@endif
    @if ($sale->shop?->manager_name)<div class="kv"><span>Contact</span><span>{{ $sale->shop->manager_name }}</span></div>@endif

    @if ($sale->fulfillmentTransporter)<div class="kv" style="margin-top:8px"><span>Transporter</span><span>{{ $sale->fulfillmentTransporter->name }}</span></div>@endif
    <hr class="s">

    @foreach ($lines as $line)
        <div class="line" style="padding:6px 0;display:flex;justify-content:space-between;align-items:baseline;gap:8px">
            <span class="nm" style="font-size:14px">{{ $line['name'] }}</span>
            <span style="font-size:18px;flex-shrink:0">{{ \App\Livewire\Warehouse\Sales\FulfillmentQueue::packLabel($line['boxes'], $line['items']) }}</span>
        </div>
    @endforeach

    @if ($sale->fulfillment_pickup_code)
        <hr class="d">
        <div class="center">
            <img src="{{ app(\App\Services\Inventory\BarcodeService::class)->generateBarcodeImage($sale->fulfillment_pickup_code, 1, 40) }}" alt="Pickup code barcode" style="max-width:100%">
            <div style="font-size:12px;letter-spacing:1.5px">{{ $sale->formatted_pickup_code }}</div>
        </div>
    @endif
@endsection
