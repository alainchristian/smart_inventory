<?php

namespace App\Livewire\Shop\DayClose;

use App\Models\DailySession;
use App\Services\DayClose\DailySessionService;
use App\Services\SettingsService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class CloseWizard extends Component
{
    public int $dailySessionId = 0;
    public int $currentStep = 1;
    public array $summary = [];

    // Step 3 inputs
    public string $actualCashCounted = '';

    // Step 4 inputs — disposition
    public string $cashToOwnerMomo   = '';
    public string $ownerMomoReference = '';
    public int    $cashRetained       = 0;  // auto-computed, never user-input
    public string $notes              = '';

    // Payment channel settings
    public bool $settingAllowCard         = false;
    public bool $settingAllowBankTransfer = false;

    // Step 4 — non-cash channel settlements
    public ?int   $momoSettled              = null;
    public string $momoSettledRef           = '';
    public ?int   $cardSettled              = null;
    public string $cardSettledRef           = '';
    public ?int   $otherSettled             = null;
    public string $otherSettledRef          = '';
    public ?int   $bankTransferSettled      = null;
    public string $bankTransferSettledRef   = '';

    /** What the MoMo phone shows now (optional). Becomes the shop's real MoMo balance for this day. */
    public string $momoBalance = '';

    // Computed
    public int $cashVariance = 0;

    // Final confirmation modal
    public bool $showConfirm = false;

    /** Came from "Close {date} first" while opening today: go back to opening after the close. */
    #[Locked]
    public bool $thenOpen = false;

    /** Where to go once today is open (the page that asked for the register). */
    #[Locked]
    public string $returnTo = '';

    public function mount(?int $dailySessionId = null): void
    {
        $user = auth()->user();
        $this->thenOpen = request()->query('then') === 'open';
        $this->returnTo = safe_return_path(request()->query('return')) ?? '';

        if ($dailySessionId) {
            $session = DailySession::findOrFail($dailySessionId);
        } else {
            if (! $user->isShopManager()) {
                session()->flash('error', 'Please select a specific session to close.');
                $this->redirect(route('shop.day-close.index'));
                return;
            }

            $session = DailySession::forShop($user->location_id)
                ->forDate(business_today()->toDateString())
                ->first();

            if (! $session) {
                session()->flash('error', 'No open session found for today. Please open the day first.');
                $this->redirect(route('shop.day-close.index'));
                return;
            }
        }

        if (! $session->isEditable()) {
            session()->flash('error', 'This session is already closed or locked.');
            $this->redirect(route('shop.day-close.index'));
            return;
        }

        if (! $user->isOwner() && $user->location_id !== $session->shop_id) {
            abort(403);
        }

        $this->dailySessionId = $session->id;
        $this->summary        = app(DailySessionService::class)->computeLiveSummary($session);

        $svc = app(SettingsService::class);
        $this->settingAllowCard         = $svc->allowCardPayment();
        $this->settingAllowBankTransfer = $svc->allowBankTransferPayment();

        // Pre-fill non-cash settlements from live summary (intentionally pre-filled)
        foreach ($this->expectedSettlements() as $field => $expected) {
            $this->{$field} = $expected;
        }
    }

    /** What each settlement field should hold, by field name. */
    private function expectedSettlements(): array
    {
        $c = app(DailySessionService::class)->settlement($this->summary);

        return [
            'momoSettled'         => $c['momo']['expected'],
            'cardSettled'         => $c['card']['expected'],
            'bankTransferSettled' => $c['bank_transfer']['expected'],
            'otherSettled'        => $c['other']['expected'],
        ];
    }

    public function nextStep(): void
    {
        if ($this->currentStep === 3) {
            $this->validate(['actualCashCounted' => 'required|numeric|min:0']);
            $this->cashVariance = (int) $this->actualCashCounted - ($this->summary['expected_cash'] ?? 0);
        }

        if ($this->currentStep === 4) {
            if ((int) $this->cashToOwnerMomo > (int) $this->actualCashCounted) {
                $this->addError('cashToOwnerMomo', 'MoMo transfer cannot exceed actual cash counted.');
                return;
            }
        }

        if ($this->currentStep < 4) {
            $this->currentStep++;
        }
    }

    public function prevStep(): void
    {
        if ($this->currentStep > 1) {
            $this->currentStep--;
        }
    }

    /** Jump back to an already-completed step from the stepper. */
    public function goToStep(int $step): void
    {
        if ($step >= 1 && $step < $this->currentStep) {
            $this->currentStep = $step;
        }
    }

    public function openConfirm(): void
    {
        if ($this->currentStep !== 4 || ! $this->validateDisposition()) {
            return;
        }

        $this->showConfirm = true;
    }

    /**
     * MoMo on the phone if nothing more were passed on: the real balance carried
     * from before plus today's flows. Null anchor = no real balance recorded yet.
     */
    #[Computed]
    public function momoCarried(): array
    {
        $session = DailySession::find($this->dailySessionId);
        if (! $session) {
            return ['anchored' => false, 'closing' => 0, 'tracked' => false];
        }
        $date  = \Carbon\Carbon::parse($session->session_date)->toDateString();
        $trail = app(\App\Services\DayClose\MoneyTrailService::class)->build((int) $session->shop_id, $date, $date);
        $momo  = $trail['shops'][$session->shop_id]['channels']['momo'] ?? null;

        return [
            'anchored' => (bool) ($momo['anchored'] ?? false),
            'closing'  => (int) ($momo['closing'] ?? 0),
            'tracked'  => \App\Models\ChannelBalanceEntry::where('shop_id', $session->shop_id)->where('channel', 'momo')->exists(),
        ];
    }

    private function validateDisposition(): bool
    {
        if ($this->cashToOwnerMomo === '') {
            $this->cashToOwnerMomo = '0';
        }

        $this->validate([
            'actualCashCounted' => 'required|numeric|min:0',
            'cashToOwnerMomo'   => 'required|numeric|min:0',
            'momoBalance'       => 'nullable|integer|min:0',
        ], ['momoBalance.integer' => 'Enter the MoMo balance as a number.', 'momoBalance.min' => 'A balance can’t be negative.']);

        if ((int) $this->cashToOwnerMomo > (int) $this->actualCashCounted) {
            $this->addError('cashToOwnerMomo', 'MoMo transfer cannot exceed actual cash counted.');
            return false;
        }

        if ($this->hasSettlementDifference() && trim($this->notes) === '') {
            $this->addError('notes', "Non-cash settled doesn't match what is expected — explain the difference.");
            return false;
        }

        return true;
    }

    /** Any non-cash channel where what was passed on differs from what is expected. */
    private function hasSettlementDifference(): bool
    {
        foreach ($this->expectedSettlements() as $field => $expected) {
            if ((int) $this->{$field} !== $expected) {
                return true;
            }
        }

        return false;
    }

    public function updatedActualCashCounted(): void
    {
        $counted = (int) $this->actualCashCounted;
        $this->cashVariance = $counted - ($this->summary['expected_cash'] ?? 0);
        $this->cashRetained = max(0, $counted - (int) $this->cashToOwnerMomo);
    }

    public function updatedCashToOwnerMomo(): void
    {
        $this->cashRetained = max(0, (int) $this->actualCashCounted - (int) $this->cashToOwnerMomo);
    }

    public function submitClose(): void
    {
        if ($this->currentStep !== 4 || ! $this->validateDisposition()) {
            $this->showConfirm = false;
            return;
        }

        try {
            $session = DailySession::findOrFail($this->dailySessionId);

            app(DailySessionService::class)->closeSession($session, [
                'actual_cash_counted'       => (int) $this->actualCashCounted,
                'cash_to_owner_momo'        => (int) $this->cashToOwnerMomo,
                'owner_momo_reference'      => $this->ownerMomoReference,
                'momo_settled'              => $this->momoSettled,
                'momo_settled_ref'          => $this->momoSettledRef,
                'card_settled'              => $this->cardSettled,
                'card_settled_ref'          => $this->cardSettledRef,
                'other_settled'             => $this->otherSettled,
                'other_settled_ref'         => $this->otherSettledRef,
                'bank_transfer_settled'     => $this->bankTransferSettled,
                'bank_transfer_settled_ref' => $this->bankTransferSettledRef,
                'notes'                     => $this->notes,
            ], auth()->user());

            if (trim($this->momoBalance) !== '') {
                $entry = \App\Models\ChannelBalanceEntry::recordAtClose($session, (int) $this->momoBalance, auth()->user());
                \App\Services\AuditLogger::log([
                    'action'            => 'channel_balance_recorded',
                    'module'            => 'finance',
                    'entity_type'       => 'ChannelBalanceEntry',
                    'entity_id'         => $entry->id,
                    'entity_identifier' => 'Real balance · Mobile money (at close)',
                    'details'           => ['shop_id' => $session->shop_id, 'channel' => 'momo', 'kind' => 'count', 'entry_date' => $entry->entry_date->toDateString(), 'amount' => $entry->amount],
                ]);
            }

            if ($this->thenOpen) {
                // Closed an older day to be able to open today: straight back to opening
                session()->flash('success', "Day closed. Count the drawer and open today's register.");
                $this->redirect(route('shop.session.open', array_filter(['open' => 1, 'return' => $this->returnTo])));
                return;
            }

            session()->flash('success', 'Day closed successfully.');
            $this->redirect(route('shop.dashboard'));
        } catch (\Exception $e) {
            $this->showConfirm = false;
            $this->dispatch('notification', ['type' => 'error', 'message' => $e->getMessage()]);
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
    public function reloadSummary(): void
    {
        $session = DailySession::find($this->dailySessionId);
        if ($session) {
            $before             = $this->expectedSettlements();
            $this->summary      = app(DailySessionService::class)->computeLiveSummary($session);
            // An untouched pre-fill follows the new figures; a typed amount stays
            foreach ($this->expectedSettlements() as $field => $expected) {
                if ((int) $this->{$field} === $before[$field]) {
                    $this->{$field} = $expected;
                }
            }
            $this->cashVariance = (int) $this->actualCashCounted - ($this->summary['expected_cash'] ?? 0);
            $this->cashRetained = max(0, (int) $this->actualCashCounted - (int) $this->cashToOwnerMomo);
        }
    }

    public function render()
    {
        $session = $this->dailySessionId
            ? DailySession::find($this->dailySessionId)
            : null;

        return view('livewire.shop.day-close.close-wizard', compact('session'));
    }
}
