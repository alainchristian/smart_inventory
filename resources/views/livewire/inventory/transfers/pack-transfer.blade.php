{{--
    Pack an approved transfer (Inventory\Transfers\PackTransfer). Shares the
    scan layout with Receive: <x-transfers.scanner>, tfs- styles, sticky bar.
--}}
<div class="tfs-page" style="font-family:var(--font)">
<x-transfers.styles />
<x-transfers.scan-styles />

@php
    $summary = collect($packingSummary)->sortBy('complete')->values();
    $needed = $summary->sum('boxes_needed');
    $packed = $summary->sum('boxes_packed');
    $itemsPacked = collect($packedBoxes)->sum('items');
    $short = $summary->filter(fn ($r) => $r['boxes_packed'] < $r['boxes_needed']);
@endphp

<x-transfers.header :title="'Pack ' . $transfer->transfer_number" mono :back="route('warehouse.transfers.show', $transfer)">
    <x-slot:meta>
        <span style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
            <x-transfers.status :status="$transfer->status" />
            <x-transfers.route :from="$transfer->fromWarehouse?->name ?? '—'" :to="$transfer->toShop?->name ?? '—'" />
        </span>
    </x-slot:meta>
</x-transfers.header>

<x-transfers.scanner action="scanProduct" label="Scan a product barcode or a box label" placeholder="Scan or type, then Enter — or use Pack on a product below" button="Pack" />

{{-- ═══ Progress per product ═══════════════════════════════════════ --}}
<div class="tfs-card">
    <div class="tfs-card-head">
        <div>
            <h2 class="tfs-card-title">To pack</h2>
            <div class="tfs-card-sub">Unfinished products first · the warehouse picks the oldest boxes</div>
        </div>
        <span class="tfs-pill">{{ $packed }} / {{ $needed }} boxes</span>
    </div>
    <div class="m-scroll">
        <table class="tfs-table m-sticky-first" style="min-width:600px">
            <thead><tr><th>Product</th><th class="tfs-r">Packed</th><th>Progress</th><th></th><th>Barcode</th></tr></thead>
            <tbody>
                @foreach($summary as $row)
                    @php $pct = $row['boxes_needed'] > 0 ? min(100, round($row['boxes_packed'] / $row['boxes_needed'] * 100)) : 0; @endphp
                    <tr class="{{ $row['complete'] ? 'done' : 'tfs-click' }}" wire:key="need-{{ $row['product_id'] }}"
                        @if(! $row['complete']) wire:click="packProduct({{ $row['product_id'] }})" @endif>
                        <td><span class="tfs-prod">{{ $row['product_name'] }}</span></td>
                        <td class="tfs-r"><span class="tfs-n">{{ $row['boxes_packed'] }}</span> <span class="tfs-mono">/ {{ $row['boxes_needed'] }}</span></td>
                        <td style="width:30%"><div class="tfs-bar {{ $row['complete'] ? 'full' : '' }}"><span style="width:{{ $pct }}%"></span></div></td>
                        <td class="tfs-r">
                            @if($row['complete'])
                                <span class="tfs-state" style="background:var(--green-dim);color:var(--green)">Done</span>
                            @else
                                <span style="display:inline-flex;align-items:center;gap:8px">
                                    <span class="tfs-state" style="background:var(--amber-dim);color:var(--amber)">{{ $row['boxes_needed'] - $row['boxes_packed'] }} to go</span>
                                    {{-- No barcode needed: pack straight from the list --}}
                                    <button type="button" class="tfs-act" wire:click.stop="packProduct({{ $row['product_id'] }})">Pack</button>
                                </span>
                            @endif
                        </td>
                        <td><span class="tfs-mono">{{ $row['barcode'] ?: 'No barcode' }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- ═══ Packed boxes ═══════════════════════════════════════════════ --}}
