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
 * The owner (or admin) decides every record. The manager of the shop that holds
 * the pieces (damaged, lost or returned) can decide them too: back in stock, sell
 * as is at a lower price (clearance, final sale), send good returned pieces to the
 * warehouse, or dismiss (write off). Repair, supplier claims and disposal stay
 * with the owner. The owner is alerted whenever a manager decides.
 */
class DamageDecisions
{
    /** Decisions a shop manager may take at their own shop. */
    public const MANAGER_DECISIONS = ['recover', 'sent_to_warehouse', 'discount_sale', 'write_off'];

    public function canDecide(User $user, DamagedGood $record): bool
    {
        if ($user->isOwner() || $user->isAdmin()) {
            return true;
        }

        return $this->managerDecides($user, $record);
    }

    /** The shop manager deciding pieces held at their own shop. */
    public function managerDecides(User $user, DamagedGood $record): bool
    {
        return $user->isShopManager()
            && $record->location_type?->value === 'shop'
            && (int) $record->location_id === (int) $user->location_id;
    }

    /** @throws \DomainException */
    public function assertCanDecide(User $user, DamagedGood $record, ?string $decision = null): void
    {
        if (! $this->canDecide($user, $record)) {
            throw new \DomainException('Only the owner can decide this. A shop decides only what is held at its own shop.');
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
                'title'        => $record->isReturned() ? 'Returned Goods Decided' : 'Damaged Goods Decided',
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
