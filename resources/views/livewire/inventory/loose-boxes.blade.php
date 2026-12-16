<div style="font-family:var(--font)">
<style>
.lb-header { display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:20px;flex-wrap:wrap }
.lb-title { font-size:22px;font-weight:800;color:var(--text);margin:0 0 4px }
.lb-sub { font-size:13px;color:var(--text-dim);margin:0;max-width:640px;line-height:1.5 }
.lb-kpis { --kpi-cols:3; margin-bottom:20px }
.lb-hint { font-size:12px;color:var(--text-dim);margin-top:6px;line-height:1.5 }
.lb-link { background:none;border:none;padding:0;color:var(--accent);font-size:12px;font-weight:600;cursor:pointer;font-family:var(--font) }
.lb-bar { display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:14px }
.lb-field { display:flex;align-items:center;gap:8px;padding:8px 12px;border-radius:var(--rsm);background:var(--surface);box-shadow:var(--shadow-card) }
.lb-field input, .lb-field select { border:none;background:transparent;color:var(--text);font-size:13px;font-family:var(--font);outline:none;padding:0 }
.lb-field input { min-width:200px }
.lb-pill { padding:7px 14px;border-radius:20px;font-size:12px;font-weight:600;border:none;cursor:pointer;background:var(--surface);color:var(--text-dim);box-shadow:var(--shadow-card);font-family:var(--font) }
.lb-pill.on { background:var(--accent-dim);color:var(--accent) }
.lb-card { background:var(--surface);border:none;border-radius:var(--r);box-shadow:var(--shadow-card) }
.lb-scroll { overflow-x:auto }
.lb-table { width:100%;min-width:900px;border-collapse:collapse }
.lb-table thead tr { border-bottom:2px solid var(--border) }
.lb-table thead th { padding:10px 16px;text-align:left;font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim);white-space:nowrap }
.lb-table tbody tr { border-bottom:1px solid var(--border);transition:background var(--tr) }
.lb-table tbody tr:last-child { border-bottom:none }
.lb-table tbody tr:hover { background:var(--surface2) }
.lb-table td { padding:13px 16px;font-size:13px;vertical-align:middle;white-space:nowrap }
.lb-mono { font-family:var(--mono);font-weight:700 }
.lb-dim { font-size:11px;color:var(--text-dim);margin-top:2px }
.lb-badge { display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;padding:3px 9px;border-radius:6px;white-space:nowrap }
.lb-act { padding:5px 11px;border-radius:7px;border:1.5px solid var(--border);background:transparent;font-size:12px;font-weight:600;cursor:pointer;font-family:var(--font);color:var(--text-sub);transition:all var(--tr);white-space:nowrap }
.lb-act:hover { border-color:var(--accent);color:var(--accent) }
.lb-act.red:hover { border-color:var(--red);color:var(--red) }
.lb-act.primary { background:var(--accent);border-color:var(--accent);color:#fff }
.lb-act.primary:hover { opacity:.88;color:#fff }
.lb-empty { padding:60px 20px;text-align:center }
.lb-empty-title { font-size:15px;font-weight:700;color:var(--text-sub);margin-bottom:6px }
.lb-empty-sub { font-size:13px;color:var(--text-dim) }
.lb-modal-bg { position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:200;display:flex;align-items:center;justify-content:center;padding:16px }
.lb-modal { background:var(--surface);border-radius:var(--r);box-shadow:var(--shadow-card);width:100%;max-width:440px;padding:22px }
.lb-modal-ttl { font-size:16px;font-weight:700;color:var(--text);margin-bottom:2px }
.lb-modal-sub { font-size:12px;color:var(--text-dim);margin-bottom:14px }
.lb-facts { display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px }
.lb-fact { padding:9px 11px;border-radius:var(--rsm);background:var(--bg) }
.lb-fact-l { font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--text-dim) }
.lb-fact-v { font-size:14px;font-weight:700;font-family:var(--mono);color:var(--text);margin-top:2px }
.lb-lbl { font-size:12px;font-weight:600;color:var(--text-sub);margin-bottom:6px;display:block }
.lb-inp { width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:8px;font-size:14px;background:var(--surface);color:var(--text);box-sizing:border-box;outline:none }
.lb-inp:focus { border-color:var(--accent) }
.lb-btns { display:flex;gap:10px;margin-top:16px }
.lb-cancel { padding:11px 18px;background:transparent;border:1.5px solid var(--border);color:var(--text-sub);border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;font-family:var(--font) }
.lb-save { flex:1;padding:11px;background:var(--accent);color:#fff;border:none;border-radius:10px;font-size:13px;font-weight:700;cursor:pointer;font-family:var(--font);box-shadow:0 3px 10px rgba(59,111,212,.25) }
.lb-save:disabled { opacity:.5;cursor:not-allowed }
@media (max-width:640px) { .lb-field input { min-width:0;width:100% } .lb-field { flex:1 1 100% } }
</style>


<div class="lb-header">
    <div>
        <h1 class="lb-title">Loose boxes</h1>
        <p class="lb-sub">Opened boxes at {{ $this->isOwner ? 'the shops' : 'your shop' }}: after an exchange, damaged goods, a return…
            If the product is not sold by single piece (full box only, or single pieces off), its pieces can still be sold one by one at the piece price below.
            @if($this->isOwner) A box missing pieces can also be offered whole at one price. @else When you change a piece price, the owner is told. @endif</p>
    </div>
</div>

{{-- Summary --}}
<div class="ui-kpis lb-kpis m-kpis">
    <div class="ui-kpi">
        <div class="ui-kpi-row">
            <div class="ui-kpi-icon" style="background:var(--accent-dim);color:var(--accent)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
            </div>
            <div class="ui-kpi-body">
                <div class="ui-kpi-label">Opened Boxes</div>
                <div class="ui-kpi-sub">At {{ $this->isOwner ? 'shops' : 'your shop' }}</div>
            </div>
        </div>
        <div class="ui-kpi-val">{{ number_format($stats['total']) }}</div>
        <div class="ui-kpi-divider"></div>
        <div class="ui-kpi-footer">
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['pieces']) }}</span><span class="ui-kpi-stat-l">Pieces left</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['missing']) }}</span><span class="ui-kpi-stat-l">Pieces gone</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['from_exchange']) }}</span><span class="ui-kpi-stat-l">From exchanges</span></div>
        </div>
    </div>
    <div class="ui-kpi">
        <div class="ui-kpi-row">
            <div class="ui-kpi-icon" style="background:var(--green-dim);color:var(--green)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5a1.99 1.99 0 011.41.59l7 7a2 2 0 010 2.82l-5 5a2 2 0 01-2.82 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/></svg>
            </div>
            <div class="ui-kpi-body">
                <div class="ui-kpi-label">Sold by the Piece</div>
                <div class="ui-kpi-sub">Box-only products, opened</div>
            </div>
        </div>
        <div class="ui-kpi-val" style="color:var(--green)">{{ number_format($stats['loose']) }}</div>
        <div class="ui-kpi-divider"></div>
        <div class="ui-kpi-footer">
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['loose_pieces']) }}</span><span class="ui-kpi-stat-l">Pieces</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['custom']) }}</span><span class="ui-kpi-stat-l">Price set by hand</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v" style="{{ $stats['below_cost'] > 0 ? 'color:var(--red)' : '' }}">{{ $stats['below_cost'] }}</span><span class="ui-kpi-stat-l">Below cost</span></div>
        </div>
    </div>
    <div class="ui-kpi">
        <div class="ui-kpi-row">
            <div class="ui-kpi-icon" style="background:var(--amber-dim);color:var(--amber)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M5 7l1 12a2 2 0 002 2h8a2 2 0 002-2l1-12M9 7V4h6v3"/></svg>
            </div>
            <div class="ui-kpi-body">
                <div class="ui-kpi-label">Offered Whole</div>
                <div class="ui-kpi-sub">Sold as one at a set price</div>
            </div>
        </div>
        <div class="ui-kpi-val" style="color:var(--amber)">{{ number_format($stats['offered']) }}</div>
        <div class="ui-kpi-divider"></div>
        <div class="ui-kpi-footer">
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['offered_value']) }}</span><span class="ui-kpi-stat-l">Value (RWF)</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['shops']) }}</span><span class="ui-kpi-stat-l">Shops</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format(max(0, $stats['total'] - $stats['offered'])) }}</span><span class="ui-kpi-stat-l">Not offered</span></div>
        </div>
    </div>
