<div>
@include('livewire.shop.day-close.partials.entry-rows-styles')

<form wire:submit="saveExpenses" novalidate class="rw-form"
      style="--rw-cols:minmax(0,1.3fr) minmax(0,1fr) 100px minmax(0,1.8fr) minmax(0,.9fr) 32px"
      x-on:rows-invalid.window="setTimeout(() => $el.querySelector('[data-error]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 60)">

    <div class="rw-labels" aria-hidden="true">
        <span>Type</span><span style="text-align:right">Amount (RWF)</span><span>Paid with</span><span>Description</span><span>Receipt no.</span><span></span>
    </div>

    @foreach ($rows as $key => $row)
        <div class="rw-record" wire:key="row-{{ $key }}">
            <div class="rw-line">
                <div class="rw-field">
                    <select wire:model.live="rows.{{ $key }}.categoryId" aria-label="Type"
                            class="rw-input {{ $errors->has("rows.$key.categoryId") ? 'bad' : '' }}">
                        <option value="0">Select type…</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="rw-field">
                    <x-money-input wire:model.live.debounce.400ms="rows.{{ $key }}.amount" placeholder="Amount" aria-label="Amount"
                                   class="rw-input {{ $errors->has('rows.'.$key.'.amount') ? 'bad' : '' }}" />
                </div>
                <div class="rw-field">
                    <select wire:model.live="rows.{{ $key }}.paymentMethod" aria-label="Paid with" class="rw-input">
                        <option value="cash">Cash</option>
                        <option value="mobile_money">MoMo</option>
                        <option value="bank_transfer">Bank</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="rw-field">
                    <input type="text" wire:model="rows.{{ $key }}.description" placeholder="What was it for?" aria-label="Description"
                           class="rw-input {{ $errors->has("rows.$key.description") ? 'bad' : '' }}">
                </div>
                <div class="rw-field rw-wide">
                    <input type="text" wire:model="rows.{{ $key }}.receiptReference" placeholder="Receipt no." aria-label="Receipt number" class="rw-input">
                </div>
                <div class="rw-xcell">
                    @if (count($rows) > 1)
                        <button type="button" class="rw-x" wire:click="removeRow('{{ $key }}')" aria-label="Remove expense {{ $loop->iteration }}" title="Remove">
                            <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    @endif
                </div>
            </div>
            @foreach (['categoryId', 'amount', 'description'] as $field)
                @error("rows.$key.$field") <div class="rw-error" data-error>{{ $message }}</div> @enderror
            @endforeach
        </div>
    @endforeach

    @if (count($rows) < $this::MAX_ROWS)
        <button type="button" class="rw-new" wire:click="addRow" wire:loading.attr="disabled" wire:target="addRow">+ New</button>
    @endif

    @php
        $channels = ['cash' => ['Cash left in drawer', 'expected_cash'], 'mobile_money' => ['MoMo left', 'momo_available'], 'bank_transfer' => ['Bank left', 'bank_available']];
        $entered  = collect($rows)->groupBy('paymentMethod')->map(fn ($g) => $g->sum(fn ($r) => (int) $r['amount']));
        $used     = collect($rows)->pluck('paymentMethod')->unique();
    @endphp
    <div class="rw-foot {{ $inDrawer ? 'stick' : '' }}">
        <div class="rw-sum">
            @if (count($rows) > 1)
                <div><span>Total of {{ count($rows) }} expenses</span><b>{{ number_format($entered->sum()) }} RWF</b></div>
            @endif
            @foreach ($channels as $method => $channel)
                @php
                    [$label, $balance] = $channel;
                    $left = $summary[$balance] - ($entered[$method] ?? 0);
                @endphp
                @if ($used->contains($method))
                    <div><span>{{ $label }}</span><b style="{{ $left < 0 ? 'color:var(--red)' : '' }}">{{ number_format($left) }} RWF</b></div>
                @endif
            @endforeach
        </div>
        @include('livewire.shop.day-close.partials.entry-rows-footer', ['save' => 'saveExpenses', 'one' => 'expense', 'many' => 'expenses', 'count' => count($rows)])
    </div>
</form>
</div>
