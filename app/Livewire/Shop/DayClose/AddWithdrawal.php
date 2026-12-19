<?php

namespace App\Livewire\Shop\DayClose;

use App\Livewire\Shop\DayClose\Concerns\EntersSeveralRows;
use App\Models\DailySession;
use App\Services\DayClose\DailySessionService;
use App\Services\DayClose\OwnerWithdrawalService;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class AddWithdrawal extends Component
{
    use EntersSeveralRows;

    #[Locked]
    public int  $dailySessionId = 0;
    public bool $inDrawer       = false;

    // Optional columns, hidden until asked for. Anything typed is still saved.
    public bool $showReason    = false;
    public bool $showReference = false;

    // The view fills this, with the time, into a line's empty reason when its
    // amount is focused. Saving stamps the server's time on an untouched one,
    // and on a reason left empty while the column is hidden.
    public const DEFAULT_REASON = 'Owner withdrawal';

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
        // autoReason: the default put in the reason, so it alone doesn't count as
        // something the user entered
        return ['method' => 'cash', 'amount' => '', 'momoReference' => '', 'reason' => '', 'autoReason' => ''];
    }

    protected function rowIsComplete(array $row): bool
    {
        return (int) $row['amount'] > 0
            && (! $this->showReason || trim((string) $row['reason']) !== '');
    }

    protected function rowIsFilled(array $row): bool
    {
        $typedReason = $row['reason'] === ($row['autoReason'] ?? '') ? '' : $row['reason'];

        return trim($row['amount'] . $row['momoReference'] . $typedReason) !== '';
    }

    private function defaultReason(): string
    {
        return self::DEFAULT_REASON . ' ' . business_now()->format('d M Y H:i');
    }

    public function saveWithdrawals(): void
    {
        try {
            $this->validateRows([
                'method'        => 'required|in:cash,mobile_money',
                'amount'        => 'required|integer|min:1',
                'momoReference' => 'nullable|string|max:100',
                // Asked for only while the column is on screen
                'reason'        => ($this->showReason ? 'required' : 'nullable') . '|string|max:500',
            ], [
                'amount.required' => 'Enter an amount.',
                'amount.min'      => 'Enter an amount.',
                'reason.required' => 'Give a reason.',
            ]);
        } catch (ValidationException $e) {
            $this->revealColumns($e, ['reason' => 'showReason', 'momoReference' => 'showReference']);

            throw $e;
        }

        $user = auth()->user();

        try {
            $saved = DB::transaction(function () use ($user) {
                $session = DailySession::findOrFail($this->dailySessionId);
                RowLock::fresh($session);

                $summary = app(DailySessionService::class)->computeLiveSummary($session);
                if ($this->overdraws('amount', $summary['expected_cash'], 'cash in the drawer', fn ($row) => $row['method'] === 'cash')
                    || $this->overdraws('amount', $summary['momo_available'], 'MoMo balance', fn ($row) => $row['method'] === 'mobile_money')) {
                    return 0;
                }

                $svc = app(OwnerWithdrawalService::class);
                $defaultReason = $this->defaultReason();
                foreach ($this->rows as $row) {
                    $svc->recordWithdrawal($session, [
                        'amount'         => (int) $row['amount'],
                        'reason'         => in_array(trim($row['reason']), ['', $row['autoReason']], true) ? $defaultReason : trim($row['reason']),
                        'method'         => $row['method'],
                        'momo_reference' => $row['momoReference'] ?: null,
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
    #[On('deposit-updated')]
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
