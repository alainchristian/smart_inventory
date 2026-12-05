<div style="font-family:var(--font)">
<style>
.ad-field     { margin-bottom:18px; }
.ad-label     { display:block;font-size:12px;font-weight:700;color:var(--text-sub);margin-bottom:6px;letter-spacing:.3px; }
.ad-label span { color:var(--red); }
.ad-label em  { font-style:normal;font-weight:500;color:var(--text-dim); }
.ad-input     { width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:14px;background:var(--surface);color:var(--text);
                outline:none;box-sizing:border-box;font-family:var(--font);transition:border-color var(--tr); }
.ad-input:focus { border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-dim); }
.ad-money     { position:relative; }
.ad-money .ad-input { font-family:var(--mono);font-size:18px;font-weight:700;text-align:right;padding-right:52px;-moz-appearance:textfield; }
.ad-money-u   { position:absolute;right:14px;top:50%;transform:translateY(-50%);font-size:12px;color:var(--text-dim);pointer-events:none; }
.ad-seg       { display:grid;grid-template-columns:1fr 1fr;gap:4px;padding:3px;border-radius:10px;border:1.5px solid var(--border); }
.ad-seg button { padding:7px 4px;border:none;border-radius:7px;background:transparent;font-size:12px;font-weight:600;color:var(--text-dim);
                 cursor:pointer;font-family:var(--font);transition:all var(--tr); }
.ad-seg button:hover  { color:var(--text);background:var(--surface2); }
.ad-seg button.active { background:var(--accent);color:#fff; }
.ad-hint      { font-size:12px;color:var(--text-dim);margin-top:6px; }
.ad-error     { font-size:12px;color:var(--red);margin-top:5px; }
.ad-actions   { display:flex;justify-content:flex-end;gap:8px;padding-top:16px;margin-top:4px;border-top:1px solid var(--border); }
.ad-btn       { padding:10px 18px;border-radius:var(--rsm);font-size:13px;font-weight:600;cursor:pointer;font-family:var(--font);transition:all var(--tr);
                display:inline-flex;align-items:center;justify-content:center;gap:6px;white-space:nowrap; }
.ad-btn-ghost { background:var(--surface);color:var(--text-sub);border:1px solid var(--border); }
.ad-btn-ghost:hover { background:var(--surface2);color:var(--text); }
.ad-btn-primary { background:var(--accent);color:#fff;border:1px solid var(--accent);box-shadow:0 3px 10px rgba(59,111,212,.25); }
.ad-btn-primary:hover { opacity:.88; }
.ad-btn-primary:disabled { opacity:.5;cursor:not-allowed; }
@keyframes ad-spin { to { transform:rotate(360deg) } }
@media (max-width:640px) {
    .ad-seg button { min-height:34px !important;min-width:0 !important;padding:7px 4px !important; }
}
@media (max-width:480px) {
    .ad-actions .ad-btn { flex:1; }
}
</style>

@include('livewire.shop.day-close.partials.entry-rows-styles')

<form wire:submit="saveDeposits" novalidate
      x-on:rows-invalid.window="setTimeout(() => $el.querySelector('[data-error]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 60)">
    @foreach ($rows as $key => $row)
        <div class="rw-row" wire:key="row-{{ $key }}">
            @if (count($rows) > 1)
                <div class="rw-head">
                    <span class="rw-title">Deposit {{ $loop->iteration }}</span>
                    <button type="button" class="rw-remove" wire:click="removeRow('{{ $key }}')">Remove</button>
                </div>
            @endif
            <div class="ad-field">
                <label class="ad-label">Deposit from</label>
                <div class="ad-seg">
                    @foreach (['cash' => 'Cash drawer', 'mobile_money' => 'Mobile money'] as $source => $label)
                        <button type="button" class="{{ $row['source'] === $source ? 'active' : '' }}" wire:click="$set('rows.{{ $key }}.source', '{{ $source }}')">{{ $label }}</button>
                    @endforeach
                </div>
            </div>

            <div class="ad-field">
                <label class="ad-label" for="ad-amt-{{ $key }}">Amount <span>*</span></label>
                <div class="ad-money">
                    <x-money-input id="ad-amt-{{ $key }}" wire:model.live.debounce.400ms="rows.{{ $key }}.amount" placeholder="0" class="ad-input" />
                    <span class="ad-money-u">RWF</span>
                </div>
                @error("rows.$key.amount") <div class="ad-error" data-error>{{ $message }}</div> @enderror
            </div>

            <div class="ad-field">
                <label class="ad-label" for="ad-ref-{{ $key }}">Bank slip / reference <em>(optional)</em></label>
                <input id="ad-ref-{{ $key }}" type="text" wire:model="rows.{{ $key }}.bankReference" placeholder="Slip or reference number" class="ad-input" style="font-family:var(--mono)">
                @error("rows.$key.bankReference") <div class="ad-error" data-error>{{ $message }}</div> @enderror
            </div>

            <div class="ad-field">
                <label class="ad-label" for="ad-notes-{{ $key }}">Notes <em>(optional)</em></label>
                <input id="ad-notes-{{ $key }}" type="text" wire:model="rows.{{ $key }}.notes" placeholder="Bank, branch, who deposited…" class="ad-input">
                @error("rows.$key.notes") <div class="ad-error" data-error>{{ $message }}</div> @enderror
            </div>
        </div>
    @endforeach

    @if (count($rows) < $this::MAX_ROWS)
        <button type="button" class="rw-add" wire:click="addRow" wire:loading.attr="disabled" wire:target="addRow">+ Add another deposit</button>
    @endif

    @php
        $cash = collect($rows)->where('source', 'cash')->sum(fn ($r) => (int) $r['amount']);
        $momo = collect($rows)->where('source', 'mobile_money')->sum(fn ($r) => (int) $r['amount']);
        $cashLeft = $summary['expected_cash'] - $cash;
        $momoLeft = $summary['momo_available'] - $momo;
    @endphp
    <div class="rw-foot {{ $inDrawer ? 'stick' : '' }}">
        <div class="rw-sum">
            @if (count($rows) > 1)
                <div><span>Total of {{ count($rows) }} deposits</span><b>{{ number_format($cash + $momo) }} RWF</b></div>
            @endif
            <div><span>Cash left in drawer</span><b style="{{ $cashLeft < 0 ? 'color:var(--red)' : '' }}">{{ number_format($cashLeft) }} RWF</b></div>
            <div><span>MoMo left</span><b style="{{ $momoLeft < 0 ? 'color:var(--red)' : '' }}">{{ number_format($momoLeft) }} RWF</b></div>
        </div>
        <div class="ad-actions">
            @if ($inDrawer)
                <button type="button" class="ad-btn ad-btn-ghost" @click="$dispatch('dc-record-close')">Cancel</button>
            @endif
            <button type="submit" class="ad-btn ad-btn-primary" wire:loading.attr="disabled" wire:target="saveDeposits">
                <span wire:loading.remove wire:target="saveDeposits">{{ count($rows) > 1 ? 'Save ' . count($rows) . ' deposits' : 'Save deposit' }}</span>
                <span wire:loading.flex wire:target="saveDeposits" style="display:none;align-items:center;gap:6px">
                    <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" style="animation:ad-spin 1s linear infinite"><path d="M21 12a9 9 0 11-6.219-8.56"/></svg>
                    Saving…
                </span>
            </button>
        </div>
    </div>
</form>
</div>
