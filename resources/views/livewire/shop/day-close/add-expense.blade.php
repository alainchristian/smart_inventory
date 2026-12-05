<div>
@include('livewire.shop.day-close.partials.entry-rows-styles')

@php
    $cols = implode(' ', array_filter([
        $showDescription ? '150px' : 'minmax(96px,1fr)', '100px', '78px',
        $showDescription ? 'minmax(160px,1fr)' : null,
        $showReceipt ? '100px' : null,
        '64px',
    ]));
    $min = 356 + ($showDescription ? 166 : 0) + ($showReceipt ? 106 : 0);
@endphp
<form wire:submit="saveExpenses" novalidate class="rw-form {{ $inDrawer ? 'rw-in-drawer' : '' }} {{ $showDescription || $showReceipt ? 'rw-extra' : '' }}"
      style="--rw-cols:{{ $cols }};--rw-min:{{ $min }}px"
      x-on:row-added.window="setTimeout(() => { const m = $el.querySelector('.rw-main'); m.scrollTop = m.scrollHeight; m.querySelector('.rw-scroll').scrollLeft = 0 }, 60)"
      x-on:rows-invalid.window="setTimeout(() => $el.querySelector('[data-error]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 60)">

    <div class="rw-main">
    @include('livewire.shop.day-close.partials.entry-rows-columns', ['toggles' => [
        ['showDescription', $showDescription, 'description', 'text'],
        ['showReceipt', $showReceipt, 'receipt no.', 'receipt'],
    ]])

    <div class="rw-scroll">
    <div class="rw-inner">
    <div class="rw-labels" aria-hidden="true">
        <span>Type</span><span style="text-align:right">Amount (RWF)</span><span>Paid with</span>
        @if ($showDescription) <span>Description</span> @endif
        @if ($showReceipt) <span>Receipt no.</span> @endif
        <span></span>
    </div>

    @php $canAdd = $this->canAddRow(); @endphp
    @foreach ($rows as $key => $row)
        <div class="rw-record" wire:key="row-{{ $key }}">
            <div class="rw-line">
                <div class="rw-field">
                    <select wire:model.live="rows.{{ $key }}.categoryId" aria-label="Type"
                            class="rw-input {{ $errors->has("rows.$key.categoryId") ? 'bad' : '' }}">
                        <option value="0">Type…</option>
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
                        <input type="text" wire:model.live.debounce.400ms="rows.{{ $key }}.description" placeholder="What was it for?" aria-label="Description"
                               class="rw-input {{ $errors->has("rows.$key.description") ? 'bad' : '' }}">
                    </div>
                @endif
                @if ($showReceipt)
                    <div class="rw-field" wire:key="receipt-{{ $key }}">
                        <input type="text" wire:model="rows.{{ $key }}.receiptReference" placeholder="Receipt no." aria-label="Receipt number" class="rw-input">
                    </div>
                @endif
                @include('livewire.shop.day-close.partials.entry-rows-actions', [
                    'key' => $key, 'label' => 'expense ' . $loop->iteration, 'count' => count($rows),
                    'last' => $loop->last, 'canAdd' => $canAdd,
                ])
            </div>
            @foreach ($showDescription ? ['categoryId', 'amount', 'description'] : ['categoryId', 'amount'] as $field)
                @error("rows.$key.$field") <div class="rw-error" data-error>{{ $message }}</div> @enderror
            @endforeach
        </div>
    @endforeach

    </div>
    </div>

    </div>

    @php
        $channels = ['cash' => ['Cash left in drawer', 'expected_cash'], 'mobile_money' => ['MoMo left', 'momo_available'], 'bank_transfer' => ['Bank left', 'bank_available']];
        $entered  = collect($rows)->groupBy('paymentMethod')->map(fn ($g) => $g->sum(fn ($r) => (int) $r['amount']));
        $used     = collect($rows)->pluck('paymentMethod')->unique();
    @endphp
    <div class="rw-foot">
        <div class="rw-sum">
            @if ($this->filledCount() > 1)
                <div><span>Total of {{ $this->filledCount() }} expenses</span><b>{{ number_format($entered->sum()) }} RWF</b></div>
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
        @include('livewire.shop.day-close.partials.entry-rows-footer', ['save' => 'saveExpenses', 'one' => 'expense', 'many' => 'expenses', 'count' => $this->filledCount()])
    </div>
</form>
</div>
