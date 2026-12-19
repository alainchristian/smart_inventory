<?php

namespace App\Livewire\Layout;

use App\Models\ActivityLog;
use App\Models\Alert;
use App\Models\HeldSale;
use App\Models\Transfer;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The topbar's notification bell, split out of Topbar so its 15s poll
 * re-renders only the bell, not the whole topbar (~92 KB for the owner).
 * While the dropdown is closed only the badge is rendered; the lists render
 * once it is opened ($panelOpen).
 */
class NotificationBell extends Component
{
    public bool $panelOpen = false;

    public function openPanel(): void
    {
        $this->panelOpen = true;
        $this->markActivityRead();
    }

    public function closePanel(): void
    {
        $this->panelOpen = false;
        $this->skipRender(); // the dropdown is already hidden client-side
    }

    // ── Notification feed ────────────────────────────────────────────────────

    /**
     * Who hears about which transfer step (each only for their own transfers;
     * the owner sees every step done by someone else).
     */
    public const TRANSFER_AUDIENCE = [
        'warehouse' => ['transfer_requested', 'transfer_approved', 'transfer_rejected', 'transfer_cancelled',
                        'transfer_arrived', 'transfer_received', 'transfer_discrepancy'],
        'shop'      => ['transfer_approved', 'transfer_rejected', 'transfer_ready', 'transfer_dispatched',
                        'transfer_cancelled', 'transfer_issue_resolved', 'transfer_closed'],
        'owner'     => ['transfer_requested', 'transfer_approved', 'transfer_rejected', 'transfer_packed', 'transfer_ready',
                        'transfer_dispatched', 'transfer_arrived', 'transfer_received', 'transfer_discrepancy',
                        'transfer_cancelled', 'transfer_issue_resolved', 'transfer_closed'],
    ];

    private function notifiableActions(): array
    {
        return [
            'sale_created', 'mixed_sale_created', 'warehouse_direct_sale', 'sale_voided', 'price_modified',
            ...array_merge(...array_values(self::TRANSFER_AUDIENCE)),
            'daily_session_opened', 'daily_session_closed', 'cash_entry_amount_changed',
            'return', 'return_approved',
            'box_damaged', 'box_adjustment',
            'credit_writeoff',
            'held_sale_approved', 'held_sale_rejected',
        ];
    }

    #[Computed]
    public function activityNotifications(): array
    {
        if (!Auth::check()) return [];

        $user = Auth::user();

        $query = ActivityLog::query()
            ->whereIn('action', $this->notifiableActions())
            ->where('user_id', '!=', $user->id)
            ->where('created_at', '>=', now()->subDays(7))
            ->orderByDesc('created_at')
            ->limit(25);

        if ($user->isOwner() || $user->isAdmin()) {
            $query->whereHas('user', fn($q) => $q->whereIn('role', ['shop_manager', 'warehouse_manager']));
        } elseif ($user->isWarehouseManager()) {
            $query->whereIn('action', self::TRANSFER_AUDIENCE['warehouse'])
                  ->where('entity_type', 'Transfer')
                  ->whereIn('entity_id', Transfer::where('from_warehouse_id', $user->location_id)->pluck('id'));
        } elseif ($user->isShopManager()) {
            $shopTransferIds = Transfer::where('to_shop_id', $user->location_id)->pluck('id');
            // Sellers only see the decision on holds THEY created — not every
            // price-override decision made for the shop.
            $ownHeldSaleIds  = HeldSale::where('seller_id', $user->id)->pluck('id');

            $query->where(function ($q) use ($shopTransferIds, $ownHeldSaleIds) {
                $q->where(function ($q2) use ($shopTransferIds) {
                    $q2->whereIn('action', self::TRANSFER_AUDIENCE['shop'])
                       ->where('entity_type', 'Transfer')
                       ->whereIn('entity_id', $shopTransferIds);
                })->orWhere(function ($q2) use ($ownHeldSaleIds) {
                    $q2->whereIn('action', ['held_sale_approved', 'held_sale_rejected'])
                       ->where('entity_type', 'HeldSale')
                       ->whereIn('entity_id', $ownHeldSaleIds);
                });
            });
        } else {
            return [];
        }

        $readAt = $user->notifications_read_at;

        return $query->get()
            ->map(fn($log) => [
                'id'       => $log->id,
                'label'    => $log->humanLabel(),
                'subtitle' => $log->subtitle(),
                'icon'     => $log->iconKey(),
                'color'    => $log->colorKey(),
                'url'      => $log->actionUrl($user),
                'age'      => $log->created_at->diffForHumans(),
                'unread'   => $readAt === null || $log->created_at > $readAt,
            ])
            ->toArray();
    }

