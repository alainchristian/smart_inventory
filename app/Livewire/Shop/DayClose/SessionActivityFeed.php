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

    /**
     * Today's money by where it is. Credit sales are not money yet, and a bank
     * deposit only moves money, so it nets to zero across the columns. Cash net
     * + opening balance is the cash in drawer; MoMo and bank nets are the
     * available balances.
     */
    private function moneyFlows(array $s): array
    {
        // Expenses paid some other way belong to no drawer or account
        $otherExpenses = $s['total_expenses'] - $s['total_expenses_cash'] - $s['total_expenses_momo'] - $s['total_expenses_bank'];

        $in = [
            'cash'  => $s['total_sales_cash'] + $s['total_repayments_cash'],
            'momo'  => $s['total_sales_momo'] + $s['total_repayments_momo'],
            'bank'  => $s['total_sales_card'] + $s['total_sales_bank_transfer'] + $s['total_repayments_bank'],
            'other' => $s['total_sales_other'],
        ];
        $out = [
            'cash'  => $s['total_refunds_cash'] + $s['total_expenses_cash'] + $s['total_withdrawals_cash'],
            'momo'  => $s['total_refunds_momo'] + $s['total_expenses_momo'] + $s['total_withdrawals_momo'],
            'bank'  => $s['total_refunds_bank'] + $s['total_expenses_bank'],
            'other' => $otherExpenses,
        ];
        $moved = [
            'cash'  => -$s['cash_deposits'],
            'momo'  => -$s['momo_deposits'],
            'bank'  => $s['total_bank_deposits'],
            'other' => 0,
        ];

        $columns = ['cash' => 'Cash', 'momo' => 'MoMo', 'bank' => 'Bank / card'];
        if ($in['other'] || $out['other']) {
            $columns['other'] = 'Other';
        }

        $net = [];
        foreach (array_keys($in) as $key) {
            $net[$key] = $in[$key] - $out[$key] + $moved[$key];
        }

        return [
            'columns' => $columns,
            'rows'    => [
                'Money in'      => $in,
                'Money out'     => array_map(fn ($v) => -$v, $out),
                'Moved to bank' => $moved,
            ],
            'net'     => $net,
            'credit'  => $s['total_sales_credit'],
        ];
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

        $flows = $this->moneyFlows($service->computeLiveSummary($session));

        return view('livewire.shop.day-close.session-activity-feed', compact('activities', 'isOpen', 'flows'));
    }
}
