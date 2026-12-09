<div style="font-family:var(--font)">
<style>
.ri-header { display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:20px;flex-wrap:wrap }
.ri-title { font-size:22px;font-weight:800;color:var(--text);margin:0 0 4px }
.ri-sub { font-size:13px;color:var(--text-dim);margin:0;max-width:680px;line-height:1.5 }
.ri-kpis { --kpi-cols:3; margin-bottom:20px }
.ri-bar { display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:14px }
.ri-tabs { display:inline-flex;gap:2px;padding:3px;border-radius:10px;background:var(--surface);box-shadow:var(--shadow-card) }
.ri-tab { padding:7px 14px;border-radius:8px;font-size:12px;font-weight:700;border:none;background:transparent;color:var(--text-dim);cursor:pointer;font-family:var(--font);white-space:nowrap }
.ri-tab.on { background:var(--accent-dim);color:var(--accent) }
.ri-tab b { font-family:var(--mono);margin-left:4px }
.ri-field { display:flex;align-items:center;gap:8px;padding:8px 12px;border-radius:var(--rsm);background:var(--surface);box-shadow:var(--shadow-card) }
.ri-field input, .ri-field select { border:none;background:transparent;color:var(--text);font-size:14px;font-family:var(--font);outline:none;padding:0 }
.ri-field input { min-width:200px }
.ri-card { background:var(--surface);border-radius:var(--r);box-shadow:var(--shadow-card) }
.ri-table { width:100%;min-width:960px;border-collapse:collapse }
.ri-table thead tr { border-bottom:2px solid var(--border) }
.ri-table thead th { padding:10px 16px;text-align:left;font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim);white-space:nowrap }
.ri-table th.num, .ri-table td.num { text-align:right }
.ri-table tbody tr { border-bottom:1px solid var(--border);transition:background var(--tr) }
.ri-table tbody tr:last-child { border-bottom:none }
.ri-table tbody tr:hover { background:var(--surface2) }
.ri-table td { padding:13px 16px;font-size:13px;vertical-align:middle;white-space:nowrap }
.ri-name { font-weight:700;color:var(--text) }
.ri-dim { font-size:11px;color:var(--text-dim);margin-top:2px }
.ri-mono { font-family:var(--mono);font-weight:700;color:var(--text) }
.ri-pill { display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;padding:3px 9px;border-radius:20px;white-space:nowrap }
.ri-pill.good { background:var(--green-dim);color:var(--green) }
.ri-pill.damaged { background:var(--red-dim);color:var(--red) }
.ri-pill.late { background:var(--amber-dim);color:var(--amber) }
.ri-pill.neutral { background:var(--bg);color:var(--text-sub) }
.ri-btn { display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:7px 14px;border-radius:8px;font-size:12px;font-weight:700;border:none;cursor:pointer;font-family:var(--font);white-space:nowrap;transition:all var(--tr) }
.ri-btn-pr { background:var(--accent);color:#fff }
.ri-btn-pr:hover { opacity:.9 }
.ri-btn-gh { background:var(--surface);color:var(--text-sub);border:1.5px solid var(--border) }
.ri-btn-gh:hover { color:var(--text);border-color:var(--border-hi) }
.ri-btn-lg { padding:11px 18px;font-size:13px;border-radius:10px }
.ri-btn:disabled { opacity:.45;cursor:not-allowed }
.ri-empty { padding:56px 20px;text-align:center }
.ri-empty-t { font-size:15px;font-weight:700;color:var(--text-sub);margin-bottom:6px }
.ri-empty-s { font-size:13px;color:var(--text-dim) }
.ri-x { border:none;background:var(--bg);color:var(--text-sub);width:32px;height:32px;border-radius:9px;cursor:pointer;flex-shrink:0;display:flex;align-items:center;justify-content:center }

/* decision sheet */
.ri-facts { display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:14px }
.ri-fact { padding:9px 11px;border-radius:var(--rsm);background:var(--bg) }
.ri-fact-l { font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--text-dim) }
.ri-fact-v { font-size:14px;font-weight:700;font-family:var(--mono);color:var(--text);margin-top:2px }
.ri-sec { font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--text-dim);margin:16px 0 8px }
.ri-src { display:flex;justify-content:space-between;gap:10px;font-size:12px;padding:6px 0;border-bottom:1px dashed var(--border);color:var(--text-sub) }
.ri-src:last-child { border-bottom:none }
.ri-out { display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--border) }
.ri-out:last-of-type { border-bottom:none }
.ri-out-ico { width:32px;height:32px;border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0 }
.ri-out-main { flex:1;min-width:0 }
.ri-out-ttl { font-size:14px;font-weight:700;color:var(--text) }
.ri-out-sub { font-size:12px;color:var(--text-dim);margin-top:1px;white-space:normal;line-height:1.4 }
.ri-out .ri-qty { width:92px;flex-shrink:0;padding:9px 10px;border:1.5px solid var(--border);border-radius:9px;font-size:15px;background:var(--surface);color:var(--text);outline:none;box-sizing:border-box }
.ri-out .ri-qty:focus { border-color:var(--accent) }
.ri-inp { width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:14px;background:var(--surface);color:var(--text);box-sizing:border-box;outline:none;font-family:var(--font) }
.ri-inp:focus { border-color:var(--accent) }
.ri-left { display:flex;justify-content:space-between;align-items:center;margin-top:12px;padding:10px 12px;border-radius:10px;font-size:13px;font-weight:600 }
.ri-err { font-size:12px;color:var(--red);margin-top:8px;font-weight:600 }
@media (max-width:640px) {
    .ri-field { flex:1 1 100% }
    .ri-field input { min-width:0;width:100% }
    .ri-field input, .ri-field select, .ri-inp, .ri-out .ri-qty { font-size:16px }
    .ri-facts { grid-template-columns:1fr 1fr }
}
.ri-link { color:var(--accent);font-weight:600;text-decoration:none }
.ri-link:hover { text-decoration:underline }
.ri-photos { display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px }
.ri-photos img { width:72px;height:72px;object-fit:cover;border-radius:10px;border:1px solid var(--border);display:block }
.ri-seg { display:flex;gap:4px;padding:3px;border-radius:10px;background:var(--bg);border:1px solid var(--border) }
.ri-seg button { flex:1;padding:8px 6px;border:0;border-radius:8px;background:transparent;font-size:13px;font-weight:600;color:var(--text-sub);cursor:pointer;white-space:nowrap }
.ri-seg button.on { background:var(--surface);color:var(--accent);border:1px solid var(--border) }
.ri-out-rest { color:var(--accent);font-weight:600 }
</style>

