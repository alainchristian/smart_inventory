<div style="font-family:var(--font)">
<style>
.ee-overlay { position:fixed;inset:0;z-index:400;background:rgba(26,31,54,.45);backdrop-filter:blur(2px); }
.ee-drawer  { position:fixed;top:0;right:0;bottom:0;z-index:401;width:440px;max-width:100vw;background:var(--surface);
              border-left:1px solid var(--border);box-shadow:-8px 0 40px rgba(26,31,54,.14);display:flex;flex-direction:column;margin:0; }
.ee-head  { display:flex;align-items:center;justify-content:space-between;gap:12px;padding:18px 22px;border-bottom:1px solid var(--border); }
.ee-title { font-size:16px;font-weight:800;color:var(--text);margin:0; }
.ee-close { width:32px;height:32px;border-radius:8px;border:none;background:var(--surface2);color:var(--text-sub);cursor:pointer; }
.ee-body  { flex:1;overflow-y:auto;padding:22px; }
.ee-field { margin-bottom:16px; }
.ee-label { display:block;font-size:12px;font-weight:700;color:var(--text-sub);margin-bottom:6px; }
.ee-input { width:100%;padding:10px 12px;border:1.5px solid var(--border);border-radius:9px;font-size:16px;
            background:var(--surface);color:var(--text);outline:none;box-sizing:border-box;font-family:var(--font); }
.ee-input:focus { border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-dim); }
.ee-input:disabled { opacity:.6; }
.ee-error { font-size:12px;color:var(--red);margin-top:4px; }
.ee-hint  { font-size:12px;color:var(--text-dim);margin-top:4px; }
.ee-foot  { display:flex;gap:10px;padding:16px 22px;border-top:1px solid var(--border); }
.ee-save  { flex:1;padding:12px;background:var(--accent);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:700;cursor:pointer;font-family:var(--font); }
.ee-cancel { padding:12px 20px;background:transparent;border:1.5px solid var(--border);color:var(--text-sub);border-radius:10px;font-size:14px;font-weight:600;cursor:pointer;font-family:var(--font); }
@media (max-width:768px) { .ee-drawer { left:0;width:auto; } .ee-cancel { flex:1; } }
</style>

@if ($entryId)
    <div x-data @keydown.escape.window="$wire.close()" wire:key="ee-{{ $type }}-{{ $entryId }}">
        <div class="ee-overlay" wire:click="close"></div>
        <form class="ee-drawer" wire:submit="save" role="dialog" aria-modal="true">
            <div class="ee-head">
                <h2 class="ee-title">Edit {{ ['expense' => 'expense', 'withdrawal' => 'withdrawal', 'deposit' => 'bank deposit'][$type] }}</h2>
                <button type="button" class="ee-close" wire:click="close" aria-label="Close">✕</button>
            </div>
            <div class="ee-body">
                @if ($type === 'expense')
                    <div class="ee-field">
                        <label class="ee-label" for="ee-category">Category</label>
                        <select id="ee-category" class="ee-input" wire:model="categoryId">
                            @foreach ($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach
                        </select>
                        @error('categoryId') <div class="ee-error">{{ $message }}</div> @enderror
                    </div>
                @endif

                <div class="ee-field">
                    <label class="ee-label">Amount (RWF)</label>
                    <x-money-input wire:model="amount" class="ee-input" :disabled="$fromRequest" />
                    @error('amount') <div class="ee-error">{{ $message }}</div> @enderror
                    @if ($fromRequest)<div class="ee-hint">Paid for a warehouse request, so the amount and method stay as asked.</div>@endif
                </div>

                <div class="ee-field">
                    <label class="ee-label" for="ee-channel">{{ $type === 'deposit' ? 'From' : 'Paid by' }}</label>
                    <select id="ee-channel" class="ee-input" wire:model.live="channel" @disabled($fromRequest)>
                        <option value="cash">Cash</option>
                        <option value="mobile_money">MoMo</option>
                        @if ($type === 'expense')
                            <option value="bank_transfer">Bank</option>
                            <option value="other">Other</option>
                        @endif
                    </select>
                </div>

                <div class="ee-field">
                    <label class="ee-label" for="ee-text">{{ ['expense' => 'Description', 'withdrawal' => 'Reason', 'deposit' => 'Notes'][$type] }}</label>
                    <input id="ee-text" type="text" class="ee-input" wire:model="text" maxlength="500">
                    @error('text') <div class="ee-error">{{ $message }}</div> @enderror
                </div>

                @if ($type !== 'withdrawal' || $channel === 'mobile_money')
                    <div class="ee-field">
                        <label class="ee-label" for="ee-ref">{{ ['expense' => 'Receipt number', 'withdrawal' => 'MoMo reference', 'deposit' => 'Slip number'][$type] }}</label>
                        <input id="ee-ref" type="text" class="ee-input" wire:model="reference" maxlength="100">
                        @error('reference') <div class="ee-error">{{ $message }}</div> @enderror
                    </div>
                @endif
            </div>
            <div class="ee-foot">
                <button type="button" class="ee-cancel" wire:click="close">Cancel</button>
                <button type="submit" class="ee-save" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">Save changes</span>
                    <span wire:loading wire:target="save" style="display:none">Saving…</span>
                </button>
            </div>
        </form>
    </div>
@endif
</div>
