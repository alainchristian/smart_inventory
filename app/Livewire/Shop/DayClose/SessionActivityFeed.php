<?php

namespace App\Livewire\Shop\DayClose;

use App\Models\BankDeposit;
use App\Models\CreditRepayment;
use App\Models\DailySession;
use App\Models\Expense;
use App\Models\OwnerWithdrawal;
use App\Models\ReturnModel;
use App\Models\Sale;
use App\Services\DayClose\BankDepositService;
use App\Services\DayClose\DailySessionService;
use App\Services\DayClose\ExpenseService;
use App\Services\DayClose\OwnerWithdrawalService;
use Livewire\Attributes\On;
use Livewire\Component;

class SessionActivityFeed extends Component
{
    public int $dailySessionId = 0;

    public function mount(int $dailySessionId): void
    {
        $this->dailySessionId = $dailySessionId;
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
    #[On('repayment-recorded')]
    public function refresh(): void
    {
        // Re-render loads fresh data from render()
    }

    public function voidExpense(int $expenseId): void
    {
        $expense = Expense::where('id', $expenseId)
            ->where('daily_session_id', $this->dailySessionId)
            ->firstOrFail();

        try {
            app(ExpenseService::class)->voidExpense($expense, auth()->user());
            $this->dispatch('expense-voided');
        } catch (\Exception $e) {
            $this->dispatch('notification', ['type' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function voidWithdrawal(int $withdrawalId): void
    {
        $withdrawal = OwnerWithdrawal::where('id', $withdrawalId)
            ->where('daily_session_id', $this->dailySessionId)
            ->firstOrFail();

        try {
            app(OwnerWithdrawalService::class)->voidWithdrawal($withdrawal, auth()->user());
            $this->dispatch('withdrawal-voided');
        } catch (\Exception $e) {
            $this->dispatch('notification', ['type' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function voidDeposit(int $depositId): void
    {
        $deposit = BankDeposit::where('id', $depositId)
            ->where('daily_session_id', $this->dailySessionId)
            ->firstOrFail();

        try {
            app(BankDepositService::class)->voidDeposit($deposit, auth()->user());
            $this->dispatch('deposit-voided');
        } catch (\Exception $e) {
            $this->dispatch('notification', ['type' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function render()
    {
        $session = DailySession::findOrFail($this->dailySessionId);
        $service = app(DailySessionService::class);
        // The same Kigali day the cards above count, not the UTC date
        $range   = $service->businessDayRangeUtc($session->session_date->toDateString());
        $shopId  = $session->shop_id;
        $isOpen  = $session->isOpen();

        // Build unified activity list
        $activities = collect();

        // Sales — match service: exclude both voided_at and deleted_at
        Sale::whereNull('voided_at')
            ->whereNull('deleted_at')
            ->where('shop_id', $shopId)
            ->whereBetween('sale_date', $range)
            ->with('customer')
            ->get()
            ->each(function ($sale) use (&$activities) {
                $activities->push([
                    'type'             => 'sale',
                    'time'             => $sale->sale_date,
                    'label'            => $sale->sale_number . ($sale->customer ? ' — ' . $sale->customer->name : ''),
                    'amount'           => $sale->total,
                    'id'               => $sale->id,
                    'voidable'         => false,
                    'system'           => false,
                    'fulfillment_type' => $sale->fulfillment_type,
                ]);
            });

        // Returns
        ReturnModel::where('shop_id', $shopId)
            ->whereBetween('processed_at', $range)
            ->whereNull('deleted_at')
            ->get()
            ->each(function ($ret) use (&$activities) {
                $activities->push([
                    'type'      => 'return',
                    'time'      => $ret->processed_at,
                    'label'     => 'Return' . match (true) {
                        (bool) $ret->is_short => ' (short box)',
                        (bool) $ret->is_wrong_item => ' (wrong item)',
                        (bool) $ret->is_exchange => ' (exchange)',
                        $ret->refund_method === 'credit_balance' => ' (taken off debt)',
                        default => '',
                    },
                    'amount'    => $ret->refund_amount,
                    'id'        => $ret->id,
                    'voidable'  => false,
                    'system'    => false,
                ]);
            });

        // Expenses
        Expense::with('category')
            ->where('daily_session_id', $this->dailySessionId)
            ->whereNull('deleted_at')
            ->get()
            ->each(function ($expense) use (&$activities, $isOpen) {
                $activities->push([
                    'type'      => 'expense',
                    'time'      => $expense->recorded_at,
                    'label'     => $expense->is_system_generated ? 'Auto: Cash Shortage' : ($expense->category->name ?? 'Expense'),
                    'amount'    => $expense->amount,
                    'id'        => $expense->id,
                    'voidable'  => $isOpen && ! $expense->is_system_generated,
                    'system'    => $expense->is_system_generated,
                ]);
            });

        // Owner withdrawals
        OwnerWithdrawal::where('daily_session_id', $this->dailySessionId)
            ->whereNull('deleted_at')
            ->get()
            ->each(function ($withdrawal) use (&$activities, $isOpen) {
                $activities->push([
                    'type'      => 'withdrawal',
                    'time'      => $withdrawal->recorded_at,
                    'label'     => 'Owner Withdrawal',
                    'amount'    => $withdrawal->amount,
                    'id'        => $withdrawal->id,
                    'voidable'  => $isOpen,
                    'system'    => false,
                ]);
            });

        // Credit repayments — match service: query by shop + date (not session_id, which may be null on older rows).
        // A multi-channel repayment writes one row per channel, all sharing the
        // same repayment_date — group them back into a single feed entry.
        CreditRepayment::where('shop_id', $shopId)
            ->whereBetween('repayment_date', $range)
            ->with('customer')
            ->get()
            ->groupBy(fn ($r) => $r->customer_id . '|' . $r->repayment_date)
            ->each(function ($rows) use (&$activities) {
                $first = $rows->first();
                $activities->push([
                    'type'     => 'repayment',
                    'time'     => $first->repayment_date ?? $first->created_at,
                    'label'    => 'Repayment' . ($first->customer ? ' — ' . $first->customer->name : ''),
                    'amount'   => $rows->sum('amount'),
                    'id'       => $first->id,
                    'voidable' => false,
                    'system'   => false,
                ]);
            });

        // Bank deposits
        BankDeposit::where('daily_session_id', $this->dailySessionId)
            ->whereNull('deleted_at')
            ->get()
            ->each(function ($deposit) use (&$activities, $isOpen) {
                $label = 'Bank Deposit';
                if ($deposit->bank_reference) {
                    $label .= ' — ' . $deposit->bank_reference;
                }
                $activities->push([
                    'type'      => 'bank_deposit',
                    'time'      => $deposit->deposited_at,
                    'label'     => $label,
                    'amount'    => $deposit->amount,
                    'id'        => $deposit->id,
                    'voidable'  => $isOpen,
                    'system'    => false,
                ]);
            });

        $activities = $activities->sortByDesc('time')->values();

        $flows = $service->moneyFlows($service->computeLiveSummary($session));

        // Opening and "balance now" for the cash drawer, from the same trail as the Daily Report,
        // so the two never disagree. Null when the period is too long to rebuild.
        $balances = null;
        $date  = \Carbon\Carbon::parse($session->session_date)->toDateString();
        $trail = app(\App\Services\DayClose\MoneyTrailService::class);
        $built = $trail->build((int) $session->shop_id, $date, $date);   // shop view: cash only carries a balance
        if (! $built['too_long'] && isset($built['shops'][$session->shop_id])) {
            $balances = ['rows' => collect($trail->rows($built['shops'][$session->shop_id]))->keyBy('label')->all()];
        }

        return view('livewire.shop.day-close.session-activity-feed', compact('activities', 'isOpen', 'flows', 'balances'));
    }
}
