<div>
@include('livewire.shop.day-close.partials.entry-rows-styles')

@php
    $cols = implode(' ', array_filter([
        $showDescription ? '150px' : 'minmax(112px,1fr)', '104px', '84px',
        $showDescription ? 'minmax(160px,1fr)' : null,
        $showReceipt ? '100px' : null,
        '32px',
    ]));
    $min = 356 + ($showDescription ? 168 : 0) + ($showReceipt ? 108 : 0);
@endphp
<form wire:submit="saveExpenses" novalidate class="rw-form {{ $showDescription || $showReceipt ? 'rw-extra' : '' }}"
      style="--rw-cols:{{ $cols }};--rw-min:{{ $min }}px"
      x-on:rows-invalid.window="setTimeout(() => $el.querySelector('[data-error]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 60)">

    <div class="rw-scroll">
    <div class="rw-inner">
    <div class="rw-labels" aria-hidden="true">
        <span>Type</span><span style="text-align:right">Amount (RWF)</span><span>Paid with</span>
        @if ($showDescription) <span>Description</span> @endif
        @if ($showReceipt) <span>Receipt no.</span> @endif
        <span></span>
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
                @if ($showDescription)
                    <div class="rw-field" wire:key="desc-{{ $key }}">
                        <input type="text" wire:model="rows.{{ $key }}.description" placeholder="What was it for?" aria-label="Description"
                               class="rw-input {{ $errors->has("rows.$key.description") ? 'bad' : '' }}">
                    </div>
                @endif
                @if ($showReceipt)
                    <div class="rw-field" wire:key="receipt-{{ $key }}">
                        <input type="text" wire:model="rows.{{ $key }}.receiptReference" placeholder="Receipt no." aria-label="Receipt number" class="rw-input">
                    </div>
                @endif
                <div class="rw-xcell">
                    @if (count($rows) > 1)
                        <button type="button" class="rw-x" wire:click="removeRow('{{ $key }}')" aria-label="Remove expense {{ $loop->iteration }}" title="Remove">
                            <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    @endif
                </div>
            </div>
            @foreach ($showDescription ? ['categoryId', 'amount', 'description'] : ['categoryId', 'amount'] as $field)
                @error("rows.$key.$field") <div class="rw-error" data-error>{{ $message }}</div> @enderror
            @endforeach
        </div>
    @endforeach

    </div>
    </div>

    <div class="rw-bar">
        @if (count($rows) < $this::MAX_ROWS)
            <button type="button" class="rw-new" wire:click="addRow" wire:loading.attr="disabled" wire:target="addRow">+ New</button>
        @endif
        <div class="rw-toggles">
            <button type="button" class="rw-toggle" wire:click="$toggle('showDescription')" aria-pressed="{{ $showDescription ? 'true' : 'false' }}">
                {{ $showDescription ? 'Hide' : 'Show' }} description
            </button>
            <button type="button" class="rw-toggle" wire:click="$toggle('showReceipt')" aria-pressed="{{ $showReceipt ? 'true' : 'false' }}">
                {{ $showReceipt ? 'Hide' : 'Show' }} receipt no.
            </button>
        </div>
    </div>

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
