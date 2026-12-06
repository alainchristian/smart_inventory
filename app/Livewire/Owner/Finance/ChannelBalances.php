<?php

namespace App\Livewire\Owner\Finance;

use App\Models\ChannelBalanceEntry;
use App\Models\Shop;
use App\Services\AuditLogger;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * MoMo and bank balances the shop can't see for itself. The owner records a
 * real balance (read from the app / statement) or money taken out directly;
 * the Daily Report's "Where the money is" then carries the balance forward
 * and shows any gap as "not explained" until it is accounted for.
 */
class ChannelBalances extends Component
{
    public ?int $shopId = null;
    public string $channel = 'momo';
    public string $kind = 'count';
    public string $entryDate = '';
    public string $amount = '';
    public string $note = '';
    public ?int $confirmRemoveId = null;
    public string $removeReason = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isSuperUser(), 403);
        $this->entryDate = business_today()->toDateString();
        $this->shopId = Shop::orderBy('name')->value('id');
    }

    #[Computed]
    public function shops()
    {
        return Shop::orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function entries()
    {
        return ChannelBalanceEntry::with(['shop:id,name', 'recorder:id,name'])
            ->orderByDesc('entry_date')->orderByDesc('id')->limit(60)->get();
    }

    /** Last confirmed balance per shop and channel. */
    #[Computed]
    public function lastCounts(): array
    {
        $out = [];
        ChannelBalanceEntry::where('kind', 'count')->orderBy('entry_date')->orderBy('id')->get()
            ->each(function ($e) use (&$out) {
                $out[$e->shop_id][$e->channel] = ['amount' => $e->amount, 'date' => $e->entry_date->toDateString()];
            });

        return $out;
    }

    public function updatedKind(): void
    {
        $this->resetErrorBag('amount');
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->isSuperUser(), 403);

        $this->validate([
            'shopId'    => 'required|exists:shops,id',
            'channel'   => 'required|in:momo,bank',
            'kind'      => 'required|in:count,owner_withdrawal,adjustment',
            'entryDate' => 'required|date_format:Y-m-d|before_or_equal:' . business_today()->toDateString(),
            'amount'    => 'required|integer|not_in:0',
            'note'      => 'nullable|string|max:500',
        ], [
            'entryDate.before_or_equal' => 'The date can’t be in the future.',
            'amount.not_in'             => 'Enter an amount.',
        ]);

        $amount = (int) $this->amount;
        if ($this->kind !== 'adjustment' && $amount < 0) {
            $this->addError('amount', $this->kind === 'count' ? 'A balance can’t be negative.' : 'Enter the amount as a positive number.');
            return;
        }

        $entry = ChannelBalanceEntry::create([
            'shop_id' => $this->shopId, 'channel' => $this->channel, 'kind' => $this->kind,
            'entry_date' => $this->entryDate, 'amount' => $amount,
            'note' => trim($this->note) ?: null, 'recorded_by' => auth()->id(),
        ]);

        AuditLogger::log([
            'action'            => 'channel_balance_recorded',
            'module'            => 'finance',
            'entity_type'       => 'ChannelBalanceEntry',
            'entity_id'         => $entry->id,
            'entity_identifier' => ChannelBalanceEntry::KINDS[$this->kind] . ' · ' . ChannelBalanceEntry::CHANNELS[$this->channel],
            'details'           => ['shop_id' => $this->shopId, 'channel' => $this->channel, 'kind' => $this->kind, 'entry_date' => $this->entryDate, 'amount' => $amount, 'note' => $entry->note],
        ]);

        $this->reset('amount', 'note');
        $this->dispatch('notification', ['type' => 'success', 'message' => 'Saved. The Daily Report now uses it.']);
    }

    public function askRemove(int $id): void
    {
        $this->confirmRemoveId = $id;
        $this->removeReason = '';
        $this->resetErrorBag('removeReason');
    }

    public function cancelRemove(): void
    {
        $this->confirmRemoveId = null;
    }

    public function remove(): void
    {
        abort_unless(auth()->user()?->isSuperUser(), 403);
        $this->validate(['removeReason' => 'required|string|min:5|max:300'], ['removeReason.required' => 'Say why you are removing it.', 'removeReason.min' => 'Say why you are removing it.']);

        $entry = ChannelBalanceEntry::findOrFail($this->confirmRemoveId);
        $entry->delete();

        AuditLogger::log([
            'action'            => 'channel_balance_removed',
            'module'            => 'finance',
            'entity_type'       => 'ChannelBalanceEntry',
            'entity_id'         => $entry->id,
            'entity_identifier' => ChannelBalanceEntry::KINDS[$entry->kind] . ' · ' . ChannelBalanceEntry::CHANNELS[$entry->channel],
            'details'           => ['shop_id' => $entry->shop_id, 'amount' => $entry->amount, 'entry_date' => $entry->entry_date->toDateString(), 'reason' => $this->removeReason],
        ]);

        $this->confirmRemoveId = null;
        $this->dispatch('notification', ['type' => 'success', 'message' => 'Entry removed.']);
    }

    public function render()
    {
        return view('livewire.owner.finance.channel-balances');
    }
}