@php
    $shopName = fn ($id) => $shops[$id] ?? '—';
    $days = fn ($at) => $at ? (int) floor(abs(now()->diffInDays($at))) : 0;
    $outcomes = [
        'recover'            => ['Back in stock', 'Into opened boxes of this product first, until each is full again.', 'var(--green)', 'var(--green-dim)', 'M5 13l4 4L19 7'],
        'sent_to_warehouse'  => ['Send to the warehouse', 'Into its opened boxes of this product first. Good pieces only.', 'var(--accent)', 'var(--accent-dim)', 'M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4'],
        'discount_sale'      => ['Sell as is', 'At a lower price per piece, at the till. Final sale.', 'var(--amber)', 'var(--amber-dim)', 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z'],
        'write_off'          => ['Dismiss', 'Written off as a loss.', 'var(--red)', 'var(--red-dim)', 'M6 18L18 6M6 6l12 12'],
        'return_to_supplier' => ['Back to the supplier', 'Owner only.', 'var(--accent)', 'var(--accent-dim)', 'M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6'],
        'repair'             => ['Repair', 'Owner only.', 'var(--violet)', 'var(--violet-dim)', 'M11 4a2 2 0 114 0v1a1 1 0 001 1h3a1 1 0 011 1v3a1 1 0 01-1 1h-1a2 2 0 100 4h1a1 1 0 011 1v3a1 1 0 01-1 1h-3a1 1 0 01-1-1v-1a2 2 0 10-4 0v1a1 1 0 01-1 1H7a1 1 0 01-1-1v-3a1 1 0 00-1-1H4a2 2 0 110-4h1a1 1 0 001-1V7a1 1 0 011-1h3a1 1 0 001-1V4z'],
        'dispose'            => ['Dispose of', 'Owner only.', 'var(--text-sub)', 'var(--bg)', 'M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16'],
    ];
    $condPill = fn ($c) => match ($c) { 'good' => ['good', 'Good condition'], 'repaired' => ['good', 'Repaired'], default => ['damaged', 'Damaged'] };
    $decisionLabel = function ($r) {
        if ($r->disposition?->value === 'pending') return [$r->pieces_recovered . ' back in stock · ' . $r->quantity_damaged . ' still waiting', 'neutral'];
        return match ($r->disposition?->value) {
            'restocked'     => ['Back in stock', 'good'],
            'discount_sale' => ['Sell as is · ' . number_format((int) $r->clearance_price) . ' RWF / pc', 'late'],
            'write_off'     => ['Dismissed', 'damaged'],
            'sent_to_warehouse' => ['Sent to the warehouse' . ($r->stockReturn ? ' · ' . $r->stockReturn->return_number . ($r->stockReturn->status === 'received' ? ', received' : ', on the way') : ''), 'neutral'],
            'repair'        => [$r->repair_returned_at ? 'Repaired' : 'At repair', 'neutral'],
            'return_to_supplier' => ['Back to the supplier' . ($r->supplier_name ? ' · ' . $r->supplier_name : '') . match ($r->claim_status) {
                'credited' => ' · credited ' . number_format((int) $r->claim_amount) . ' RWF', 'replaced' => ' · ' . (int) $r->claim_pieces . ' replaced',
                'rejected' => ' · rejected', 'open' => ' · claim open', default => '' }, $r->claim_status === 'rejected' ? 'damaged' : 'neutral'],
            default         => [$r->disposition?->label() ?? '—', 'neutral'],
        };
    };
@endphp

<div class="ri-header m-page-head">
    <div>
        <h1 class="ri-title m-dup-title">Returned items</h1>
        <p class="ri-sub">Pieces customers brought back at {{ $this->isOwner ? 'the shops' : 'your shop' }}, one row per product and condition.
            They are not on sale until someone decides: back in stock, sell as is at a lower price, or dismiss.
            @unless($this->isOwner) The owner is told about every decision. @endunless</p>
    </div>
</div>

{{-- Summary --}}
<div class="ui-kpis ri-kpis m-kpis">
    <div class="ui-kpi">
        <div class="ui-kpi-row">
            <div class="ui-kpi-icon" style="background:var(--accent-dim);color:var(--accent)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 15v-1a4 4 0 00-4-4H8m0 0l3 3m-3-3l3-3m9 14V5a2 2 0 00-2-2H6a2 2 0 00-2 2v16l4-2 4 2 4-2 4 2z"/></svg>
            </div>
            <div class="ui-kpi-body">
                <div class="ui-kpi-label">Waiting</div>
                <div class="ui-kpi-sub">Pieces without a decision</div>
            </div>
        </div>
        <div class="ui-kpi-val" @if($stats['waiting_pieces'] > 0) style="color:var(--red)" @endif>{{ number_format($stats['waiting_pieces']) }}</div>
        <div class="ui-kpi-divider"></div>
        <div class="ui-kpi-footer">
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['waiting_value']) }}</span><span class="ui-kpi-stat-l">Value (RWF)</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v" style="color:var(--green)">{{ number_format($stats['waiting_good']) }}</span><span class="ui-kpi-stat-l">Good condition</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v" style="color:var(--red)">{{ number_format($stats['waiting_damaged']) }}</span><span class="ui-kpi-stat-l">Damaged</span></div>
        </div>
    </div>
    <div class="ui-kpi">
        <div class="ui-kpi-row">
            <div class="ui-kpi-icon" style="background:var(--amber-dim);color:var(--amber)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <div class="ui-kpi-body">
                <div class="ui-kpi-label">Oldest Waiting</div>
                <div class="ui-kpi-sub">Reminder after {{ $alertDays }} {{ $alertDays === 1 ? 'day' : 'days' }}</div>
            </div>
        </div>
        <div class="ui-kpi-val" style="{{ ($stats['oldest_days'] ?? 0) >= $alertDays ? 'color:var(--amber)' : '' }}">{{ $stats['oldest_days'] === null ? '—' : $stats['oldest_days'] . ($stats['oldest_days'] === 1 ? ' day' : ' days') }}</div>
        <div class="ui-kpi-divider"></div>
        <div class="ui-kpi-footer">
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['waiting']) }}</span><span class="ui-kpi-stat-l">Products waiting</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v" style="{{ $stats['overdue'] > 0 ? 'color:var(--amber)' : '' }}">{{ number_format($stats['overdue']) }}</span><span class="ui-kpi-stat-l">Over {{ $alertDays }} days</span></div>
        </div>
    </div>
    <div class="ui-kpi">
        <div class="ui-kpi-row">
            <div class="ui-kpi-icon" style="background:var(--green-dim);color:var(--green)">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <div class="ui-kpi-body">
                <div class="ui-kpi-label">Back in Stock</div>
                <div class="ui-kpi-sub">Decided this month</div>
            </div>
        </div>
        <div class="ui-kpi-val" style="color:var(--green)">{{ number_format($stats['back_pieces']) }}</div>
        <div class="ui-kpi-divider"></div>
        <div class="ui-kpi-footer">
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['back_value']) }}</span><span class="ui-kpi-stat-l">Value back (RWF)</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v">{{ number_format($stats['sold_pieces']) }}</span><span class="ui-kpi-stat-l">Put on sale as is</span></div>
            <div class="ui-kpi-stat"><span class="ui-kpi-stat-v" style="{{ $stats['lost_value'] > 0 ? 'color:var(--red)' : '' }}">{{ number_format($stats['lost_value']) }}</span><span class="ui-kpi-stat-l">Dismissed / other (RWF)</span></div>
        </div>
    </div>
