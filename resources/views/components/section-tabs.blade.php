@props(['group'])
@php
    // One place per topic instead of three sidebar links:
    //   returns → customer returns + the goods that came back
    //   stock   → stock + opened (loose) boxes
    $u       = auth()->user();
    $isShop  = $u && $u->isShopManager();
    $waiting = 0;
    if ($group === 'returns' && $u && ($u->isOwner() || $u->isAdmin() || $isShop)) {
        $waiting = \App\Models\DamagedGood::pendingDisposition()->where('source_type', 'return')->where('quantity_damaged', '>', 0)
            ->when($isShop, fn ($q) => $q->where('location_type', 'shop')->where('location_id', $u->location_id))->count();
    }
    $p = $isShop ? 'shop' : 'owner';
    $tabs = match ($group) {
        'returns' => [
            ['Customer returns', route("$p.returns.index"), request()->routeIs("$p.returns.*"), null],
            ['Returned goods',   route("$p.returned-items"), request()->routeIs("$p.returned-items"), $waiting],
        ],
        'stock' => $isShop ? [
            ['Shop stock',    route('shop.inventory.stock'), request()->routeIs('shop.inventory.*'), null],
            ['Opened boxes',  route('shop.loose-boxes'), request()->routeIs('shop.loose-boxes'), null],
        ] : [
            ['Boxes',         route('owner.boxes.index'), request()->routeIs('owner.boxes.*'), null],
            ['Opened boxes',  route('owner.loose-boxes'), request()->routeIs('owner.loose-boxes'), null],
        ],
        default => [],
    };
@endphp
@once
<style>
.stb { display:flex; gap:4px; border-bottom:1px solid var(--border); margin-bottom:16px; overflow-x:auto; }
.stb a { display:inline-flex; align-items:center; gap:6px; padding:9px 14px; font-size:14px; font-weight:600; color:var(--text-dim);
    text-decoration:none; border-bottom:2px solid transparent; margin-bottom:-1px; white-space:nowrap; }
.stb a:hover { color:var(--text); }
.stb a.on { color:var(--accent); border-bottom-color:var(--accent); }
.stb-n { font-size:11px; font-weight:700; padding:1px 7px; border-radius:99px; background:var(--amber-dim); color:var(--amber); }
</style>
@endonce
<nav class="stb" aria-label="Section">
    @foreach($tabs as $t)
        <a href="{{ $t[1] }}" wire:navigate class="{{ $t[2] ? 'on' : '' }}">{{ $t[0] }}@if($t[3])<span class="stb-n">{{ $t[3] }}</span>@endif</a>
    @endforeach
</nav>
