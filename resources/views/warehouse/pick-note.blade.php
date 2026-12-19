@extends('transfers.thermal.layout')
{{--
    Pick note for a warehouse-direct order or exchange: handed to the operator.
    Only the products this warehouse hands over and how many — no prices,
    payments, box codes or items the shop gives out itself.
--}}
@section('title', 'Pick note ' . $docNumber)
@section('route', $warehouse)
@section('doc', 'Pick note')
@section('content')
    <div class="center" style="font-size:12px">For the warehouse operator — pick these products</div>
    <hr class="d">

    <div class="h">For</div>
    <div style="font-size:17px">{{ $customer ?: 'Walk-in customer' }}</div>
    <div class="kv"><span>Sold at</span><span>{{ $shop ?? '—' }}</span></div>
    <div class="kv"><span>Collected by</span><span>{{ $transporter?->name ?? 'Customer' }}</span></div>

    @if ($total)<div class="tot" style="margin-top:8px"><span>TO PICK</span><span>{{ $total }}</span></div>@endif
    <hr class="s">

    @foreach ($lines as $line)
        <div class="line" style="padding:6px 0;display:flex;justify-content:space-between;align-items:baseline;gap:8px">
            <span class="nm" style="font-size:14px"><span class="chk"></span>{{ $line['name'] }}@if($line['sku'])<br><span style="font-size:11px">{{ $line['sku'] }}</span>@endif</span>
            <span style="font-size:18px;flex-shrink:0">{{ $line['qty'] }}</span>
        </div>
    @endforeach

    @if ($note)
        <div class="h">Note</div>
        <div class="nt" style="font-size:12px">{{ $note }}</div>
    @endif

    <div class="sig"><div class="ln"></div><div class="lb">Picked by (operator)</div></div>
    <div class="sig"><div class="ln"></div><div class="lb">Time picked</div></div>
@endsection