</div>

{{-- Filters --}}
<div class="ri-bar">
    <div class="ri-tabs">
        <button type="button" class="ri-tab {{ $tab === 'waiting' ? 'on' : '' }}" wire:click="$set('tab','waiting')">Waiting <b style="{{ $stats['waiting'] > 0 ? 'color:var(--red)' : '' }}">{{ $stats['waiting'] }}</b></button>
        <button type="button" class="ri-tab {{ $tab === 'follow' ? 'on' : '' }}" wire:click="$set('tab','follow')">Follow up @if($stats['follow'])<b style="color:var(--red)">{{ $stats['follow'] }}</b>@endif</button>
        <button type="button" class="ri-tab {{ $tab === 'decided' ? 'on' : '' }}" wire:click="$set('tab','decided')">Decided</button>
    </div>
    <div class="ri-field">
        <svg width="14" height="14" fill="none" stroke="var(--text-dim)" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Product or SKU…">
    </div>
    @if($this->isOwner)
        <div class="ri-field">
            <select wire:model.live="shopFilter">
                <option value="all">All shops</option>
                @foreach($shops as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        </div>
    @endif
    <div class="ri-field">
        <select wire:model.live="condition">
            <option value="all">Any condition</option>
            <option value="good">Good condition</option>
            <option value="damaged">Damaged</option>
            <option value="repaired">Repaired</option>
        </select>
    </div>
</div>

{{-- Table --}}
<div class="ri-card">
    <div class="m-scroll" style="overflow-x:auto">
        <table class="ri-table m-sticky-first">
            <thead>
                <tr>
                    <th>Product</th>
                    @if($this->isOwner)<th>Shop</th>@endif
                    <th>Condition</th>
                    <th class="num">Pieces</th>
                    <th class="num">Value</th>
                    @if($tab === 'waiting')
                        <th>Waiting</th>
                        <th>From</th>
                        <th></th>
                    @elseif($tab === 'follow')
                        <th>Where they are</th>
                        <th>Since</th>
                        <th></th>
                    @else
                        <th>Decision</th>
                        <th>By</th>
                    @endif
                </tr>
            </thead>
            <tbody>
            @forelse($records as $r)
                @php
                    $src = $sources[$r->split_from_id ?: $r->id] ?? collect();
                    $d = $days($r->recorded_at);
                @endphp
                <tr wire:key="ri-{{ $r->id }}">
                    <td>
                        <div class="ri-name">{{ $r->product->name ?? '—' }}</div>
                        <div class="ri-dim">{{ $r->product->sku ?? '' }} · {{ $r->damage_reference }}@if(count($photos[$r->id] ?? [])) · <a href="{{ route('damage-photos.show', $photos[$r->id][0]) }}" target="_blank" rel="noopener" class="ri-link">{{ count($photos[$r->id]) }} {{ count($photos[$r->id]) === 1 ? 'photo' : 'photos' }}</a>@endif</div>
                    </td>
                    @if($this->isOwner)<td style="color:var(--text-sub)">{{ $shopName($r->location_id) }}</td>@endif
                    @php [$cTone, $cLbl] = $condPill($r->condition); @endphp
                    <td><span class="ri-pill {{ $cTone }}">{{ $cLbl }}</span></td>
                    @if($tab === 'waiting')
                        <td class="num"><span class="ri-mono">{{ number_format($r->quantity_damaged) }}</span>
                            @if($r->pieces_recovered > 0)<div class="ri-dim">{{ $r->pieces_recovered }} already back</div>@endif</td>
                        <td class="num"><span class="ri-mono">{{ number_format($r->estimated_loss) }}</span> <span class="ri-dim">RWF</span></td>
                        <td>
                            @if($d >= $alertDays)
                                <span class="ri-pill late">{{ $d }} days</span>
                            @else
                                <span style="color:var(--text-sub)">{{ $d === 0 ? 'Today' : $d . ($d === 1 ? ' day' : ' days') }}</span>
                            @endif
                        </td>
                        <td>
                            <span style="color:var(--text-sub)">{{ $src->count() }} {{ $src->count() === 1 ? 'return' : 'returns' }}</span>
                            <div class="ri-dim">{{ $src->pluck('return_number')->filter()->unique()->take(2)->implode(', ') }}{{ $src->pluck('return_number')->filter()->unique()->count() > 2 ? '…' : '' }}</div>
                        </td>
                        <td class="num">
                            @if(app(\App\Services\Inventory\DamageDecisions::class)->canDecide(auth()->user(), $r))
                                <button type="button" class="ri-btn ri-btn-pr m-tap" wire:click="openDecide({{ $r->id }})">Decide</button>
                            @endif
                        </td>
                    @elseif($tab === 'follow')
                        @php [$lbl, $tone] = $decisionLabel($r); @endphp
                        <td class="num"><span class="ri-mono">{{ number_format($r->quantity_damaged) }}</span></td>
                        <td class="num"><span class="ri-mono">{{ number_format($r->estimated_loss) }}</span> <span class="ri-dim">RWF</span></td>
                        <td><span class="ri-pill {{ $tone }}">{{ $lbl }}</span>
                            @if($r->disposition_notes)<div class="ri-dim" title="{{ $r->disposition_notes }}">{{ \Illuminate\Support\Str::limit($r->disposition_notes, 40) }}</div>@endif</td>
                        <td><span style="color:var(--text-sub)">{{ $r->disposition_decided_at ? local_time($r->disposition_decided_at)->format('d M Y') : '' }}</span>
                            <div class="ri-dim">{{ $r->dispositionDecidedBy?->name }}</div></td>
                        <td class="num">
                            @if($r->isAtRepair())
                                <button type="button" class="ri-btn ri-btn-pr m-tap" wire:click="openFollow({{ $r->id }})">Back from repair</button>
                            @elseif($this->isOwner)
                                <button type="button" class="ri-btn ri-btn-pr m-tap" wire:click="openFollow({{ $r->id }})">Settle claim</button>
                            @else
                                <span class="ri-dim">The owner settles it</span>
                            @endif
                        </td>
                    @else
                        @php
                            [$lbl, $tone] = $decisionLabel($r);
                            $pieces = $r->disposition?->value === 'restocked' ? $r->pieces_recovered : ($r->disposition?->value === 'pending' ? $r->pieces_recovered : $r->quantity_damaged);
                            $value  = in_array($r->disposition?->value, ['restocked', 'pending'], true) ? $r->loss_recovered : $r->estimated_loss;
                            $by     = $r->dispositionDecidedBy?->name ?? $r->recoveredBy?->name;
                            $at     = $r->disposition_decided_at ?? $r->recovered_at;
                        @endphp
                        <td class="num"><span class="ri-mono">{{ number_format($pieces) }}</span></td>
                        <td class="num"><span class="ri-mono">{{ number_format($value) }}</span> <span class="ri-dim">RWF</span></td>
                        <td>
                            <span class="ri-pill {{ $tone }}">{{ $lbl }}</span>
                            @if($r->disposition?->value === 'discount_sale')<div class="ri-dim">{{ (int) $r->clearance_qty_left }} left to sell</div>@endif
                            @if($r->pieces_recovered > 0 && ! in_array($r->disposition?->value, ['restocked', 'pending'], true))<div class="ri-dim" style="color:var(--green)">+ {{ $r->pieces_recovered }} back in stock</div>@endif
                            @if($r->disposition_notes)<div class="ri-dim" title="{{ $r->disposition_notes }}">{{ \Illuminate\Support\Str::limit($r->disposition_notes, 40) }}</div>@endif
                        </td>
                        <td>
                            <span style="color:var(--text-sub)">{{ $by ?? '—' }}</span>
                            <div class="ri-dim">{{ $at ? local_time($at)->format('d M Y, H:i') : '' }}</div>
                        </td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="8">
                        <div class="ri-empty m-empty">
                            <div class="ri-empty-t">{{ ['waiting' => 'Nothing waiting', 'follow' => 'Nothing to follow up', 'decided' => 'No decisions yet'][$tab] }}</div>
                            <div class="ri-empty-s">{{ ['waiting' => 'Returned pieces appear here once a return is approved.', 'follow' => 'Pieces at repair and open supplier claims appear here.', 'decided' => 'Decided returned items appear here.'][$tab] }}</div>
                        </div>
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($records->hasPages())
        <div style="padding:14px 16px;border-top:1px solid var(--border)">{{ $records->links() }}</div>
    @endif
</div>

{{-- Decision sheet --}}
@if($deciding)
    @php
        $allowed = array_values(array_filter($managerOnly ? \App\Services\Inventory\DamageDecisions::MANAGER_DECISIONS : array_keys($outcomes),
            fn ($k) => $k !== 'sent_to_warehouse' || $sendable));
        $total = (int) $deciding->quantity_damaged;
    @endphp
    <div class="m-sheet-overlay" wire:click="closeDecide"></div>
    <div class="m-sheet" role="dialog" aria-modal="true" aria-labelledby="ri-decide-title" wire:key="ri-sheet-{{ $deciding->id }}"
         x-data="{ total: {{ $total }},
                   n(k) { const v = parseInt(String($wire.parts[k] ?? '').replace(/,/g, '')); return isNaN(v) ? 0 : v },
                   used() { return {{ json_encode($allowed) }}.reduce((s, k) => s + this.n(k), 0) },
                   left() { return this.total - this.used() },
                   keys: {{ json_encode($allowed) }}, bal: @js($balancer),
                   put(k, v) { $wire.parts[k] = v > 0 ? String(v) : '' },
                   // Like the checkout's payment channels: one number changes, the others follow at once.
                   // The leftover option takes what remains; when that option itself is edited, the
                   // other options give or take the difference (the last one first).
                   edited(k) { this.$nextTick(() => {
                       const v = Math.min(this.n(k), this.total);
                       this.put(k, v);
                       let room = this.total - v;
                       const others = this.keys.filter(x => x !== k);
                       const sink = k !== this.bal && this.keys.includes(this.bal) ? this.bal : (this.last && others.includes(this.last) ? this.last : others[0]);
                       for (const x of others.filter(x => x !== sink)) { const c = Math.min(this.n(x), room); this.put(x, c); room -= c; }
                       if (sink) this.put(sink, room);
                       if (k !== this.bal) this.last = k;
                   }) },
                   last: null }">
        <div class="m-sheet-handle"></div>
        <div class="m-sheet-head">
            <div style="min-width:0">
                <h2 class="m-sheet-title" id="ri-decide-title">{{ $deciding->product->name ?? 'Returned items' }}</h2>
                @php [$cTone, $cLbl] = $condPill($deciding->condition); @endphp
                <div class="ri-dim">{{ $shopName($deciding->location_id) }} · <span class="ri-pill {{ $cTone }}" style="padding:1px 7px">{{ $cLbl }}</span></div>
            </div>
            <button type="button" class="ri-x m-tap" wire:click="closeDecide" aria-label="Close">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
        <div class="m-sheet-body">
            <div class="ri-facts">
                <div class="ri-fact"><div class="ri-fact-l">Pieces</div><div class="ri-fact-v">{{ number_format($total) }}</div></div>
                <div class="ri-fact"><div class="ri-fact-l">Value</div><div class="ri-fact-v">{{ number_format($deciding->estimated_loss) }}</div></div>
                <div class="ri-fact"><div class="ri-fact-l">Waiting</div><div class="ri-fact-v">{{ ($wd = $days($deciding->recorded_at)) === 0 ? 'Today' : $wd . ($wd === 1 ? ' day' : ' days') }}</div></div>
            </div>

            @if($deciding->repair_returned_at)
                <div class="ri-dim" style="margin:-4px 0 12px">Back from repair {{ local_time($deciding->repair_returned_at)->format('d M Y') }}{{ $deciding->repair_cost ? ' · cost ' . number_format($deciding->repair_cost) . ' RWF' : '' }}{{ $deciding->repair_notes ? ' · ' . $deciding->repair_notes : '' }}</div>
            @endif
            @if(count($photos[$deciding->id] ?? []))
                <div class="ri-photos">
                    @foreach($photos[$deciding->id] as $pid)
                        <a href="{{ route('damage-photos.show', $pid) }}" target="_blank" rel="noopener"><img src="{{ route('damage-photos.show', $pid) }}" alt="Photo of the damage" loading="lazy"></a>
                    @endforeach
                </div>
            @endif

            <div class="ri-sec" style="margin-top:4px">What to do with them</div>
            @foreach($allowed as $k)
                @php [$t, $sub, $fg, $bg, $path] = $outcomes[$k]; @endphp
                <div class="ri-out" wire:key="ri-out-{{ $k }}" x-on:input="edited(@js($k))">
                    <span class="ri-out-ico" style="background:{{ $bg }};color:{{ $fg }}">
                        <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $path }}"/></svg>
                    </span>
                    <div class="ri-out-main">
                        <div class="ri-out-ttl">{{ $t }}</div>
                        <div class="ri-out-sub">{{ $managerOnly || ! str_contains($sub, 'Owner only') ? $sub : '' }}@if($k === $balancer)<span class="ri-out-rest">{{ $sub && ($managerOnly || ! str_contains($sub, 'Owner only')) ? ' · ' : '' }}Takes the pieces left over</span>@endif</div>
                    </div>
                    <x-number-input wire:model="parts.{{ $k }}" max="{{ $total }}" class="ri-qty" placeholder="0" aria-label="{{ $t }}: pieces" />
                </div>
                @if($k === 'discount_sale')
                    <div x-show="n('discount_sale') > 0" x-cloak style="padding:0 0 12px 44px">
                        <label class="ri-dim" style="display:block;font-weight:600;margin-bottom:5px">Price per piece (RWF) · normal {{ number_format((int) ($deciding->product->selling_price ?? 0)) }}</label>
                        <x-money-input wire:model="clearancePrice" class="ri-inp" placeholder="0" />
                    </div>
                @endif
                @if($k === 'return_to_supplier')
                    <div x-show="n('return_to_supplier') > 0" x-cloak style="padding:0 0 12px 44px">
                        <label class="ri-dim" style="display:block;font-weight:600;margin-bottom:5px">Supplier</label>
                        <input type="text" wire:model="supplier" class="ri-inp" maxlength="200" placeholder="Who supplied it">
                        <div class="ri-dim" style="margin-top:4px">The claim stays open under Follow up until you record what the supplier did.</div>
                    </div>
                @endif
            @endforeach

            <div class="ri-left" :style="left() < 0 ? 'background:var(--red-dim);color:var(--red)' : (left() === 0 ? 'background:var(--green-dim);color:var(--green)' : 'background:var(--bg);color:var(--text-sub)')">
                <span x-text="left() < 0 ? 'Too many pieces' : (left() === 0 ? 'Every piece decided' : 'Still waiting after this')"></span>
                <span class="ri-mono" style="color:inherit" x-text="left() < 0 ? (-left()) + ' over' : left()"></span>
            </div>
            @error('parts')<div class="ri-err">{{ $message }}</div>@enderror

            <div class="ri-sec">Note</div>
            <input type="text" wire:model="note" class="ri-inp" placeholder="Optional, e.g. inspected, box intact" maxlength="1000">

            @if($decidingSources->isNotEmpty())
                <div class="ri-sec">Came back in</div>
                @foreach($decidingSources as $s)
                    <div class="ri-src">
                        <span><b style="color:var(--text)">{{ $s->return_number ?? 'Return' }}</b>{{ $s->customer_name ? ' · ' . $s->customer_name : '' }}<br><span class="ri-dim">{{ $s->recorded_at ? local_time($s->recorded_at)->format('d M Y') : '' }}{{ $s->note ? ' · ' . \Illuminate\Support\Str::limit($s->note, 50) : '' }}</span></span>
                        <span class="ri-mono" style="white-space:nowrap">{{ $s->quantity }} pcs</span>
                    </div>
                @endforeach
            @endif
        </div>
        <div class="m-sheet-foot">
            <button type="button" class="ri-btn ri-btn-gh ri-btn-lg" wire:click="closeDecide">Cancel</button>
            <button type="button" class="ri-btn ri-btn-pr ri-btn-lg" wire:click="saveDecision" wire:loading.attr="disabled" wire:target="saveDecision" :disabled="used() === 0 || left() < 0">
                <span wire:loading.remove wire:target="saveDecision">Save decision</span>
                <span wire:loading wire:target="saveDecision" style="display:none">Saving…</span>
            </button>
        </div>
    </div>
