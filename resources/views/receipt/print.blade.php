<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $hideAmounts ? 'Dispatch Slip' : 'Receipt' }} {{ $sale->sale_number }}</title>
<style>
* { margin:0; padding:0; box-sizing:border-box; }
{{-- Thermal printers are 1-bit. Thin regular-weight glyphs (Courier New at
     9-12px) have 1px anti-aliased strokes that the driver breaks into
     scattered dots, so EVERYTHING is bold, in a sturdy face, at >= 11px. --}}
html, body { font-family:Consolas, 'Lucida Console', 'DejaVu Sans Mono', Arial, sans-serif; font-weight:700; font-size:13px; color:#000; background:#fff; width:76mm; -webkit-font-smoothing:none; text-rendering:optimizeSpeed; }
body { padding-top:4mm; padding-bottom:8mm; }
@page { size:80mm auto; margin:2mm; }

.center  { text-align:center; }
.right   { text-align:right; }
.bold    { font-weight:bold; }
.small   { font-size:11px; }
.xsmall  { font-size:11px; }
.large   { font-size:15px; }
.xlarge  { font-size:18px; }

.shop-name { font-size:17px; font-weight:bold; text-align:center; margin-bottom:2px; }
.shop-sub  { font-size:12px; text-align:center; color:#000; }

{{-- Solid black only (greys dither away), 2px separators (1px dashes print
     as faint dots), no background fills or rounded corners. Hierarchy comes
     from size, since every line is already bold. --}}
hr.dashed  { border:none; border-top:2px dashed #000; margin:6px 0; }
hr.solid   { border:none; border-top:2px solid #000; margin:6px 0; }

/* Items table */
.items { width:100%; border-collapse:collapse; margin:4px 0; }
.items td { padding:2px 0; vertical-align:top; }
.items .name { width:55%; font-size:13px; }
.items .qty  { width:17%; text-align:right; font-size:12px; color:#000; }
.items .amt  { width:28%; text-align:right; font-size:13px; font-weight:bold; }
.items .sub  { font-size:11px; color:#000; padding-left:0; }
.items .mod  { font-size:11px; color:#000; }
.wh-tag { font-size:11px; color:#000; }

/* Total */
.total-row  { display:flex; justify-content:space-between; align-items:baseline; margin:4px 0; }
.total-label{ font-size:14px; font-weight:bold; }
.total-amt  { font-size:18px; font-weight:bold; }

/* Payments */
.pay-row    { display:flex; justify-content:space-between; font-size:12px; padding:1px 0; }
.pay-label  { color:#000; }
.pay-ref    { font-size:11px; color:#000; margin-left:4px; }

/* Credit badge */
.credit-box { border:2px solid #000; padding:5px 7px; margin:6px 0; }
.credit-lbl { font-size:12px; font-weight:bold; color:#000; }
.credit-amt { font-size:13px; font-weight:bold; color:#000; }

/* Customer / meta */
.info-row   { font-size:12px; color:#000; margin:2px 0; }
.footer     { text-align:center; font-size:11px; color:#000; margin-top:6px; }

/* Barcode */
.barcode-wrap  { text-align:center; margin:8px 0 4px; }
.barcode-label { font-size:11px; font-weight:bold; text-transform:uppercase; letter-spacing:.5px; color:#000; margin-bottom:3px; }
.barcode-wrap img { max-width:100%; height:auto; }
.barcode-code  { font-size:12px; font-weight:bold; letter-spacing:1.5px; text-align:center; margin-top:3px; }
</style>
</head>
<body>

{{-- Company / shop header --}}
<div class="shop-name">{{ config('tenant.name') }}</div>
<div class="shop-sub">{{ $sale->shop->name ?? '' }}</div>

<hr class="dashed">

{{-- Sale meta --}}
<div class="info-row"><span class="bold">Receipt #:</span> {{ $sale->sale_number }}</div>
<div class="info-row"><span class="bold">Date:</span> {{ local_time($sale->sale_date ?? $sale->created_at)->format('d M Y  H:i') }}</div>
<div class="info-row"><span class="bold">Cashier:</span> {{ $sale->soldBy->name ?? '—' }}</div>
@if($sale->customer_name)
<div class="info-row"><span class="bold">Customer:</span> {{ $sale->customer_name }}{{ $sale->customer_phone ? ' · '.$sale->customer_phone : '' }}</div>
@endif

<hr class="dashed">

{{-- Items --}}
<table class="items">
@php $hasWarehouseItems = collect($groupedItems)->contains(fn($i) => ($i['source'] ?? 'shop') === 'warehouse'); @endphp
@foreach($groupedItems as $item)
<tr>
    <td class="name bold">
        {{ $item['product_name'] }}
        @if(($item['source'] ?? 'shop') === 'warehouse')
            <span class="wh-tag"> †</span>
        @endif
        @if(!empty($item['special_label']))
            <br><span style="font-size:10px;font-weight:400">{{ $item['special_label'] }} - final sale, no returns</span>
        @endif
    </td>
    <td class="qty">{{ $item['quantity'] }}{{ $item['is_full_box'] ? 'bx' : (!empty($item['unit_name']) ? ' ' . $item['unit_name'] : 'pc') }}</td>
    @if(!$hideAmounts)
    <td class="amt">{{ number_format($item['line_total']) }}</td>
    @endif
</tr>
@if(!$hideAmounts || !empty($item['unit_size']))
<tr>
    <td class="sub" colspan="3">
        {{-- Pack lines also show the piece count, so the picker hands over the right amount --}}
        {{ $item['qty_label'] ?? $item['quantity'] }}@if(!empty($item['unit_size'])) ({{ $item['quantity'] * $item['unit_size'] }} pcs)@endif
        @if(!$hideAmounts)
            × {{ number_format($item['unit_price']) }}
            @if($item['price_modified'])
                <span class="mod"> (orig {{ number_format($item['original_price']) }})</span>
            @endif
        @endif
    </td>
</tr>
@endif
@endforeach
@if($hasWarehouseItems)
<tr><td colspan="3" class="sub" style="padding-top:4px">† dispatched from warehouse</td></tr>
@endif
</table>

<hr class="solid">

{{-- Dispatch/picking slip ($hideAmounts): prices and payments are
     withheld, silently — only the customer's own receipt shows them. --}}
@unless($hideAmounts)
{{-- Total --}}
<div class="total-row">
    <span class="total-label">TOTAL</span>
    <span class="total-amt">{{ number_format($sale->total) }} RWF</span>
</div>

<hr class="dashed">

{{-- Payment breakdown --}}
@if($sale->payments && $sale->payments->count() > 0)
@foreach($sale->payments as $pmt)
<div class="pay-row">
    <span class="pay-label">
        {{ match($pmt->payment_method->value) {
            'cash'          => 'Cash',
            'card'          => 'Card',
            'mobile_money'  => 'Mobile Money',
            'bank_transfer' => 'Bank Transfer',
            'credit'        => 'Credit',
            default         => ucfirst($pmt->payment_method->value)
        } }}
        @if($pmt->reference)<span class="pay-ref">({{ $pmt->reference }})</span>@endif
    </span>
    <span class="bold">{{ number_format($pmt->amount) }} RWF</span>
</div>
@endforeach
@endif

{{-- Credit highlight --}}
@if($sale->has_credit && $sale->credit_amount > 0)
<div class="credit-box">
    <div class="total-row">
        <span class="credit-lbl">Credit recorded</span>
        <span class="credit-amt">{{ number_format($sale->credit_amount) }} RWF</span>
    </div>
</div>
@endif
@endunless

{{-- Notes --}}
@if($sale->notes)
<hr class="dashed">
<div class="info-row"><em>Note: {{ $sale->notes }}</em></div>
@endif

@if($sale->fulfillment_pickup_code)
<hr class="dashed">
<div class="barcode-wrap">
    <div class="barcode-label">Warehouse Pickup Code</div>
    <img src="{{ app(\App\Services\Inventory\BarcodeService::class)->generateBarcodeImage($sale->fulfillment_pickup_code, 1, 40) }}" alt="Pickup code barcode">
    <div class="barcode-code">{{ $sale->formatted_pickup_code }}</div>
</div>
@endif

<hr class="dashed">
<div class="footer">Thank you for your business!</div>
<div class="footer xsmall" style="margin-top:3px;">Printed: {{ local_time(now())->format('d M Y H:i') }}</div>

{{-- Auto-print on desktop; show button on mobile --}}
<div class="mobile-print-btn" style="display:none;text-align:center;margin:16px 0;">
    <button onclick="window.print()" style="padding:10px 24px;background:#1d9e75;color:#fff;
            border:none;border-radius:8px;font-size:14px;font-weight:700;cursor:pointer;">
        Tap to Print / Save PDF
    </button>
</div>
<style>
@media (hover: none) and (pointer: coarse) {
    .mobile-print-btn { display:block !important; }
}
</style>
<script>
const isMobile = navigator.maxTouchPoints > 1 || /Mobi|Android/i.test(navigator.userAgent);
if (!isMobile) {
    window.onload = function () { window.print(); };
}
</script>
</body>
</html>
