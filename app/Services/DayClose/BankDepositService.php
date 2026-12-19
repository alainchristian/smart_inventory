<?php

namespace App\Services\DayClose;

use App\Models\BankDeposit;
use App\Models\DailySession;
use App\Models\User;
use App\Services\DayClose\Concerns\EditsCashEntries;
use App\Services\DayClose\DailySessionService;

class BankDepositService
{
    use EditsCashEntries;

    /**
     * Record a bank deposit mid-session.
     *
     * @param  array{amount: int, source: string, bank_reference?: string|null, notes?: string|null}  $data
     */
    public function recordDeposit(DailySession $session, array $data, User $user): BankDeposit
    {
        if (! $session->isEditable()) {
            throw new \Exception('Cannot record a bank deposit on a closed session.');
        }

        if (! $user->isShopManager() || $user->location_id !== $session->shop_id) {
            abort(403, 'You can only record deposits for your own shop.');
        }

        $amount = (int) ($data['amount'] ?? 0);

        if ($amount <= 0) {
            throw new \Exception('Deposit amount must be greater than zero.');
        }

        $source = in_array($data['source'] ?? '', ['cash', 'mobile_money'])
            ? $data['source']
            : 'cash';

        // Validate against available balance for the chosen source
        $summary = app(DailySessionService::class)->computeLiveSummary($session);

        if ($source === 'cash') {
            $available = $summary['expected_cash'];
            if ($amount > $available) {
                throw new \Exception(
                    'Deposit of ' . number_format($amount) . ' RWF exceeds available cash balance of ' .
                    number_format($available) . ' RWF.'
                );
            }
        } else {
            $available = $summary['momo_available'];
            if ($amount > $available) {
                throw new \Exception(
                    'Deposit of ' . number_format($amount) . ' RWF exceeds available Mobile Money balance of ' .
                    number_format($available) . ' RWF.'
                );
            }
        }

        return BankDeposit::create([
            'daily_session_id' => $session->id,
            'shop_id'          => $session->shop_id,
            'amount'           => $amount,
            'source'           => $source,
            'bank_reference'   => $data['bank_reference'] ?? null,
            'notes'            => $data['notes'] ?? null,
            'deposited_by'     => $user->id,
            'deposited_at'     => now(),
        ]);
    }

    /**
     * Void a bank deposit (soft-delete).
     */
    public function voidDeposit(BankDeposit $deposit, User $user): void
    {
        if (! $deposit->dailySession->isEditable()) {
            throw new \Exception('Cannot void a bank deposit from a closed session.');
        }

        if (! $user->isShopManager() || $user->location_id !== $deposit->shop_id) {
            abort(403, 'You can only void deposits for your own shop.');
        }

        $deposit->delete();
    }

    /**
     * @param  array{amount: int, source: string, bank_reference?: string|null, notes?: string|null}  $data
     */
    public function updateDeposit(BankDeposit $deposit, array $data, User $user): BankDeposit
    {
        if (! $user->isShopManager() || $user->location_id !== $deposit->shop_id) {
            abort(403, 'You can only edit deposits for your own shop.');
        }

        $amount = (int) ($data['amount'] ?? 0);
        $source = $data['source'] ?? '';

        if ($amount <= 0) {
            throw new \Exception('Deposit amount must be greater than zero.');
        }

        if (! in_array($source, ['cash', 'mobile_money'])) {
            throw new \Exception('Invalid deposit source.');
        }

        return $this->changeLocked($deposit, function ($session) use ($deposit, $data, $user, $amount, $source) {
            $old = (int) $deposit->amount;
            $this->assertCovered($session, $source, $amount, $deposit->source ?? 'cash', $old);

            $deposit->update([
                'amount'         => $amount,
                'source'         => $source,
                'bank_reference' => ($data['bank_reference'] ?? null) ?: null,
                'notes'          => ($data['notes'] ?? null) ?: null,
            ]);

            $this->tellOwnersAmountChanged($deposit, 'Bank deposit', $session, $old, $amount, $user);

            return $deposit->fresh();
        });
    }
}