@endif
{{-- Follow-up sheet: back from repair / settle a supplier claim --}}
@if($following)
    @php $atRepair = $following->isAtRepair(); @endphp
    <div class="m-sheet-overlay" wire:click="closeFollow"></div>
    <div class="m-sheet" role="dialog" aria-modal="true" aria-labelledby="ri-follow-title" wire:key="ri-follow-{{ $following->id }}" x-data="{ res: @entangle('claimResult') }">
        <div class="m-sheet-handle"></div>
        <div class="m-sheet-head">
            <div style="min-width:0">
                <h2 class="m-sheet-title" id="ri-follow-title">{{ $atRepair ? 'Back from repair' : 'Settle the supplier claim' }}</h2>
                <div class="ri-dim">{{ $following->product->name ?? '' }} · {{ number_format($following->quantity_damaged) }} pcs · {{ $shopName($following->location_id) }}</div>
            </div>
            <button type="button" class="ri-x m-tap" wire:click="closeFollow" aria-label="Close">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
        <div class="m-sheet-body">
            @if($atRepair)
                <p class="ri-dim" style="font-size:13px;margin:0 0 12px">The pieces wait again under Waiting, marked Repaired, for a new decision: back in stock, sell as is or dismiss.</p>
                <div class="ri-sec" style="margin-top:0">Repair cost (RWF)</div>
                <x-money-input wire:model="followAmount" class="ri-inp" placeholder="Optional" />
            @else
                <div class="ri-sec" style="margin-top:0">What did {{ $following->supplier_name ?: 'the supplier' }} do?</div>
                <div class="ri-seg" role="radiogroup">
                    <button type="button" :class="res === 'credited' && 'on'" x-on:click="res = 'credited'">Credited us</button>
                    <button type="button" :class="res === 'replaced' && 'on'" x-on:click="res = 'replaced'">Replaced pieces</button>
                    <button type="button" :class="res === 'rejected' && 'on'" x-on:click="res = 'rejected'">Rejected</button>
                </div>
                <div x-show="res === 'credited'" style="margin-top:12px">
                    <label class="ri-dim" style="display:block;font-weight:600;margin-bottom:5px">Amount credited (RWF) · loss {{ number_format($following->estimated_loss) }}</label>
                    <x-money-input wire:model="followAmount" class="ri-inp" placeholder="0" />
                </div>
                <div x-show="res === 'replaced'" x-cloak style="margin-top:12px">
                    <label class="ri-dim" style="display:block;font-weight:600;margin-bottom:5px">New pieces received (up to {{ $following->quantity_damaged }})</label>
                    <x-number-input wire:model="followPieces" max="{{ (int) $following->quantity_damaged }}" class="ri-inp" placeholder="0" />
                    <div class="ri-dim" style="margin-top:4px">They go into stock at {{ $shopName($following->location_id) }}, opened boxes first.</div>
                </div>
                <div x-show="res === 'rejected'" x-cloak class="ri-dim" style="margin-top:12px">The pieces stay a loss.</div>
            @endif
            <div class="ri-sec">Note</div>
            <input type="text" wire:model="followNote" class="ri-inp" maxlength="1000" placeholder="Optional">
            @error('follow')<div class="ri-err">{{ $message }}</div>@enderror
        </div>
        <div class="m-sheet-foot">
            <button type="button" class="ri-btn ri-btn-gh ri-btn-lg" wire:click="closeFollow">Cancel</button>
            <button type="button" class="ri-btn ri-btn-pr ri-btn-lg" wire:click="saveFollow" wire:loading.attr="disabled" wire:target="saveFollow">Save</button>
        </div>
    </div>
@endif
</div>