<div class="tfs-card">
    <div class="tfs-card-head">
        <div>
            <h2 class="tfs-card-title">Packed boxes</h2>
            <div class="tfs-card-sub">Remove a box that was packed by mistake — it goes back into warehouse stock</div>
        </div>
        <span class="tfs-pill">{{ count($packedBoxes) }}</span>
    </div>
    @if(empty($packedBoxes))
        <div class="tfs-empty">Nothing packed yet. Scan a product barcode above.</div>
    @else
        <div class="m-scroll">
            <table class="tfs-table m-sticky-first" style="min-width:520px">
                <thead><tr><th>Box</th><th>Product</th><th class="tfs-r">Items</th><th></th></tr></thead>
                <tbody>
                    @foreach(array_reverse($packedBoxes) as $box)
                        <tr wire:key="packed-{{ $box['box_id'] }}">
                            <td><span class="tfs-code">{{ $box['box_code'] }}</span></td>
                            <td>{{ $box['product_name'] }}</td>
                            <td class="tfs-r"><span class="tfs-n">{{ number_format($box['items']) }}</span></td>
                            <td class="tfs-r">
                                <button type="button" class="tfs-act danger" wire:click="removeBox({{ $box['box_id'] }})"
                                        wire:loading.attr="disabled" wire:target="removeBox({{ $box['box_id'] }})">Remove</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

{{-- ═══ Sticky action bar ══════════════════════════════════════════ --}}
<div class="tfs-actionbar">
    <div class="tfs-stats">
        <div><div class="tfs-stat-v">{{ $packed }}<span style="font-size:12px;color:var(--text-dim)"> / {{ $needed }}</span></div><div class="tfs-stat-l">Boxes packed</div></div>
        <div><div class="tfs-stat-v">{{ number_format($itemsPacked) }}</div><div class="tfs-stat-l">Items</div></div>
        <div><div class="tfs-stat-v">{{ $summary->where('complete', true)->count() }}<span style="font-size:12px;color:var(--text-dim)"> / {{ $summary->count() }}</span></div><div class="tfs-stat-l">Products done</div></div>
    </div>
    <div class="tfs-actionbar-go">
        <a href="{{ route('warehouse.transfers.picking-list', $transfer) }}" target="_blank" class="tf-btn tf-btn-ghost">Print pick note</a>
        <button type="button" class="tf-btn tf-btn-primary" wire:click="openFinish" @disabled(empty($packedBoxes))>
            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            Packing done
        </button>
    </div>
</div>

