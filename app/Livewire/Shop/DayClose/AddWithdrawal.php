<?php

namespace App\Livewire\Shop\DayClose;

use App\Livewire\Shop\DayClose\Concerns\EntersSeveralRows;
use App\Models\DailySession;
use App\Services\DayClose\DailySessionService;
use App\Services\DayClose\OwnerWithdrawalService;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class AddWithdrawal extends Component
{
    use EntersSeveralRows;

    #[Locked]
    public int  $dailySessionId = 0;
    public bool $inDrawer       = false;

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
        return ['cashAmount' => '', 'momoAmount' => '', 'momoReference' => '', 'reason' => ''];
    }

    protected function rowIsFilled(array $row): bool
    {
        return implode('', array_map('trim', $row)) !== '';
    }

    public function saveWithdrawals(): void
    {
        $this->validateRows([
            'cashAmount'    => 'nullable|integer|min:0',
            'momoAmount'    => 'nullable|integer|min:0',
            'momoReference' => 'nullable|string|max:100',
            'reason'        => 'required|string|max:500',
        ], [
            'reason.required' => 'Give a reason.',
        ]);

        foreach ($this->rows as $key => $row) {
            if ((int) $row['cashAmount'] === 0 && (int) $row['momoAmount'] === 0) {
                $this->addError("rows.$key.cashAmount", 'Enter at least one amount (cash or MoMo).');
                $this->dispatch('rows-invalid');

                return;
            }
        }

        $user = auth()->user();

        try {
            $saved = DB::transaction(function () use ($user) {
                $session = DailySession::findOrFail($this->dailySessionId);
                RowLock::fresh($session);

                $summary = app(DailySessionService::class)->computeLiveSummary($session);
                if ($this->overdraws('cashAmount', $summary['expected_cash'], 'cash in the drawer')
                    || $this->overdraws('momoAmount', $summary['momo_available'], 'MoMo balance')) {
                    return 0;
                }

                $svc = app(OwnerWithdrawalService::class);
                foreach ($this->rows as $row) {
                    if ((int) $row['cashAmount'] > 0) {
                        $svc->recordWithdrawal($session, [
                            'amount' => (int) $row['cashAmount'],
                            'reason' => $row['reason'],
                            'method' => 'cash',
                        ], $user);
                    }

                    if ((int) $row['momoAmount'] > 0) {
                        $svc->recordWithdrawal($session, [
                            'amount'         => (int) $row['momoAmount'],
                            'reason'         => $row['reason'],
                            'method'         => 'mobile_money',
                            'momo_reference' => $row['momoReference'] ?: null,
                        ], $user);
                    }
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
        $this->dispatch('withdrawal-added');
        $this->dispatch('notification', ['type' => 'success', 'message' => $saved === 1 ? 'Withdrawal recorded.' : "$saved withdrawals recorded."]);
    }

    #[On('expense-added')]
    #[On('expense-voided')]
    #[On('expense-updated')]
    #[On('withdrawal-added')]
    #[On('withdrawal-voided')]
    #[On('withdrawal-updated')]
    #[On('deposit-added')]
    #[On('deposit-voided')]
    #[On('sale-completed')]
    public function refreshBalances(): void
    {
        // Available balances are recomputed in render()
    }

    public function render()
    {
        $session = DailySession::findOrFail($this->dailySessionId);
        $summary = app(DailySessionService::class)->computeLiveSummary($session);

        return view('livewire.shop.day-close.add-withdrawal', compact('summary'));
    }
}
