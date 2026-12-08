<?php

namespace App\Services\Inventory;

use App\Enums\AlertSeverity;
use App\Models\Alert;
use App\Models\DamagedGood;
use App\Models\Shop;
use App\Models\User;

/**
 * Who decides what happens to a Damaged Goods record, and telling the owner.
 *
 * The owner (or admin) decides every record. Returned pieces (source "return",
 * good or damaged) can also be decided by the manager of the shop that holds them:
 * back in stock, sell as is at a lower price (clearance, final sale), or dismiss
 * (write off). The owner is alerted whenever a manager decides.
 */
class DamageDecisions
{
    /** Decisions a shop manager may take on returned pieces. */
    public const MANAGER_DECISIONS = ['recover', 'sent_to_warehouse', 'discount_sale', 'write_off'];

    public function canDecide(User $user, DamagedGood $record): bool
    {
        if ($user->isOwner() || $user->isAdmin()) {
            return true;
        }

        return $this->managerDecides($user, $record);
    }

    /** The shop manager deciding returned pieces held at their own shop. */
    public function managerDecides(User $user, DamagedGood $record): bool
    {
        return $user->isShopManager()
            && $record->isReturned()
            && $record->location_type?->value === 'shop'
            && (int) $record->location_id === (int) $user->location_id;
    }

    /** @throws \DomainException */
    public function assertCanDecide(User $user, DamagedGood $record, ?string $decision = null): void
    {
        if (! $this->canDecide($user, $record)) {
            throw new \DomainException('Only the owner can decide this. The shop decides only goods returned at its own shop.');
        }
        if ($decision !== null && ! ($user->isOwner() || $user->isAdmin()) && ! in_array($decision, self::MANAGER_DECISIONS, true)) {
            throw new \DomainException('Only the owner can choose that.');
        }
    }

    /** Alert every active owner when a shop manager decided (owners see their own decisions already). */
    public function notifyOwners(DamagedGood $record, User $by, string $what): void
    {
        if ($by->isOwner() || $by->isAdmin()) {
            return;
        }
        $record->loadMissing('product');
        $shop = $record->location_type?->value === 'shop' ? Shop::find($record->location_id)?->name : null;

        foreach (User::where('role', 'owner')->where('is_active', true)->get() as $owner) {
            Alert::create([
                'title'        => 'Returned Goods Decided',
                'message'      => "{$by->name}" . ($shop ? " ({$shop})" : '') . " decided {$record->damage_reference}, "
                    . ($record->product?->name ?? 'a product') . ": {$what}.",
                'severity'     => AlertSeverity::INFO,
                'entity_type'  => 'damaged_good',
                'entity_id'    => $record->id,
                'user_id'      => $owner->id,
                'action_url'   => $record->isReturned() ? route('owner.returned-items') : route('owner.damaged-goods.index'),
                'action_label' => $record->isReturned() ? 'View returned items' : 'View damaged goods',
            ]);
        }
    }
}
