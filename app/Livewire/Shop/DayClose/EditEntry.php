<?php

namespace App\Livewire\Shop\DayClose;

use App\Models\BankDeposit;
use App\Models\DailySession;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\OwnerWithdrawal;
use App\Services\DayClose\BankDepositService;
use App\Services\DayClose\ExpenseService;
use App\Services\DayClose\OwnerWithdrawalService;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Drawer to change one expense, withdrawal or bank deposit of an open day.
 * Opened with $dispatch('dc-edit', { type, id }). The rules (who, balances,
 * telling the owner) live in the three services.
 */
class EditEntry extends Component
{
    private const MODELS = ['expense' => Expense::class, 'withdrawal' => OwnerWithdrawal::class, 'deposit' => BankDeposit::class];

    #[Locked]
    public int $dailySessionId = 0;
    #[Locked]
    public string $type = '';
    #[Locked]
    public ?int $entryId = null;
    #[Locked]
    public bool $fromRequest = false;

    public string $amount = '';
    public string $channel = 'cash';   // payment method / source
    public int $categoryId = 0;
    public string $text = '';          // expense description, withdrawal reason, deposit notes
    public string $reference = '';

    public function mount(int $dailySessionId): void
    {
        $this->dailySessionId = $dailySessionId;
    }

    #[On('dc-edit')]
    public function open(string $type, int $id): void
    {
        if (! isset(self::MODELS[$type])) {
            return;
        }

        $entry = $this->find($type, $id);
        if (! $entry || ($type === 'expense' && $entry->is_system_generated)) {
            return;
        }

        $this->resetErrorBag();
        $this->type        = $type;
        $this->entryId     = $entry->id;
        $this->amount      = (string) $entry->amount;
        $this->categoryId  = (int) ($entry->expense_category_id ?? 0);
        $this->fromRequest = $type === 'expense' && (bool) $entry->expense_request_id;

        [$this->channel, $this->text, $this->reference] = match ($type) {
            'expense'    => [$entry->payment_method, (string) $entry->description, (string) $entry->receipt_reference],
            'withdrawal' => [$entry->method, (string) $entry->reason, (string) $entry->momo_reference],
            'deposit'    => [$entry->source ?? 'cash', (string) $entry->notes, (string) $entry->bank_reference],
        };
    }

    public function close(): void
    {
        $this->entryId = null;
        $this->type = '';
        $this->resetErrorBag();
    }

    /** Only entries of this register, and only for its shop's people. */
    private function find(string $type, int $id)
    {
        $user    = auth()->user();
        $session = DailySession::find($this->dailySessionId);

        if (! $session || (! $user->isOwner() && (! $user->isShopManager() || $user->location_id !== $session->shop_id))) {
            return null;
        }

        return self::MODELS[$type]::where('daily_session_id', $session->id)->find($id);
    }

    public function save(): void
    {
        $entry = $this->entryId ? $this->find($this->type, $this->entryId) : null;
        if (! $entry) {
            $this->close();
            $this->dispatch('notification', ['type' => 'error', 'message' => 'That entry no longer exists.']);

            return;
        }

        $this->validate([
            'amount'     => 'required|integer|min:1',
            'text'       => ($this->type === 'deposit' ? 'nullable' : 'required') . '|string|max:500',
            'reference'  => 'nullable|string|max:100',
            'categoryId' => $this->type === 'expense' ? 'required|integer|min:1' : 'nullable',
        ], [
            'amount.required' => 'Enter an amount.',
            'amount.min'      => 'Enter an amount.',
            'text.required'   => $this->type === 'expense' ? 'Say what this was for.' : 'Give a reason.',
            'categoryId.min'  => 'Choose a category.',
        ]);

        $user = auth()->user();

        try {
            match ($this->type) {
                'expense' => app(ExpenseService::class)->updateExpense($entry, [
                    'expense_category_id' => $this->categoryId,
                    'amount'              => (int) $this->amount,
                    'description'         => $this->text,
                    'payment_method'      => $this->channel,
                    'receipt_reference'   => $this->reference,
                ], $user),
                'withdrawal' => app(OwnerWithdrawalService::class)->updateWithdrawal($entry, [
                    'amount'         => (int) $this->amount,
                    'reason'         => $this->text,
                    'method'         => $this->channel,
                    'momo_reference' => $this->reference ?: null,
                ], $user),
                'deposit' => app(BankDepositService::class)->updateDeposit($entry, [
                    'amount'         => (int) $this->amount,
                    'source'         => $this->channel,
                    'bank_reference' => $this->reference,
                    'notes'          => $this->text,
                ], $user),
            };
        } catch (\Exception $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }

        $event = $this->type . '-updated';
        $this->close();
        $this->dispatch($event);
        $this->dispatch('notification', ['type' => 'success', 'message' => 'Changes saved.']);
    }

    public function render()
    {
        $categories = collect();
        if ($this->type === 'expense') {
            $categories = ExpenseCategory::userSelectable()->forLocation('shop')->get();
            // Keep the entry's own category selectable even if it's no longer offered
            if (! $categories->contains('id', $this->categoryId)) {
                $categories = $categories->concat(ExpenseCategory::whereKey($this->categoryId)->get());
            }
        }

        return view('livewire.shop.day-close.edit-entry', compact('categories'));
    }
}
