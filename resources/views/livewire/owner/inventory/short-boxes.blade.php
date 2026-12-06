<div style="font-family:var(--font)">
<style>
.sb-header { display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:20px;flex-wrap:wrap }
.sb-title { font-size:22px;font-weight:800;color:var(--text);margin:0 0 4px }
.sb-sub { font-size:13px;color:var(--text-dim);margin:0;max-width:640px;line-height:1.5 }
.sb-kpis { --kpi-cols:3; margin-bottom:20px }
.sb-bar { display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:14px }
.sb-field { display:flex;align-items:center;gap:8px;padding:8px 12px;border-radius:var(--rsm);background:var(--surface);box-shadow:var(--shadow-card) }
.sb-field input, .sb-field select { border:none;background:transparent;color:var(--text);font-size:13px;font-family:var(--font);outline:none;padding:0 }
.sb-field input { min-width:200px }
.sb-pill { padding:7px 14px;border-radius:20px;font-size:12px;font-weight:600;border:none;cursor:pointer;background:var(--surface);color:var(--text-dim);box-shadow:var(--shadow-card);font-family:var(--font) }
.sb-pill.on { background:var(--accent-dim);color:var(--accent) }
.sb-card { background:var(--surface);border:none;border-radius:var(--r);box-shadow:var(--shadow-card) }
.sb-scroll { overflow-x:auto }
.sb-table { width:100%;min-width:900px;border-collapse:collapse }
.sb-table thead tr { border-bottom:2px solid var(--border) }
.sb-table thead th { padding:10px 16px;text-align:left;font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim);white-space:nowrap }
.sb-table tbody tr { border-bottom:1px solid var(--border);transition:background var(--tr) }
.sb-table tbody tr:last-child { border-bottom:none }
.sb-table tbody tr:hover { background:var(--surface2) }
.sb-table td { padding:13px 16px;font-size:13px;vertical-align:middle;white-space:nowrap }
.sb-mono { font-family:var(--mono);font-weight:700 }
.sb-dim { font-size:11px;color:var(--text-dim);margin-top:2px }
.sb-badge { display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;padding:3px 9px;border-radius:6px;white-space:nowrap }
.sb-act { padding:5px 11px;border-radius:7px;border:1.5px solid var(--border);background:transparent;font-size:12px;font-weight:600;cursor:pointer;font-family:var(--font);color:var(--text-sub);transition:all var(--tr);white-space:nowrap }
.sb-act:hover { border-color:var(--accent);color:var(--accent) }
.sb-act.red:hover { border-color:var(--red);color:var(--red) }
.sb-act.primary { background:var(--accent);border-color:var(--accent);color:#fff }
.sb-act.primary:hover { opacity:.88;color:#fff }
.sb-empty { padding:60px 20px;text-align:center }
.sb-empty-title { font-size:15px;font-weight:700;color:var(--text-sub);margin-bottom:6px }
.sb-empty-sub { font-size:13px;color:var(--text-dim) }
.sb-modal-bg { position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:200;display:flex;align-items:center;justify-content:center;padding:16px }
.sb-modal { background:var(--surface);border-radius:var(--r);box-shadow:var(--shadow-card);width:100%;max-width:440px;padding:22px }
.sb-modal-ttl { font-size:16px;font-weight:700;color:var(--text);margin-bottom:2px }
.sb-modal-sub { font-size:12px;color:var(--text-dim);margin-bottom:14px }
.sb-facts { display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px }
.sb-fact { padding:9px 11px;border-radius:var(--rsm);background:var(--bg) }
.sb-fact-l { font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--text-dim) }
.sb-fact-v { font-size:14px;font-weight:700;font-family:var(--mono);color:var(--text);margin-top:2px }
.sb-lbl { font-size:12px;font-weight:600;color:var(--text-sub);margin-bottom:6px;display:block }
.sb-inp { width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:8px;font-size:14px;background:var(--surface);color:var(--text);box-sizing:border-box;outline:none }
.sb-inp:focus { border-color:var(--accent) }
.sb-btns { display:flex;gap:10px;margin-top:16px }
.sb-cancel { padding:11px 18px;background:transparent;border:1.5px solid var(--border);color:var(--text-sub);border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;font-family:var(--font) }
.sb-save { flex:1;padding:11px;background:var(--accent);color:#fff;border:none;border-radius:10px;font-size:13px;font-weight:700;cursor:pointer;font-family:var(--font);box-shadow:0 3px 10px rgba(59,111,212,.25) }
.sb-save:disabled { opacity:.5;cursor:not-allowed }
@media (max-width:640px) { .sb-field input { min-width:0;width:100% } .sb-field { flex:1 1 100% } }
</style>

<div class="sb-header">
    <div>
        <h1 class="sb-title">Short boxes</h1>
        <p class="sb-sub">Opened boxes that are missing pieces, most often because an exchange took one out of a sealed box.
            Set a price and the shop can sell the box as one unit at that price. It is a final sale and not a price override.</p>
    </div>
</div>

{{-- Summary --}}
<div class="ui-kpis sb-kpis m-kpis">
    <div class="ui-kpi">
        <div class="ui-kpi-row">
            <div class="ui-kpi-icon" style="background:var(--accent-dim);color:var(--accent)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
            </div>
            <div class="ui-kpi-body">
                <div class="ui-kpi-label">Short Boxes</div>
                <div class="ui-kpi-sub">Opened, pieces missing</div>
            </div>
        </div>
        <div class="ui-kpi-val">{{ number_format($stats['total']) }}</div>
        <div class="ui-kpi-divider"></div>
        <div class="ui-kpi-footer">
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['pieces']) }}</span><span class="ui-kpi-stat-l">Pieces left</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['missing']) }}</span><span class="ui-kpi-stat-l">Pieces missing</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['shops']) }}</span><span class="ui-kpi-stat-l">Shops</span></div>
        </div>
    </div>
    <div class="ui-kpi">
        <div class="ui-kpi-row">
            <div class="ui-kpi-icon" style="background:var(--green-dim);color:var(--green)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5a1.99 1.99 0 011.41.59l7 7a2 2 0 010 2.82l-5 5a2 2 0 01-2.82 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/></svg>
            </div>
            <div class="ui-kpi-body">
                <div class="ui-kpi-label">On Offer</div>
                <div class="ui-kpi-sub">Priced for sale</div>
            </div>
        </div>
        <div class="ui-kpi-val" style="color:var(--green)">{{ number_format($stats['offered']) }}</div>
        <div class="ui-kpi-divider"></div>
        <div class="ui-kpi-footer">
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['offered_value']) }}</span><span class="ui-kpi-stat-l">Value (RWF)</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['offered_pieces']) }}</span><span class="ui-kpi-stat-l">Pieces</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v" style="{{ $stats['below_cost'] > 0 ? 'color:var(--red)' : '' }}">{{ $stats['below_cost'] }}</span><span class="ui-kpi-stat-l">Below cost</span></div>
        </div>
    </div>
    <div class="ui-kpi">
        <div class="ui-kpi-row">
            <div class="ui-kpi-icon" style="background:var(--amber-dim);color:var(--amber)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <div class="ui-kpi-body">
                <div class="ui-kpi-label">Waiting for a Price</div>
                <div class="ui-kpi-sub">Not on offer yet</div>
            </div>
        </div>
        <div class="ui-kpi-val" style="color:var(--amber)">{{ number_format($stats['unpriced']) }}</div>
        <div class="ui-kpi-divider"></div>
        <div class="ui-kpi-footer">
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ $stats['oldest'] ?? '—' }}</span><span class="ui-kpi-stat-l">Longest waiting</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['from_exchange']) }}</span><span class="ui-kpi-stat-l">From exchanges</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format(max(0, $stats['total'] - $stats['unpriced'])) }}</span><span class="ui-kpi-stat-l">Priced</span></div>
        </div>
    </div>
