{{--
    The end of a line: × to remove it, and on the current (last) line + for a new
    one, usable once every line is filled in. Two fixed slots keep × aligned.
    Expects $key, $label, $count, $last (bool), $canAdd (bool).
--}}
@php
    $addTitle = $canAdd ? 'New line' : ($count >= $this::MAX_ROWS ? 'That is the most for one save' : 'Fill in this line first');
@endphp
<div class="rw-xcell">
    <span class="rw-slot">
        @if ($count > 1)
            <button type="button" class="rw-x" wire:click="removeRow('{{ $key }}')" aria-label="Remove {{ $label }}" title="Remove">
                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        @endif
    </span>
    <span class="rw-slot">
        @if ($last)
            <button type="button" class="rw-new" wire:click="addRow" wire:loading.attr="disabled" wire:target="addRow"
                    aria-label="New line" title="{{ $addTitle }}" @disabled(! $canAdd)>
                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
            </button>
        @endif
    </span>
</div>
