{{--
    Icon buttons above the lines that show / hide the optional columns.
    Expects $toggles: a list of [property, shown, label, icon], where icon is
    one of: text, receipt, hash, note, reason, phone.
--}}
@php
    $icons = [
        'text'    => 'M4 6h16M4 12h16M4 18h10',
        'receipt' => 'M6 3h12v18l-3-2-3 2-3-2-3 2V3zm3 5h6M9 12h6',
        'hash'    => 'M9 3L7 21M17 3l-2 18M4 8h17M3 16h17',
        'note'    => 'M5 4h14v11l-5 5H5V4zm9 16v-5h5M8 9h8M8 12h5',
        'reason'  => 'M21 12a8 8 0 01-8 8H4l2.2-2.6A8 8 0 1121 12zM9 10h7M9 14h4',
        'phone'   => 'M8 3h8a1 1 0 011 1v16a1 1 0 01-1 1H8a1 1 0 01-1-1V4a1 1 0 011-1zm3 15h2',
    ];
@endphp
<div class="rw-columns" role="group" aria-label="Optional columns">
    @foreach ($toggles as $toggle)
        @php
            [$property, $shown, $label, $icon] = $toggle;
            $tip = ($shown ? 'Hide ' : 'Show ') . $label;
        @endphp
        <button type="button" class="rw-icon {{ $shown ? 'on' : '' }}" wire:key="col-{{ $property }}"
                wire:click="$toggle('{{ $property }}')" aria-label="{{ $tip }}" aria-pressed="{{ $shown ? 'true' : 'false' }}" data-tip="{{ $tip }}">
            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icons[$icon] }}"/></svg>
        </button>
    @endforeach
</div>
