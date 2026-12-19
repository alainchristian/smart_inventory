<?php

namespace App\Livewire\Shop\DayClose;

use App\Livewire\Shop\DayClose\Concerns\EntersSeveralRows;
use App\Models\DailySession;
use App\Services\DayClose\BankDepositService;
use App\Services\DayClose\DailySessionService;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class AddBankDeposit extends Component
{
    use EntersSeveralRows;

    #[Locked]
    public int  $dailySessionId = 0;
    public bool $inDrawer       = false;

    // Optional columns, hidden until asked for. Anything typed is still saved.
    public bool $showSlip  = false;
    public bool $showNotes = false;

    public function mount(int $dailySessionId): void
    {
        $user    = auth()->user();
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
        return ['source' => 'cash', 'amount' => '', 'bankReference' => '', 'notes' => ''];
    }

    protected function rowIsComplete(array $row): bool
    {
        return (int) $row['amount'] > 0;
    }

    protected function rowIsFilled(array $row): bool
    {
        return trim($row['amount'] . $row['bankReference'] . $row['notes']) !== '';
    }

    public function saveDeposits(): void
    {
        try {
            $this->validateRows([
                'amount'        => 'required|integer|min:1',
                'source'        => 'required|in:cash,mobile_money',
                'bankReference' => 'nullable|string|max:100',
                'notes'         => 'nullable|string|max:500',
            ], [
                'amount.required' => 'Enter an amount.',
                'amount.min'      => 'Enter an amount.',
            ]);
        } catch (ValidationException $e) {
            $this->revealColumns($e, ['bankReference' => 'showSlip', 'notes' => 'showNotes']);

            throw $e;
        }

        $user = auth()->user();

        try {
            $saved = DB::transaction(function () use ($user) {
                $session = DailySession::findOrFail($this->dailySessionId);
                RowLock::fresh($session);

                // Balance check — can only deposit from a channel that has funds
                $summary = app(DailySessionService::class)->computeLiveSummary($session);
                if ($this->overdraws('amount', $summary['expected_cash'], 'cash in the drawer', fn ($row) => $row['source'] === 'cash')
                    || $this->overdraws('amount', $summary['momo_available'], 'MoMo balance', fn ($row) => $row['source'] === 'mobile_money')) {
                    return 0;
                }

                foreach ($this->rows as $row) {
                    app(BankDepositService::class)->recordDeposit($session, [
                        'amount'         => (int) $row['amount'],
                        'source'         => $row['source'],
                        'bank_reference' => $row['bankReference'] ?: null,
                        'notes'          => $row['notes'] ?: null,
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
        $this->dispatch('deposit-added');
        $this->dispatch('notification', ['type' => 'success', 'message' => $saved === 1 ? 'Bank deposit recorded.' : "$saved bank deposits recorded."]);
    }

    #[On('expense-added')]
    #[On('expense-voided')]
    #[On('withdrawal-added')]
    #[On('withdrawal-voided')]
    #[On('deposit-added')]
    #[On('deposit-voided')]
    #[On('deposit-updated')]
    #[On('expense-updated')]
    #[On('withdrawal-updated')]
    #[On('sale-completed')]
    public function refreshBalances(): void
    {
        // Summary is recomputed fresh in render() — this just triggers a re-render.
    }

    public function render()
    {
        $session = DailySession::findOrFail($this->dailySessionId);
        $summary = app(DailySessionService::class)->computeLiveSummary($session);

        return view('livewire.shop.day-close.add-bank-deposit', compact('summary'));
    }
}
