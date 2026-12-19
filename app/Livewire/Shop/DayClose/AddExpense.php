<?php

namespace App\Livewire\Shop\DayClose;

use App\Livewire\Shop\DayClose\Concerns\EntersSeveralRows;
use App\Models\DailySession;
use App\Models\ExpenseCategory;
use App\Services\DayClose\DailySessionService;
use App\Services\DayClose\ExpenseService;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class AddExpense extends Component
{
    use EntersSeveralRows;

    #[Locked]
    public int $dailySessionId = 0;
    public bool $inDrawer = false;

    // Optional columns, hidden until asked for. A hidden description still holds
    // the category name, and anything typed before hiding is still saved.
    public bool $showDescription = false;
    public bool $showReceipt = false;

    public function mount(int $dailySessionId): void
    {
        $user = auth()->user();
        $session = DailySession::findOrFail($dailySessionId);

        if (! $user->isOwner() && ($session->shop_id !== $user->location_id || ! $session->isEditable())) {
            abort(403);
        }
        if (! $session->isEditable()) {
            abort(403);
        }

        $this->dailySessionId = $dailySessionId;
        $this->resetRows();
    }

    protected function blankRow(): array
    {
        // autoDescription: category name last copied into the description, so a
        // category change can swap it without wiping what was typed after it.
        return [
            'categoryId' => '0', 'amount' => '', 'description' => '',
            'paymentMethod' => 'cash', 'receiptReference' => '', 'autoDescription' => '',
        ];
    }

    protected function rowIsComplete(array $row): bool
    {
        return (int) $row['categoryId'] > 0 && (int) $row['amount'] > 0
            && (! $this->showDescription || trim((string) $row['description']) !== '');
    }

    protected function rowIsFilled(array $row): bool
    {
        return (int) $row['categoryId'] > 0 || $row['amount'] !== ''
            || trim($row['description']) !== '' || trim($row['receiptReference']) !== '';
    }

    public function updatedRows($value, ?string $path = null): void
    {
        [$key, $field] = array_pad(explode('.', (string) $path, 2), 2, null);
        if ($field !== 'categoryId' || ! isset($this->rows[$key])) {
            return;
        }

        $name = (string) ExpenseCategory::whereKey((int) $value)->value('name');
        $old  = (string) $this->rows[$key]['autoDescription'];
        $desc = (string) $this->rows[$key]['description'];

        if (trim($desc) === '' || $desc === $old) {
            $this->rows[$key]['description'] = $name;
        } elseif ($old !== '' && str_starts_with($desc, $old)) {
            $this->rows[$key]['description'] = $name . substr($desc, strlen($old));
        }

        $this->rows[$key]['autoDescription'] = $name;
    }

    public function saveExpenses(): void
    {
        try {
            $this->validateRows([
                'categoryId'    => 'required|integer|min:1',
                'amount'        => 'required|integer|min:1',
                'description'   => 'required|string|max:500',
                'paymentMethod' => 'required|in:cash,mobile_money,bank_transfer,other',
            ], [
                'categoryId.min'       => 'Choose a category.',
                'amount.required'      => 'Enter an amount.',
                'amount.min'           => 'Enter an amount.',
                'description.required' => 'Say what this was for.',
            ]);
        } catch (ValidationException $e) {
            $this->revealBadDescription(array_keys($e->errors()));

            throw $e;
        }

        $user = auth()->user();

        try {
            // All or nothing, with the register locked so a second device can't
            // spend the same money in between.
            $saved = DB::transaction(function () use ($user) {
                $session = DailySession::findOrFail($this->dailySessionId);
                RowLock::fresh($session);

                // Balance check — cannot spend more than available in each channel
                $summary = app(DailySessionService::class)->computeLiveSummary($session);
                $channels = [
                    'cash'          => ['expected_cash', 'cash in the drawer'],
                    'mobile_money'  => ['momo_available', 'MoMo balance'],
                    'bank_transfer' => ['bank_available', 'bank balance'],
                ];
                foreach ($channels as $method => $channel) {
                    [$balance, $label] = $channel;
                    if ($this->overdraws('amount', $summary[$balance], $label, fn ($row) => $row['paymentMethod'] === $method)) {
                        return 0;
                    }
                }

                foreach ($this->rows as $row) {
                    app(ExpenseService::class)->addExpense($session, [
                        'expense_category_id' => (int) $row['categoryId'],
                        'amount'              => (int) $row['amount'],
                        'description'         => $row['description'],
                        'payment_method'      => $row['paymentMethod'],
                        'receipt_reference'   => $row['receiptReference'],
                    ], $user);
                }

                return count($this->rows);
            });
        } catch (\Exception $e) {
            $this->dispatch('notification', ['type' => 'error', 'message' => $e->getMessage()]);

            return;
        }

        if ($saved === 0) {
            return;
        }

        $this->resetRows();
        $this->dispatch('expense-added');
        $this->dispatch('notification', ['type' => 'success', 'message' => $saved === 1 ? 'Expense recorded.' : "$saved expenses recorded."]);
    }

    // Open the description column when it is the thing to fix. A row with no
    // category yet doesn't count: choosing one fills its description.
    private function revealBadDescription(array $errorKeys): void
    {
        foreach (array_keys($this->rows) as $key) {
            if (in_array("rows.$key.description", $errorKeys, true) && ! in_array("rows.$key.categoryId", $errorKeys, true)) {
                $this->showDescription = true;
            }
        }
    }

    #[On('expense-added')]
    #[On('expense-voided')]
    #[On('expense-updated')]
    #[On('withdrawal-added')]
    #[On('withdrawal-voided')]
    #[On('withdrawal-updated')]
    #[On('deposit-added')]
    #[On('deposit-voided')]
    #[On('deposit-updated')]
    #[On('sale-completed')]
    public function refreshBalances(): void
    {
        // Available balances are recomputed in render()
    }

    public function render()
    {
        $categories = ExpenseCategory::userSelectable()->forLocation('shop')->get();

        $session = DailySession::findOrFail($this->dailySessionId);
        $summary = app(DailySessionService::class)->computeLiveSummary($session);

        return view('livewire.shop.day-close.add-expense', compact('categories', 'summary'));
    }
}
