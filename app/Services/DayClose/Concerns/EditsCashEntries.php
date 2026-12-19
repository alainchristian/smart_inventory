<?php

namespace App\Services\DayClose\Concerns;

use App\Enums\AlertSeverity;
use App\Models\ActivityLog;
use App\Models\Alert;
use App\Models\DailySession;
use App\Models\User;
use App\Services\DayClose\DailySessionService;
use App\Support\RowLock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Shared rules for changing an expense, withdrawal or bank deposit already recorded. */
trait EditsCashEntries
{
    /**
     * Run a change with the register and the entry locked. The callback gets
     * the fresh session; the entry is refreshed in place.
     */
    private function changeLocked(Model $entry, \Closure $change): mixed
    {
        return DB::transaction(function () use ($entry, $change) {
            $session = DailySession::findOrFail($entry->daily_session_id);
            RowLock::fresh($session);
            RowLock::fresh($entry);

            if (! $session->isEditable()) {
                throw new \Exception('The day is closed: this entry can no longer be changed.');
            }
            if ($entry->trashed()) {
                throw new \Exception('This entry has been voided.');
            }

            return $change($session);
        });
    }

    /**
     * Only the extra money has to be there: the entry's own amount is already
     * out of its channel. Lowering or keeping an amount is always allowed.
     */
    private function assertCovered(DailySession $session, string $newChannel, int $newAmount, string $oldChannel, int $oldAmount): void
    {
        // Balance key and name per payment channel; 'other' has no balance
        $channels = [
            'cash'          => ['expected_cash', 'cash in the drawer'],
            'mobile_money'  => ['momo_available', 'MoMo balance'],
            'bank_transfer' => ['bank_available', 'bank balance'],
        ];
        if (! isset($channels[$newChannel])) {
            return;
        }

        $held  = $newChannel === $oldChannel ? $oldAmount : 0;
        $extra = $newAmount - $held;
        if ($extra <= 0) {
            return;
        }

        [$key, $label] = $channels[$newChannel];
        $available = max(0, (int) app(DailySessionService::class)->computeLiveSummary($session)[$key]);

        if ($extra > $available) {
            throw new \Exception("Not enough $label: this entry can be at most " . number_format($held + $available) . ' RWF.');
        }
    }

    /** A shop manager changing an amount is told to every owner (bell and alerts). */
    private function tellOwnersAmountChanged(Model $entry, string $what, DailySession $session, int $old, int $new, User $by): void
    {
        if ($old === $new || ! $by->isShopManager()) {
            return;
        }

        $shop = $session->shop?->name ?? "Shop #{$session->shop_id}";

        ActivityLog::create([
            'user_id'           => $by->id,
            'user_name'         => $by->name,
            'action'            => 'cash_entry_amount_changed',
            'entity_type'       => class_basename($entry),
            'entity_id'         => $entry->id,
            'entity_identifier' => "$what " . number_format($old) . ' → ' . number_format($new) . ' RWF',
            'old_values'        => ['amount' => $old],
            'new_values'        => ['amount' => $new, 'shop_id' => $session->shop_id],
            'ip_address'        => request()->ip(),
            'user_agent'        => request()->header('User-Agent'),
        ]);

        User::where('role', 'owner')->where('is_active', true)->get()->each(fn (User $owner) => Alert::create([
            'title'        => 'Amount Changed',
            'message'      => "{$by->name} changed a " . strtolower($what) . " at $shop from " . number_format($old) . ' to ' . number_format($new) . ' RWF',
            'severity'     => AlertSeverity::WARNING,
            'entity_type'  => get_class($entry),
            'entity_id'    => $entry->id,
            'user_id'      => $owner->id,
            'action_url'   => route('owner.finance.daily'),
            'action_label' => 'View Session',
        ]));
    }
}