</div>

{{-- Filters --}}
<div class="lb-bar">
    <div class="lb-field">
        <svg width="14" height="14" fill="none" stroke="var(--text-dim)" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Product, SKU or box code…">
    </div>
    @if($this->isOwner)
    <div class="lb-field">
        <select wire:model.live="shopFilter">
            <option value="all">All locations</option>
            @foreach($shops as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
            @foreach($warehouses as $id => $name)
                <option value="w{{ $id }}">{{ $name }} (warehouse)</option>
            @endforeach
        </select>
    </div>
    @endif
    @foreach(['all' => 'All', 'pieces' => 'Sold by the piece', 'offered' => 'Offered whole'] as $key => $label)
        <button type="button" class="lb-pill {{ $show === $key ? 'on' : '' }}" wire:click="$set('show','{{ $key }}')">{{ $label }}</button>
    @endforeach
</div>

{{-- Table --}}
<div class="lb-card">
    <div class="lb-scroll m-scroll">
        <table class="lb-table">
            <thead>
                <tr>
                    <th>Product</th>
                    @if($this->isOwner)<th>Location</th>@endif
                    <th>Pieces</th>
                    <th>Why it is open</th>
                    <th>Piece price</th>
                    <th>Whole box</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            @forelse($boxes as $box)
                @php
                    $isLoose   = $loose->isLooseBox($box);
                    $isShort   = $short->isShort($box);
                    $offered   = $short->isOffered($box);
                    $piece     = $isLoose ? $loose->piecePrice($box) : null;
                    $auto      = $loose->autoPiecePrice($box->product);
                    $cost      = (int) $box->product->purchase_price;
                @endphp
                <tr wire:key="lbx-{{ $box->id }}">
                    <td>
                        <div style="font-weight:600;color:var(--text)">{{ $box->product->name ?? '—' }}</div>
                        <div class="lb-dim">{{ $box->product->sku ?? '' }} · {{ $box->box_code }}</div>
                    </td>
                    @if($this->isOwner)<td style="color:var(--text-sub)">{{ $box->location_type?->value === 'warehouse' ? ($warehouses[$box->location_id] ?? '—') . ' (warehouse)' : ($shops[$box->location_id] ?? '—') }}</td>@endif
                    <td>
                        <span class="lb-mono">{{ $box->items_remaining }}</span> <span style="color:var(--text-dim)">of {{ $box->items_total }}</span>
                    </td>
                    <td style="color:var(--text-sub)">{{ $box->short_reason ?: 'Opened' }}</td>
                    <td>
                        @if($isLoose)
                            <span class="lb-mono">{{ number_format($piece) }}</span> <span style="font-size:10px;color:var(--text-dim)">RWF</span>
                            @if($piece < $cost)
                                <span class="lb-badge" style="background:var(--red-dim);color:var(--red);margin-left:6px">Below cost</span>
                            @endif
                            <div class="lb-dim">
                                @if($box->loose_piece_price !== null)
                                    Set by {{ $box->loosePriceBy->name ?? '—' }} · automatic {{ number_format($auto) }}
                                @else
                                    Automatic (box price ÷ {{ $box->product->items_per_box }})
                                @endif
                            </div>
                        @else
                            <span style="color:var(--text-dim)">Sold loose at the product's prices</span>
                        @endif
                    </td>
                    <td>
                        @if($offered)
                            <span class="lb-mono">{{ number_format($box->short_sale_price) }}</span> <span style="font-size:10px;color:var(--text-dim)">RWF</span>
                        @elseif($isShort)
                            <span style="color:var(--text-dim)">Not offered</span>
                        @else
                            <span style="color:var(--text-dim)">—</span>
                        @endif
                    </td>
                    <td style="text-align:right">
                        <div style="display:inline-flex;gap:6px" x-data="{ sure: false }">
                            <template x-if="!sure">
                                <span style="display:inline-flex;gap:6px">
                                    @if($isLoose)
                                        <button type="button" class="lb-act primary" wire:click="openPiece({{ $box->id }})">Piece price</button>
                                    @endif
                                    @if($this->isOwner && $isShort)
                                        <button type="button" class="lb-act" wire:click="openPrice({{ $box->id }})">{{ $offered ? 'Change offer' : 'Offer whole' }}</button>
                                        @if($box->short_sale_price !== null)
                                            <button type="button" class="lb-act red" @click="sure = true">Withdraw</button>
                                        @endif
                                    @endif
                                </span>
                            </template>
                            <template x-if="sure">
                                <span style="display:inline-flex;gap:6px;align-items:center">
                                    <span style="font-size:12px;color:var(--amber);font-weight:600">Stop offering it whole?</span>
                                    <button type="button" class="lb-act red" wire:click="withdraw({{ $box->id }})" @click="sure = false">Yes</button>
                                    <button type="button" class="lb-act" @click="sure = false">No</button>
                                </span>
                            </template>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7">
                        <div class="lb-empty">
                            <div class="lb-empty-title">No opened boxes</div>
                            <div class="lb-empty-sub">Opened boxes appear here, for example after an exchange or when damaged goods leave good pieces.</div>
                        </div>
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($boxes->hasPages())
        <div style="padding:14px 16px;border-top:1px solid var(--border)">{{ $boxes->links() }}</div>
    @endif
</div>

{{-- Piece price --}}
@if($pieceBox)
    @php
        $pAuto = $loose->autoPiecePrice($pieceBox->product);
        $pCost = (int) $pieceBox->product->purchase_price;
    @endphp
    <div class="lb-modal-bg" wire:key="lb-piece-modal" wire:click.self="closePiece">
        <div class="lb-modal">
            <div class="lb-modal-ttl">Price of one piece</div>
            <div class="lb-modal-sub">{{ $pieceBox->product->name }} · {{ $pieceBox->box_code }} · {{ $pieceBox->location_type?->value === 'warehouse' ? ($warehouses[$pieceBox->location_id] ?? '') : ($shops[$pieceBox->location_id] ?? '') }}</div>
            <div class="lb-facts">
                <div class="lb-fact"><div class="lb-fact-l">Pieces in the box</div><div class="lb-fact-v">{{ $pieceBox->items_remaining }} of {{ $pieceBox->items_total }}</div></div>
                <div class="lb-fact"><div class="lb-fact-l">Automatic price</div><div class="lb-fact-v">{{ number_format($pAuto) }}</div></div>
                @if($this->isOwner)
                <div class="lb-fact"><div class="lb-fact-l">Cost of a piece</div><div class="lb-fact-v">{{ number_format($pCost) }}</div></div>
                @endif
                <div class="lb-fact"><div class="lb-fact-l">Full box price</div><div class="lb-fact-v">{{ number_format($pieceBox->product->calculateBoxPrice()) }}</div></div>
            </div>
            <label class="lb-lbl">Sell one piece for (RWF)</label>
            <x-money-input wire:model="piecePrice" class="lb-inp" placeholder="0" />
            @error('piecePrice') <div style="font-size:12px;color:var(--red);margin-top:6px">{{ $message }}</div> @enderror
            @if($this->isOwner && is_numeric($piecePrice) && (int) $piecePrice > 0 && (int) $piecePrice < $pCost)
                <div style="font-size:12px;color:var(--amber);margin-top:6px;font-weight:600">This is below what a piece costs you.</div>
            @endif
            <div class="lb-hint">
                Only this box. @if(! $this->isOwner) The owner is told when you change it. @endif
                @if($pieceBox->loose_piece_price !== null)
                    <button type="button" class="lb-link" wire:click="resetPiece">Use the automatic price ({{ number_format($pAuto) }})</button>
                @endif
            </div>
            <div class="lb-btns">
                <button type="button" class="lb-cancel" wire:click="closePiece">Cancel</button>
                <button type="button" class="lb-save" wire:click="savePiece" wire:loading.attr="disabled" wire:target="savePiece">
                    <span wire:loading.remove wire:target="savePiece">Save price</span>
                    <span wire:loading wire:target="savePiece" style="display:none">Saving…</span>
                </button>
            </div>
        </div>
    </div>
@endif

{{-- Whole-box offer (owner) --}}
@if($pricingBox)
    @php
        $pSuggested = $short->suggestedPrice($pricingBox);
        $pCostAll   = $short->costOf($pricingBox);
    @endphp
    <div class="lb-modal-bg" wire:key="lb-price-modal" wire:click.self="closePrice">
        <div class="lb-modal">
            <div class="lb-modal-ttl">Offer the whole box</div>
            <div class="lb-modal-sub">{{ $pricingBox->product->name }} · {{ $shops[$pricingBox->location_id] ?? '' }} · sold as one, final sale</div>
            <div class="lb-facts">
                <div class="lb-fact"><div class="lb-fact-l">Pieces in the box</div><div class="lb-fact-v">{{ $pricingBox->items_remaining }} of {{ $pricingBox->items_total }}</div></div>
                <div class="lb-fact"><div class="lb-fact-l">Box rate for them</div><div class="lb-fact-v">{{ number_format($pSuggested) }}</div></div>
                <div class="lb-fact"><div class="lb-fact-l">What they cost you</div><div class="lb-fact-v">{{ number_format($pCostAll) }}</div></div>
                <div class="lb-fact"><div class="lb-fact-l">Full box price</div><div class="lb-fact-v">{{ number_format($pricingBox->product->calculateBoxPrice()) }}</div></div>
            </div>
            <label class="lb-lbl">Sell the whole box for (RWF)</label>
            <x-money-input wire:model="price" class="lb-inp" placeholder="0" />
            @error('price') <div style="font-size:12px;color:var(--red);margin-top:6px">{{ $message }}</div> @enderror
            @if(is_numeric($price) && (int) $price > 0 && (int) $price < $pCostAll)
                <div style="font-size:12px;color:var(--amber);margin-top:6px;font-weight:600">This is below what the pieces cost you.</div>
            @endif
            <div class="lb-btns">
                <button type="button" class="lb-cancel" wire:click="closePrice">Cancel</button>
                <button type="button" class="lb-save" wire:click="savePrice" wire:loading.attr="disabled" wire:target="savePrice">
                    <span wire:loading.remove wire:target="savePrice">Put on offer</span>
                    <span wire:loading wire:target="savePrice" style="display:none">Saving…</span>
                </button>
            </div>
        </div>
    </div>
@endif
</div>
