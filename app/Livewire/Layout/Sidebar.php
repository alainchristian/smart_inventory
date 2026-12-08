<?php

namespace App\Livewire\Layout;

use App\Enums\TransferStatus;
use App\Models\Alert;
use App\Models\DamagedGood;
use App\Models\Transfer;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Sidebar extends Component
{
    /**
     * Get unresolved alerts count
     */
    public function getAlertsCountProperty(): int
    {
        return Alert::unresolved()
            ->notDismissed()
            ->count();
    }

    /**
     * Get pending transfers count
     */
    public function getPendingTransfersCountProperty(): int
    {
        return Transfer::where('status', TransferStatus::PENDING)->count();
    }

    /**
     * Get damaged goods count (pending disposition)
     */
    public function getDamagedGoodsCountProperty(): int
    {
        return DamagedGood::pendingDisposition()->where('source_type', '!=', 'return')->count();
    }

    /** Returned items waiting for a decision (a shop manager: their own shop). */
    public function getReturnedItemsCountProperty(): int
    {
        $u = Auth::user();
        if (! $u || ! ($u->isOwner() || $u->isAdmin() || $u->isShopManager())) {
            return 0;
        }

        return DamagedGood::pendingDisposition()->where('source_type', 'return')->where('quantity_damaged', '>', 0)
            ->when($u->isShopManager(), fn ($q) => $q->where('location_type', 'shop')->where('location_id', $u->location_id))
            ->count();
    }

    public function render()
    {
        return view('livewire.layout.sidebar', [
            'user' => Auth::user(),
        ]);
    }
}