{{-- ═══ Quantity prompt ════════════════════════════════════════════ --}}
@if($showQuantityPanel)
    <div class="m-sheet-overlay" wire:click="closeQuantityPanel"></div>
    <div class="m-sheet" role="dialog" aria-modal="true" aria-labelledby="tfs-qty-title" x-on:keydown.escape.window="$wire.closeQuantityPanel()"
         x-data="{
             qty: 1, max: {{ (int) $pendingMaxQty }},
             n() { return parseInt(this.qty) || 0 },
             step(d) { this.qty = Math.min(this.max, Math.max(1, this.n() + d)) },
             go() { const q = this.n(); if (q < 1) { this.qty = 1; return } $wire.confirmScannedQuantity(Math.min(q, this.max)) },
         }">
        <div class="m-sheet-handle"></div>
        <div class="m-sheet-head">
            <h2 class="m-sheet-title" id="tfs-qty-title">{{ $pendingProductName }}</h2>
            <button type="button" class="tfs-x m-tap" wire:click="closeQuantityPanel" aria-label="Close">
                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
        <div class="m-sheet-body">
            <p class="tfs-sheet-lead">How many boxes? {{ $pendingAlreadyAssigned }} packed so far, <strong style="color:var(--text)">{{ $pendingMaxQty }} still needed</strong>.</p>
            {{-- Typing and +/- stay in the browser; the number goes to the server once, on confirm --}}
            <div class="tfs-qty-row">
                <button type="button" class="tfs-qty-btn" @click="step(-1)" :disabled="n() <= 1" aria-label="One box less">−</button>
                <x-number-input x-model.number="qty" max="{{ $pendingMaxQty }}" @keydown.enter.prevent="go()" @blur="if (n() < 1) qty = 1"
                                x-init="$nextTick(() => $el.select())" class="tfs-qty" align="center" aria-label="Boxes to pack" />
                <button type="button" class="tfs-qty-btn" @click="step(1)" :disabled="n() >= max" aria-label="One box more">+</button>
            </div>
            <div class="tfs-qty-hint">
                <button type="button" class="tfs-qty-all" x-show="max > 1 && n() !== max" @click="qty = max" x-cloak style="display:none">All {{ $pendingMaxQty }} left</button>
                <span x-show="n() >= max" x-cloak style="display:none">That is all {{ $pendingMaxQty }} left.</span>
            </div>
            @error('pendingQty')<div class="tfs-err" style="text-align:center">{{ $message }}</div>@enderror
            <p class="tfs-sheet-lead" style="text-align:center;margin:12px 0 0"><kbd class="tfs-kbd">Enter</kbd> to pack · <kbd class="tfs-kbd">Esc</kbd> to cancel</p>
        </div>
        <div class="m-sheet-foot">
            <button type="button" class="tf-btn tf-btn-ghost" wire:click="closeQuantityPanel">Cancel</button>
            <button type="button" class="tf-btn tf-btn-primary" @click="go()" :disabled="n() < 1">Pack <span x-text="n() || 1">1</span> <span x-text="n() === 1 || n() < 1 ? 'box' : 'boxes'">box</span></button>
        </div>
    </div>
@endif

{{-- ═══ Packing done ═════════════════════════════════════════════ --}}
@if($confirmFinish)
    <div class="m-sheet-overlay" wire:click="$set('confirmFinish', false)"></div>
    <div class="m-sheet" role="dialog" aria-modal="true" aria-labelledby="tfs-done-title">
        <div class="m-sheet-handle"></div>
        <div class="m-sheet-head">
            <h2 class="m-sheet-title" id="tfs-done-title">Packing done?</h2>
            <button type="button" class="tfs-x m-tap" wire:click="$set('confirmFinish', false)" aria-label="Close">
                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
        <div class="m-sheet-body">
            <p class="tfs-sheet-lead">{{ $packed }} {{ Str::plural('box', $packed) }} ({{ number_format($itemsPacked) }} items) for {{ $transfer->toShop?->name }}. Next, dispatch it to the transporter from the transfer page.</p>
            @if($short->isNotEmpty())
                <div class="tfs-feedback bad" style="margin:0 0 8px">Packed short — tell the shop why:</div>
                @foreach($short as $row)
                    <div style="margin-bottom:10px">
                        <label class="tfs-field-label" for="short-{{ $row['item_id'] }}">
                            {{ $row['product_name'] }} · {{ $row['boxes_packed'] }} of {{ $row['boxes_needed'] }} boxes
                        </label>
                        <input id="short-{{ $row['item_id'] }}" class="tfs-input" style="width:100%" wire:model="shortReasons.{{ $row['item_id'] }}"
                               maxlength="255" placeholder="e.g. Out of stock in the warehouse">
                        @error('shortReasons.' . $row['item_id'])<div class="tfs-err">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            @endif
        </div>
        <div class="m-sheet-foot">
            <button type="button" class="tf-btn tf-btn-ghost" wire:click="$set('confirmFinish', false)">Keep packing</button>
            <button type="button" class="tf-btn tf-btn-primary" wire:click="finishPacking" wire:loading.attr="disabled" wire:target="finishPacking">
                <span wire:loading.remove wire:target="finishPacking">Ready to dispatch</span>
                <span wire:loading wire:target="finishPacking" style="display:none">Saving…</span>
            </button>
        </div>
    </div>
@endif
</div>