</div>

{{-- Filters --}}
<div class="sb-bar">
    <div class="sb-field">
        <svg width="14" height="14" fill="none" stroke="var(--text-dim)" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Product, SKU or box code…">
    </div>
    <div class="sb-field">
        <select wire:model.live="shopFilter">
            <option value="all">All shops</option>
            @foreach($shops as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
            @endforeach
        </select>
    </div>
    @foreach(['all' => 'All', 'offered' => 'On offer', 'unpriced' => 'Waiting for a price'] as $key => $label)
        <button type="button" class="sb-pill {{ $show === $key ? 'on' : '' }}" wire:click="$set('show','{{ $key }}')">{{ $label }}</button>
    @endforeach
</div>

{{-- Table --}}
<div class="sb-card">
    <div class="sb-scroll">
        <table class="sb-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Shop</th>
                    <th>Pieces</th>
                    <th>Why it is short</th>
                    <th>Price</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            @forelse($boxes as $box)
                @php
                    $offered   = $service->isOffered($box);
                    $suggested = $service->suggestedPrice($box);
                    $cost      = $service->costOf($box);
                    $missing   = $box->items_total - $box->items_remaining;
                @endphp
                <tr wire:key="sbx-{{ $box->id }}">
                    <td>
                        <div style="font-weight:600;color:var(--text)">{{ $box->product->name ?? '—' }}</div>
                        <div class="sb-dim">{{ $box->product->sku ?? '' }} · {{ $box->box_code }}</div>
                    </td>
                    <td style="color:var(--text-sub)">{{ $shops[$box->location_id] ?? '—' }}</td>
                    <td>
                        <span class="sb-mono">{{ $box->items_remaining }}</span> <span style="color:var(--text-dim)">of {{ $box->items_total }}</span>
                        <div class="sb-dim">{{ $missing }} missing</div>
                    </td>
                    <td style="color:var(--text-sub)">{{ $box->short_reason ?: 'Opened' }}</td>
                    <td>
                        @if($offered)
                            <span class="sb-mono">{{ number_format($box->short_sale_price) }}</span> <span style="font-size:10px;color:var(--text-dim)">RWF</span>
                            @if($box->short_sale_price < $cost)
                                <span class="sb-badge" style="background:var(--red-dim);color:var(--red);margin-left:6px">Below cost</span>
                            @endif
                            <div class="sb-dim">Box rate for these pieces: {{ number_format($suggested) }}</div>
                        @else
                            <span class="sb-badge" style="background:var(--amber-dim);color:var(--amber)">No price</span>
                            @if($box->short_sale_price !== null)
                                <div class="sb-dim">Old offer no longer fits ({{ $box->short_offer_pieces }} pieces then)</div>
                            @else
                                <div class="sb-dim">Box rate: {{ number_format($suggested) }}</div>
                            @endif
                        @endif
                    </td>
                    <td style="text-align:right">
                        <div style="display:inline-flex;gap:6px" x-data="{ sure: false }">
                            <template x-if="!sure">
                                <span style="display:inline-flex;gap:6px">
                                    <button type="button" class="sb-act {{ $offered ? '' : 'primary' }}" wire:click="openPrice({{ $box->id }})">{{ $offered ? 'Change price' : 'Set price' }}</button>
                                    @if($box->short_sale_price !== null)
                                        <button type="button" class="sb-act red" @click="sure = true">Withdraw</button>
                                    @endif
                                </span>
                            </template>
                            <template x-if="sure">
                                <span style="display:inline-flex;gap:6px;align-items:center">
                                    <span style="font-size:12px;color:var(--amber);font-weight:600">Take it off sale?</span>
                                    <button type="button" class="sb-act red" wire:click="withdraw({{ $box->id }})" @click="sure = false">Yes</button>
                                    <button type="button" class="sb-act" @click="sure = false">No</button>
                                </span>
                            </template>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">
                        <div class="sb-empty">
                            <div class="sb-empty-title">No short boxes</div>
                            <div class="sb-empty-sub">Opened boxes with missing pieces appear here, for example after an exchange.</div>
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

@if($pricingBox)
    @php
        $pSuggested = $service->suggestedPrice($pricingBox);
        $pCost      = $service->costOf($pricingBox);
    @endphp
    <div class="sb-modal-bg" wire:key="sb-price-modal" wire:click.self="closePrice">
        <div class="sb-modal">
            <div class="sb-modal-ttl">Price for this short box</div>
            <div class="sb-modal-sub">{{ $pricingBox->product->name }} · {{ $shops[$pricingBox->location_id] ?? '' }}</div>
            <div class="sb-facts">
                <div class="sb-fact"><div class="sb-fact-l">Pieces in the box</div><div class="sb-fact-v">{{ $pricingBox->items_remaining }} of {{ $pricingBox->items_total }}</div></div>
                <div class="sb-fact"><div class="sb-fact-l">Box rate for them</div><div class="sb-fact-v">{{ number_format($pSuggested) }}</div></div>
                <div class="sb-fact"><div class="sb-fact-l">What they cost you</div><div class="sb-fact-v">{{ number_format($pCost) }}</div></div>
                <div class="sb-fact"><div class="sb-fact-l">Full box price</div><div class="sb-fact-v">{{ number_format($pricingBox->product->calculateBoxPrice()) }}</div></div>
            </div>
            @if($pricingBox->short_reason)
                <div class="sb-modal-sub" style="margin-top:-6px">{{ $pricingBox->short_reason }}</div>
            @endif
            <label class="sb-lbl">Sell the whole box for (RWF)</label>
            <x-money-input wire:model="price" class="sb-inp" placeholder="0" />
            @error('price') <div style="font-size:12px;color:var(--red);margin-top:6px">{{ $message }}</div> @enderror
            @if(is_numeric($price) && (int) $price > 0 && (int) $price < $pCost)
                <div style="font-size:12px;color:var(--amber);margin-top:6px;font-weight:600">This is below what the pieces cost you.</div>
            @endif
            <div class="sb-btns">
                <button type="button" class="sb-cancel" wire:click="closePrice">Cancel</button>
                <button type="button" class="sb-save" wire:click="savePrice" wire:loading.attr="disabled" wire:target="savePrice">
                    <span wire:loading.remove wire:target="savePrice">Put on offer</span>
                    <span wire:loading wire:target="savePrice" style="display:none">Saving…</span>
                </button>
            </div>
        </div>
    </div>
@endif
</div>