    #[Computed]
    public function unreadActivityCount(): int
    {
        if (!Auth::check()) return 0;

        $user = Auth::user();
        $readAt = $user->notifications_read_at;

        if ($readAt === null) {
            return min(collect($this->activityNotifications)->count(), 9);
        }

        return collect($this->activityNotifications)
            ->filter(fn($n) => $n['unread'])
            ->count();
    }

    public function markActivityRead(): void
    {
        if (!Auth::check()) return;

        // Looking at someone's bell must not mark their notifications read
        if (app(\App\Support\ViewAs::class)->active()) return;

        Auth::user()->update(['notifications_read_at' => now()]);
        unset($this->activityNotifications, $this->unreadActivityCount);
    }

    #[Computed]
    public function unreadNotificationsCount(): int
    {
        return $this->totalPendingActions + $this->unreadActivityCount;
    }

    /**
     * Pending actions for owner
     */
    #[Computed]
    public function pendingActions(): array
    {
        if (!Auth::check() || (!Auth::user()->isOwner() && !Auth::user()->isAdmin())) {
            return [];
        }

        return [
            [
                'type' => 'transfer_approval',
                'count' => Transfer::where('status', 'pending')->count(),
                'label' => 'Transfer Approvals',
                'icon' => 'clock',
                'color' => 'amber',
                'route' => 'owner.transfers.index',
            ],
            [
                'type' => 'discrepancy',
                'count' => Transfer::where('has_discrepancy', true)
                    ->where('status', 'received')
                    ->count(),
                'label' => 'Transfer Discrepancies',
                'icon' => 'alert',
                'color' => 'red',
                'route' => 'owner.transfers.index',
            ],
            [
                'type' => 'damaged_goods',
                'count' => \App\Models\DamagedGood::where('disposition', 'pending')->where('source_type', '!=', 'return')->count(),
                'label' => 'Damaged Goods Decisions',
                'icon' => 'box',
                'color' => 'orange',
                'route' => 'owner.damaged-goods.index',
            ],
            [
                'type' => 'returned_items',
                'count' => \App\Models\DamagedGood::where('disposition', 'pending')->where('source_type', 'return')->where('quantity_damaged', '>', 0)->count(),
                'label' => 'Returned Items to Decide',
                'icon' => 'box',
                'color' => 'orange',
                'route' => 'owner.returned-items',
                'url'   => route('owner.returned-items', ['tab' => 'waiting']),
            ],
            [
                'type' => 'critical_alert',
                'count' => Alert::critical()->unresolved()->notDismissed()->count(),
                'label' => 'Critical Alerts',
                'icon' => 'alert-circle',
                'color' => 'red',
                'route' => null,
                'url'   => route('owner.alerts.index') . '?filterStatus=unresolved&filterSeverity=critical',
            ],
            [
                // Completed sales with has_price_override are NOT counted here —
                // per the price_override_threshold setting, a sale only completes
                // directly when it's within policy, so it needs no owner action.
                // Only HeldSale rows (blocked pre-checkout, over threshold) do.
                'type'  => 'price_approval',
                'count' => HeldSale::where('needs_price_approval', true)
                    ->whereNull('override_approved_at')
                    ->whereNull('override_rejected_at')
                    ->count(),
                'label' => 'Price Override Approvals',
                'icon'  => 'tag',
                'color' => 'amber',
                'route' => null,
                'url'   => route('owner.reports.sales') . '?activeTab=audit',
            ],
        ];
    }

    #[Computed]
    public function totalPendingActions(): int
    {
        return collect($this->pendingActions)->sum('count');
    }

    // Held-sale and completed-sale price-override approve/reject live in the
    // Price Audit module (App\Livewire\Owner\Reports\SalesAnalytics) — this
    // bell only links there (see the 'price_approval' action above).

    public function render()
    {
        return view('livewire.layout.notification-bell');
    }
}
