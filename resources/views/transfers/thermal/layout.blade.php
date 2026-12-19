{{--
    Transfer documents on the 80mm receipt printer (the one the POS uses).
    Same rules as receipt/print.blade.php: 1-bit printer, so everything is
    bold, solid black, >= 11px, 2px separators, no fills.
    Child views: @section('title'), @section('content').
--}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title')</title>
<style>
* { margin:0; padding:0; box-sizing:border-box; }
html, body { font-family:Consolas, 'Lucida Console', 'DejaVu Sans Mono', Arial, sans-serif; font-weight:700; font-size:13px; color:#000; background:#fff; -webkit-font-smoothing:none; text-rendering:optimizeSpeed; }
{{-- No fixed width: the content fills whatever the roll is (72-80mm), so nothing
     is left blank at the sides when the driver's printable width is narrower. --}}
html, body { width:100%; }
body { padding:2mm 2mm 6mm; }
@page { size:80mm auto; margin:0; }
.center { text-align:center; }
.brand { font-size:17px; text-align:center; margin-bottom:2px; }
.sub   { font-size:12px; text-align:center; }
.doc   { font-size:15px; text-align:center; text-transform:uppercase; letter-spacing:.5px; margin-top:4px; }
.num   { font-size:18px; text-align:center; letter-spacing:1px; }
hr.d { border:none; border-top:2px dashed #000; margin:6px 0; }
hr.s { border:none; border-top:2px solid #000; margin:6px 0; }
.h   { font-size:12px; text-transform:uppercase; letter-spacing:.5px; margin:8px 0 3px; }
.kv  { display:flex; justify-content:space-between; gap:8px; font-size:12px; padding:1px 0; }
.kv span:first-child { flex-shrink:0; }
.kv span:last-child  { text-align:right; word-break:break-word; }
.line { padding:3px 0; border-bottom:1px dashed #000; }
.line:last-child { border-bottom:none; }
.line .nm { font-size:13px; word-break:break-word; }
.line .dt { display:flex; justify-content:space-between; font-size:12px; }
.line .nt { font-size:11px; }
.tot { display:flex; justify-content:space-between; align-items:baseline; font-size:16px; margin:4px 0; }
.box { border:2px solid #000; padding:4px 6px; margin:6px 0; font-size:12px; }
.alert { border:2px solid #000; padding:4px 6px; margin:6px 0; font-size:13px; text-align:center; text-transform:uppercase; }
.sig { margin-top:8px; }
.sig .ln { border-bottom:2px solid #000; height:30px; display:flex; align-items:flex-end; }
.sig .ln img { height:32px; max-width:100%; display:block; }
.sig .lb { font-size:11px; margin-top:2px; }
.chk { display:inline-block; width:12px; height:12px; border:2px solid #000; vertical-align:-2px; margin-right:6px; }
.footer { text-align:center; font-size:11px; margin-top:8px; }
.mobile-print-btn { display:none; text-align:center; margin:16px 0; }
.mobile-print-btn button { padding:10px 24px; background:#000; color:#fff; border:0; border-radius:6px; font:700 14px Arial; }
.mobile-print-btn a { display:block; margin-top:10px; font:600 12px Arial; color:#333; }
@media screen { body { max-width:80mm; margin:0 auto; } .mobile-print-btn { display:block; } }
@media print { .mobile-print-btn { display:none !important; } }
</style>
</head>
<body>
<div class="brand">{{ config('tenant.name') }}</div>
<div class="sub">@yield('route')</div>
<hr class="d">
<div class="doc">@yield('doc')</div>
<div class="num">{{ $docNumber ?? $transfer->transfer_number }}</div>
<hr class="d">

@yield('content')

<div class="footer">{{ config('tenant.name') }} · Printed {{ local_time(now())->format('d M Y H:i') }}</div>

<div class="mobile-print-btn">
    <button type="button" onclick="window.print()">Print</button>
    @isset($transfer)<a href="{{ request()->fullUrlWithQuery(['paper' => 'a4']) }}">Open the A4 version instead</a>@endisset
</div>
<script>
    {{-- Auto-print on a desktop (the POS machine); phones use the button --}}
    if (!/Android|iPhone|iPad/i.test(navigator.userAgent)) { window.onload = function () { window.print(); }; }
</script>
</body>
</html>
