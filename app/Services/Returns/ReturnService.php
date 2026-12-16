<?php

namespace App\Services\Returns;

use App\Enums\AlertSeverity;
use App\Enums\BoxStatus;
use App\Enums\DispositionType;
use App\Enums\LocationType;
use App\Enums\ReturnReason;
use App\Models\Alert;
use App\Models\Box;
use App\Models\BoxMovement;
use App\Models\DailySession;
use App\Models\DamagedGood;
use App\Models\Product;
use App\Models\ReturnItem;
use App\Models\ReturnModel;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shop;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SettingsService;
use App\Support\RowLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Customer returns of goods sold by a shop.
 *
 * The browser only says WHICH sale lines come back, how many and in what
 * condition. Everything that matters (prices, refund, what is left to return,
 * whether the owner must approve) is worked out here from the database.
 *
 * Returns above the approval limit are HELD: the record exists, but no stock
 * moves, no money is counted and no report sees a refund until the owner
 * approves (approveReturn) or rejects (rejectReturn).
 */
class ReturnService
{
    public const REFUND_METHODS = ['cash', 'card', 'mobile_money', 'bank_transfer', 'credit_balance'];

    public function generateReturnNumber(): string
    {
        RowLock::named('return-number');

        $date   = business_today()->format('Ymd');
        $prefix = "RET-{$date}-";
        $count  = ReturnModel::withTrashed()->where('return_number', 'like', $prefix . '%')->count() + 1;

        return $prefix . str_pad((string) $count, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Payment methods a refund may go back by without asking the owner:
     * the ones the sale was actually paid with.
     *
     * @return array<int,string>
     */
    public function methodsUsedOnSale(Sale $sale): array
    {
        $used = $sale->payments()->pluck('payment_method')
            ->map(fn ($m) => $m instanceof \BackedEnum ? $m->value : (string) $m)
            ->unique()->values()->all();

        return array_values(array_diff($used, ['credit']));
    }

    /**
     * What is still left to return on each sale line.
     *
     * @param  iterable<int>  $saleItemIds
     * @return array<int,array{pieces:int,refunded:int}>  keyed by sale item id
     */
    public function alreadyReturned(iterable $saleItemIds): array
    {
        $ids = collect($saleItemIds)->map(fn ($i) => (int) $i)->values()->all();
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('return_items')
            ->join('returns', 'returns.id', '=', 'return_items.return_id')
            ->whereIn('return_items.original_sale_item_id', $ids)
            ->whereNull('returns.deleted_at')          // a rejected return is soft-deleted
            // Made up with goods (wrong item swapped, missing pieces given): the customer
            // still holds what they bought. Refunded ones use the line up.
            ->whereRaw('NOT (returns.is_exchange AND (returns.is_wrong_item OR returns.is_short))')
            ->groupBy('return_items.original_sale_item_id')
            ->selectRaw('return_items.original_sale_item_id as id,
                         SUM(return_items.quantity_returned) as pieces,
                         SUM(COALESCE(return_items.refund_amount, return_items.unit_price * return_items.quantity_returned)) as refunded')
            ->get();

        $out = array_fill_keys($ids, ['pieces' => 0, 'refunded' => 0]);
        foreach ($rows as $r) {
            $out[(int) $r->id] = ['pieces' => (int) $r->pieces, 'refunded' => (int) $r->refunded];
        }

        return $out;
    }

    /**
     * Pieces of each sale line already put right without using the line up: swapped
     * because the wrong item was in the box, or given because the box was short.
     * The customer still holds them, but they can't be claimed twice.
     *
     * @return array<int,int>  keyed by sale item id
     */
    public function alreadySwapped(iterable $saleItemIds): array
    {
        return DB::table('return_items')
            ->join('returns', 'returns.id', '=', 'return_items.return_id')
            ->whereIn('return_items.original_sale_item_id', collect($saleItemIds)->map(fn ($i) => (int) $i)->values()->all())
            ->whereNull('returns.deleted_at')
            ->where('returns.is_exchange', true)
            ->where(fn ($q) => $q->where('returns.is_wrong_item', true)->orWhere('returns.is_short', true))
            ->groupBy('return_items.original_sale_item_id')
            ->selectRaw('return_items.original_sale_item_id as id, SUM(return_items.quantity_returned) as pieces')
            ->pluck('pieces', 'id')->map(fn ($p) => (int) $p)->all();
    }

    /**
     * Create a return.
     *
     * @param array $data
     *   shop_id, sale_id (required), reason, customer_name, customer_phone,
     *   is_exchange, refund_method, notes,
     *   items: [[
     *     original_sale_item_id, mode ('box'|'item'), qty (boxes or pieces),
     *     pieces_damaged (always PIECES: a returned box can have a few broken),
     *     or the older qty_damaged (same unit as qty), condition_notes, photo_path,
     *     replacement_product_id (exchanges),
     *     actual_product_id (wrong item: what was really in the box)
     *   ]]
     *   is_wrong_item: the customer brings back pieces that are not what they
     *     bought. is_exchange true (default) = give the bought product, same
     *     quantity, no money; false = refund those pieces.
     *     replacement_source may then also be 'mixed_box' (the right pieces were
     *     found inside another box here: the two are just swapped over, so
     *     stock does not change).
     *   is_short: a box sold whole held fewer pieces. qty = missing pieces; nothing
     *     comes back. is_exchange true = give the pieces (no money), false = refund
     *     them. Held for the owner only under the same rules as any return.
     *
     * @throws \DomainException when a rule is broken (shown to the manager as-is)
     */
    public function processReturn(array $data, User $processedBy): ReturnModel
    {
        return DB::transaction(function () use ($data, $processedBy) {
            $shopId     = (int) $data['shop_id'];
            $isWrongItem = (bool) ($data['is_wrong_item'] ?? false);
            $isShort     = ! $isWrongItem && (bool) ($data['is_short'] ?? false);
            $isExchange  = (bool) ($data['is_exchange'] ?? $isWrongItem);
            $mixedBox    = ($isWrongItem || $isShort) && $isExchange && ($data['replacement_source'] ?? null) === 'mixed_box';
            $settings   = app(SettingsService::class);
            $privileged = $processedBy->isOwner() || $processedBy->isAdmin();

            if (! $privileged && ! ($processedBy->isShopManager() && (int) $processedBy->location_id === $shopId)) {
                throw new \DomainException('You can only process returns for your own shop.');
            }

            $reason = match (true) {
                $isWrongItem => ReturnReason::WRONG_ITEM,
                $isShort     => ReturnReason::SHORT_BOX,
                default      => $data['reason'],
            };
            if (is_string($reason)) {
                $reason = ReturnReason::tryFrom($reason) ?? throw new \DomainException('Choose a valid reason.');
            }

            // One return at a time per sale: two devices can't return the same goods together.
            $sale = Sale::whereKey($data['sale_id'] ?? 0)->lockForUpdate()->first();
            if (! $sale || (int) $sale->shop_id !== $shopId) {
                throw new \DomainException('Sale not found at this shop.');
            }
            if ($sale->voided_at) {
                throw new \DomainException('This sale was voided, so nothing can be returned from it.');
            }

            $maxDays = $settings->maxReturnDays();
            if ($maxDays > 0 && $sale->sale_date->diffInDays(now()) > $maxDays) {
                throw new \DomainException("Returns cannot be processed for sales older than {$maxDays} days.");
            }

            $handover = match (true) {
                $mixedBox   => ['replacement_source' => 'mixed_box'],
                $isExchange => $this->resolveHandover($data, $shopId),
                default     => null,
            };

            $lines = $this->resolveLines($sale, $data['items'] ?? [], $isExchange, $isWrongItem, $mixedBox, $isShort);
            if ($lines === []) {
                throw new \DomainException('Choose at least one item to return.');
            }

            $value = array_sum(array_column($lines, 'refund'));

            // Refund method
            $method = $isExchange ? null : (string) ($data['refund_method'] ?? '');
            if (! $isExchange) {
                if (! in_array($method, self::REFUND_METHODS, true)) {
                    throw new \DomainException('Choose how the refund is paid.');
                }
                if ($method === 'credit_balance') {
                    $owed = $this->creditOwed($sale);
                    if ($owed <= 0) {
                        throw new \DomainException('This sale has no outstanding credit at this shop to reduce.');
                    }
                    if ($value > $owed) {
                        throw new \DomainException('The refund (' . number_format($value) . ' RWF) is more than the '
                            . number_format($owed) . ' RWF the customer owes this shop. Choose another refund method.');
                    }
                }
            }

            // Does the owner have to say yes first?
            $holdReason = null;
            if (! $privileged) {
                if (! $settings->allowSellerReturns()) {
                    $holdReason = 'Shop managers may not approve their own returns (owner setting)';
                } elseif ($value > $settings->returnApprovalThreshold()) {
                    $holdReason = 'Above the approval limit of ' . number_format($settings->returnApprovalThreshold()) . ' RWF';
                } elseif (! $isExchange && $method !== 'credit_balance' && ! in_array($method, $this->methodsUsedOnSale($sale), true)) {
                    $holdReason = 'Refund method differs from how the sale was paid';
                }
            }
            $held = $holdReason !== null;

            $return = ReturnModel::create([
                'return_number'    => $this->generateReturnNumber(),
                'sale_id'          => $sale->id,
                'shop_id'          => $shopId,
                'reason'           => $reason,
                'customer_name'    => $data['customer_name'] ?? $sale->customer_name,
                'customer_phone'   => $data['customer_phone'] ?? $sale->customer_phone,
                'refund_amount'    => 0,                       // becomes real when approved
                'requested_refund' => $isExchange ? 0 : $value,
                'refund_method'    => $method,
                'is_exchange'      => $isExchange,
                'is_wrong_item'    => $isWrongItem,
                'is_short'         => $isShort,
                'processed_by'     => $processedBy->id,
                'processed_at'     => now(),
                'requested_at'     => now(),
                'approval_reason'  => $holdReason,
                'notes'            => $data['notes'] ?? null,
            ] + ($handover ?? []));

            foreach ($lines as $l) {
                $return->items()->create([
                    'product_id'             => $l['returned']->id,      // what physically came back
                    'quantity_returned'      => $l['pieces'],
                    'quantity_damaged'       => $l['damaged'],
                    'quantity_good'          => $isShort ? 0 : $l['pieces'] - $l['damaged'],   // short: nothing came back
                    'unit_price'             => $isWrongItem && $isExchange ? (int) $l['returned']->selling_price
                        : ($l['pieces'] > 0 ? (int) round($l['refund'] / $l['pieces']) : 0),
                    'refund_amount'          => $l['refund'],
                    'original_sale_item_id'  => $l['sale_item']->id,
                    'is_replacement'         => $l['replacement'] !== null,
                    'replacement_product_id' => $l['replacement']?->id,
                    'replacement_quantity'   => $l['replacement_pieces'],
                    'replacement_boxes'      => $l['replacement_boxes'],
                    'condition_notes'        => $l['notes'],
                    'photo_path'             => $l['photo'],
                ]);
            }

            AuditLogger::log([
                'actor'             => $processedBy,
                'action'            => 'processed',
                'module'            => 'returns',
                'entity_type'       => 'ReturnModel',
                'entity_id'         => $return->id,
                'entity_identifier' => $return->return_number,
                'new_values'        => [
                    'return_number' => $return->return_number,
                    'shop_id'       => $return->shop_id,
                    'reason'        => $return->reason->value,
                    'is_exchange'   => $return->is_exchange,
                    'is_wrong_item' => $return->is_wrong_item,
                    'is_short'      => $return->is_short,
                    'refund_amount' => $return->requested_refund,
                ],
                'details'           => [
                    'items_count'    => count($lines),
                    'total_quantity' => array_sum(array_column($lines, 'pieces')),
                    'sale_number'    => $sale->sale_number,
                    'customer'       => trim(($return->customer_name ?? '') . ($return->customer_phone ? ' · ' . $return->customer_phone : '')) ?: null,
                    'refund_method'  => $return->refund_method,
                    'held_for_owner' => $held ? $holdReason : null,
                    'products'       => array_map(fn ($l) => [
                        'product'  => $l['returned']->name,
                        'returned' => $l['pieces'],
                        'damaged'  => $l['damaged'],
                    ] + ($isWrongItem ? ['instead_of' => $l['product']->name] : []), $lines),
                    'notes'          => $return->notes,
                ],
            ]);

            if ($held) {
                $this->alertOwners($return, $holdReason);
            } else {
                $this->approveReturn($return, $processedBy);
            }

            return $return->fresh();
        });
    }

    /**
     * Why a held return would still need the owner under TODAY's settings, or
     * null when it no longer does (e.g. the owner raised the approval limit
     * after it was held). Same rules as processReturn().
     */
    public function holdStillApplies(ReturnModel $return): ?string
    {
        $settings = app(SettingsService::class);
        $value    = (int) $return->items()->get()->sum(fn ($i) => $i->lineRefund());

        if (! $settings->allowSellerReturns()) {
            return 'Shop managers may not approve their own returns (owner setting)';
        }
        if ($value > $settings->returnApprovalThreshold()) {
            return 'Above the approval limit of ' . number_format($settings->returnApprovalThreshold()) . ' RWF';
        }
        $sale = $return->sale_id ? Sale::find($return->sale_id) : null;
        if (! $return->is_exchange && $return->refund_method !== 'credit_balance' && $sale
            && ! in_array($return->refund_method, $this->methodsUsedOnSale($sale), true)) {
            return 'Refund method differs from how the sale was paid';
        }

        return null;
    }

    /**
     * The shop goes ahead with its own held return because the reason it was
     * held no longer applies. Same effects as the owner approving it.
     *
     * @throws \DomainException
     */
    public function proceedHeld(ReturnModel $return, User $by): ReturnModel
    {
        $mayDo = $by->isOwner() || $by->isAdmin()
            || ($by->isShopManager() && (int) $by->location_id === (int) $return->shop_id);
        if (! $mayDo) {
            throw new \DomainException('Only this shop or the owner can go ahead with this return.');
        }
        if (! $return->isHeld()) {
            throw new \DomainException("{$return->return_number} is no longer waiting.");
        }
        if ($why = $this->holdStillApplies($return)) {
            throw new \DomainException("{$return->return_number} still needs the owner: {$why}.");
        }

        return $this->approveReturn($return, $by);
    }

    /**
     * Owner (or anyone with a small, in-policy return) says yes: stock goes back,
     * the refund is counted in today's figures, a credit refund reduces the debt.
     */
    public function approveReturn(ReturnModel $return, User $approvedBy): ReturnModel
    {
        if ($return->approved_at) {
            throw new \Exception('Return is already approved');
        }

        return DB::transaction(function () use ($return, $approvedBy) {
            RowLock::fresh($return);
            if ($return->approved_at) {
                throw new \Exception('Return is already approved');
            }
            if ($return->rejected_at) {
                throw new \Exception('This return was rejected.');
            }

            $wasHeld = $return->effects_applied_at === null;

            if ($wasHeld) {
                // Cash leaves a drawer: it must be an open one.
                $amount = (int) ($return->requested_refund ?? $return->refund_amount);
                if ($amount > 0 && ! $return->is_exchange && $return->refund_method === 'cash'
                    && (int) $return->processed_by !== (int) $approvedBy->id
                    && ! DailySession::where('shop_id', $return->shop_id)->where('status', 'open')
                        ->whereDate('session_date', business_today()->toDateString())->exists()) {
                    throw new \DomainException("The shop's register is not open today, so a cash refund can't be paid out. Ask the shop to open it first.");
                }

                $this->applyEffects($return, $approvedBy);

                $return->refund_amount       = $return->is_exchange ? 0 : (int) ($return->requested_refund ?? $return->refund_amount);
                $return->processed_at        = now();          // the day the money actually moves
                $return->effects_applied_at  = now();
            }

            $return->approved_by = $approvedBy->id;
            $return->approved_at = now();
            $return->save();

            // "Reduce credit balance" refunds are taken off what the customer
            // owes the shop that sold on credit, instead of being paid out.
            $creditReduced = 0;
            if (! $return->is_exchange && $return->refund_method === 'credit_balance' && $return->sale_id) {
                $sale = Sale::with('customer')->find($return->sale_id);
                if ($sale?->customer && $sale->shop_id) {
                    $creditReduced = app(\App\Services\Sales\CustomerCreditLedger::class)
                        ->reverse($sale->customer, $sale->shop_id, (int) $return->refund_amount);
                }
            }

            AuditLogger::log([
                'actor'             => $approvedBy,
                'action'            => 'approved',
                'module'            => 'returns',
                'entity_type'       => 'ReturnModel',
                'entity_id'         => $return->id,
                'entity_identifier' => $return->return_number,
                'old_values'        => ['approved_at' => null, 'approved_by' => null],
                'new_values'        => [
                    'approved_at' => $return->approved_at->toIso8601String(),
                    'approved_by' => $approvedBy->id,
                ],
                'details'           => [
                    'shop_id'        => $return->shop_id,
                    'sale_number'    => $return->sale_id ? Sale::whereKey($return->sale_id)->value('sale_number') : null,
                    'customer'       => trim(($return->customer_name ?? '') . ($return->customer_phone ? ' · ' . $return->customer_phone : '')) ?: null,
                    'refund_amount'  => $return->refund_amount,
                    'refund_method'  => $return->refund_method,
                    'is_exchange'    => $return->is_exchange,
                    'credit_reduced' => $creditReduced,
                    'processed_by'   => $return->processed_by,
                    'was_held'       => $wasHeld && $return->approval_reason !== null,
                ],
            ]);

            $this->resolveAlerts($return, $approvedBy);

            // Tell the shop manager, unless they approved it themselves
            if ((int) $return->processed_by !== (int) $approvedBy->id) {
                Alert::create([
                    'title'        => 'Return Approved',
                    'message'      => "Return {$return->return_number} has been approved",
                    'severity'     => AlertSeverity::INFO,
                    'entity_type'  => 'return',
                    'entity_id'    => $return->id,
                    'user_id'      => $return->processed_by,
                    'action_url'   => route('shop.returns.index'),
                    'action_label' => 'View Returns',
                ]);
            }

            return $return;
        });
    }

    /**
     * Owner says no. Nothing had happened yet, so nothing is undone; the return is
     * kept (soft-deleted, so no report or stock figure counts it) with the reason.
     */
    public function rejectReturn(ReturnModel $return, User $rejectedBy, string $reason): ReturnModel
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new \DomainException('Give a reason so the shop knows why.');
        }
        if (! ($rejectedBy->isOwner() || $rejectedBy->isAdmin())) {
            throw new \DomainException('Only the owner can reject a return.');
        }

        return DB::transaction(function () use ($return, $rejectedBy, $reason) {
            RowLock::fresh($return);

            if ($return->approved_at) {
                throw new \DomainException('This return was already approved.');
            }
            if ($return->rejected_at) {
                throw new \DomainException('This return was already rejected.');
            }
            if ($return->effects_applied_at !== null) {
                throw new \DomainException('This return was processed before approval was held back, so its stock and refund already happened. Approve it, or correct it with a stock adjustment.');
            }

            $return->update([
                'rejected_at'      => now(),
                'rejected_by'      => $rejectedBy->id,
                'rejection_reason' => $reason,
            ]);
            $return->delete();

            AuditLogger::log([
                'actor'             => $rejectedBy,
                'action'            => 'rejected',
                'module'            => 'returns',
                'entity_type'       => 'ReturnModel',
                'entity_id'         => $return->id,
                'entity_identifier' => $return->return_number,
                'new_values'        => ['rejected_at' => $return->rejected_at->toIso8601String()],
                'details'           => [
                    'shop_id'       => $return->shop_id,
                    'refund_amount' => $return->requested_refund,
                    'reason'        => $reason,
                    'processed_by'  => $return->processed_by,
                ],
            ]);

            $this->resolveAlerts($return, $rejectedBy);

            Alert::create([
                'title'        => 'Return Rejected',
                'message'      => "Return {$return->return_number} was rejected: {$reason}",
                'severity'     => AlertSeverity::WARNING,
                'entity_type'  => 'return',
                'entity_id'    => $return->id,
                'user_id'      => $return->processed_by,
                'action_url'   => route('shop.returns.index') . '?statusFilter=rejected',
                'action_label' => 'View Returns',
            ]);

            return $return;
        });
    }

    // ───────────────────────── lines ─────────────────────────

    /**
     * Turn what the browser asked for into trusted lines, or refuse.
     *
     * @return array<int,array<string,mixed>>
     */
    private function resolveLines(Sale $sale, array $items, bool $isExchange, bool $isWrongItem = false, bool $mixedBox = false, bool $isShort = false): array
    {
        $ids = collect($items)->pluck('original_sale_item_id')->filter()->map(fn ($i) => (int) $i)->all();
        if (count($ids) !== count(array_unique($ids))) {
            throw new \DomainException('The same sale line was chosen twice.');
        }

        $saleItems = SaleItem::with('product')->where('sale_id', $sale->id)->whereIn('id', $ids)->get()->keyBy('id');
        $returned  = $this->alreadyReturned($ids);
        $swapped   = $isWrongItem || $isShort ? $this->alreadySwapped($ids) : [];
        $shop      = Shop::find($sale->shop_id);
        $settings  = app(SettingsService::class);

        $lines = [];
        foreach ($items as $row) {
            $saleItem = $saleItems->get((int) ($row['original_sale_item_id'] ?? 0));
            if (! $saleItem || ! $saleItem->product) {
                throw new \DomainException('One of the chosen items is not on this sale.');
            }
            $product = $saleItem->product;
            if ($saleItem->isSpecialSale()) {
                throw new \DomainException("{$product->name} was bought as a special sale (short box or damaged item at a reduced price). Those are final: they can't be returned.");
            }
            $ipb     = max(1, (int) $product->items_per_box);
            $sold    = max(1, (int) $saleItem->quantity_sold);
            $done    = $returned[$saleItem->id] ?? ['pieces' => 0, 'refunded' => 0];
            $left    = $sold - $done['pieces'] - ($swapped[$saleItem->id] ?? 0);

            $mode = ($row['mode'] ?? 'item') === 'box' ? 'box' : 'item';
            $qty  = (int) ($row['qty'] ?? 0);
            $unit = $mode === 'box' ? $ipb : 1;

            if ($left <= 0) {
                throw new \DomainException("{$product->name} on this sale has already been " . ($isWrongItem ? 'returned or swapped' : 'returned') . ' in full.');
            }
            if ($qty < 1) {
                throw new \DomainException("Enter how many of {$product->name} come back.");
            }
            $pieces = $qty * $unit;
            // Damage is counted in pieces: one box can come back with 2 broken pieces
            $dmg = array_key_exists('pieces_damaged', $row)
                ? (int) $row['pieces_damaged']
                : (int) ($row['qty_damaged'] ?? 0) * $unit;
            if ($dmg < 0 || $dmg > $pieces) {
                throw new \DomainException("Damaged pieces of {$product->name} can't be more than what is returned.");
            }
            if ($pieces > $left) {
                throw new \DomainException("Only {$left} piece" . ($left === 1 ? '' : 's') . " of {$product->name} can still be " . ($isWrongItem ? 'swapped' : 'returned') . ' from this sale'
                    . ($left < $sold ? ' (the rest was dealt with before).' : '.'));
            }

            if ($isShort && (! $saleItem->is_full_box || $mode !== 'item' || $pieces >= $ipb || $dmg > 0)) {
                throw new \DomainException("{$product->name}: a short box is a box sold whole with some pieces missing. Enter the missing pieces (fewer than {$ipb} per box).");
            }

            // What the line really cost, shared out by pieces; the last pieces take the remainder
            $lineTotal = (int) $saleItem->line_total;
            $refund    = $pieces === $sold - $done['pieces'] && ! ($isWrongItem && $isExchange)
                ? max(0, $lineTotal - $done['refunded'])
                : (int) round($lineTotal * $pieces / $sold);
            $refund    = min($refund, max(0, $lineTotal - $done['refunded']));

            $replacement = null;
            $replacementPieces = null;
            $replacementBoxes  = null;
            $returnedProduct   = $product;
            if ($isWrongItem) {
                $returnedProduct = Product::find((int) ($row['actual_product_id'] ?? 0));
                if (! $returnedProduct) {
                    throw new \DomainException("Choose the product that was in the box instead of {$product->name}.");
                }
                if ($returnedProduct->id === $product->id) {
                    throw new \DomainException("{$product->name} is what the customer bought. Choose the product that came back instead of it.");
                }
                if ($mixedBox && $dmg > 0) {
                    throw new \DomainException('Damaged pieces can\'t go straight into a box. Give the right ones from the shop or the warehouse instead.');
                }
                if ($isExchange) {   // what they paid for, in the same quantity: no value check
                    $replacement       = $product;
                    $replacementBoxes  = $mode === 'box' ? $qty : null;
                    $replacementPieces = $pieces;
                }
            } elseif ($isShort) {
                if ($isExchange) {                       // the missing pieces themselves
                    $replacement       = $product;
                    $replacementPieces = $pieces;
                }
            } elseif ($isExchange) {
                $replacementId = (int) ($row['replacement_product_id'] ?? 0);
                if ($replacementId < 1) {
                    throw new \DomainException("Choose the product the customer takes instead of {$product->name}.");
                }
                $replacement = Product::find($replacementId);
                if (! $replacement || ! $replacement->is_active) {
                    throw new \DomainException('The replacement product is not available.');
                }
                if ($shop && ! $shop->sellsProduct($replacement)) {
                    throw new \DomainException("{$replacement->name} is not sold at this shop.");
                }
                // A box-only product can still replace loose pieces, from an opened (loose)
                // box only, at the loose-box piece price; a sealed box is never opened for it.
                $looseOnly = $mode === 'item' && $this->looseOnly($replacement);
                $piecePrice = $looseOnly
                    ? app(\App\Services\Sales\LooseBoxService::class)->autoPiecePrice($replacement)
                    : (int) $replacement->selling_price;

                // Value-neutral swap: a price difference has to go through a refund + a new sale
                $replacementValue = $mode === 'box'
                    ? $qty * $replacement->calculateBoxPrice()
                    : $pieces * $piecePrice;
                if (abs($replacementValue - $refund) > max(1, (int) round($refund * 0.01))) {
                    throw new \DomainException("{$replacement->name} is worth " . number_format($replacementValue) . " RWF but the returned goods were "
                        . number_format($refund) . " RWF. An exchange must be the same value: refund the return and sell the new product instead.");
                }

                // The customer gets the replacement's own boxes / pieces, not the returned product's
                $replacementBoxes  = $mode === 'box' ? $qty : null;
                $replacementPieces = $mode === 'box' ? $qty * max(1, (int) $replacement->items_per_box) : $pieces;
            }

            $lines[] = [
                'sale_item'   => $saleItem,
                'product'     => $product,
                'returned'    => $returnedProduct,
                'mode'        => $mode,
                'pieces'      => $pieces,
                'damaged'     => $dmg,
                'refund'      => $refund,
                'replacement' => $replacement,
                'replacement_pieces' => $replacementPieces,
                'replacement_boxes'  => $replacementBoxes,
                'notes'       => isset($row['condition_notes']) && $row['condition_notes'] !== '' ? (string) $row['condition_notes'] : null,
                'photo'       => $row['photo_path'] ?? null,
            ];
        }

        return $lines;
    }

    private function creditOwed(Sale $sale): int
    {
        if (! $sale->customer_id || ! $sale->payments()->where('payment_method', 'credit')->exists()) {
            return 0;
        }

        return app(\App\Services\Sales\CustomerCreditLedger::class)->balanceAt($sale->customer_id, (int) $sale->shop_id);
    }

    // ───────────────────────── stock ─────────────────────────

    /** Put goods back, hand out replacements, record damaged ones. Runs once, when the return is approved. */
    private function applyEffects(ReturnModel $return, User $by): void
    {
        // Right and wrong pieces were swapped between two boxes here: every box
        // already holds what the system says, so there is nothing to move.
        if ($return->replacement_source === 'mixed_box') {
            return;
        }

        $items = $return->items()->with(['product', 'originalSaleItem'])->get();

        foreach ($items as $item) {
            $product = $item->product;

            // Returned pieces never go straight back on sale: they wait on the Damaged
            // Goods page, where the owner or the shop decides (back in stock, sell as is
            // at a lower price, or dismiss). See restockReturnedGoods().
            if ($item->quantity_good > 0) {
                $this->createDamagedGoodsRecord(
                    $product, (int) $return->shop_id, $item->quantity_good, $return, $by,
                    $item->condition_notes ?: 'Returned in good condition', null, (int) $item->unit_price, $item->id, 'good'
                );
            }

            if ($item->quantity_damaged > 0) {
                $this->createDamagedGoodsRecord(
                    $product, (int) $return->shop_id, $item->quantity_damaged, $return, $by,
                    $item->condition_notes ?: 'Returned damaged', $item->photo_path, (int) $item->unit_price, $item->id
                );
            }

            if ($item->is_replacement && $item->replacement_product_id) {
                $replacement = Product::findOrFail($item->replacement_product_id);
                $fromWarehouse = $return->replacement_source === 'warehouse';
                $firstBox = $this->takeFrom(
                    $replacement,
                    $fromWarehouse ? LocationType::WAREHOUSE : LocationType::SHOP,
                    $fromWarehouse ? (int) $return->replacement_warehouse_id : (int) $return->shop_id,
                    $item->replacementPieces(),
                    $item->replacement_boxes !== null,
                    $return,
                    $this->soldFromBox($item, $replacement)
                );
                $item->update(['replacement_box_id' => $firstBox]);
            }
        }

        // Taken out of the warehouse's stock now; the warehouse hands it over from the Fulfillment queue
        if ($return->replacement_source === 'warehouse' && $return->fulfillment_status === null) {
            $return->forceFill(['fulfillment_status' => 'pending'])->save();
        }
    }

    /**
     * Give pieces a home through the one put-back rule (StockPutBack): the box
     * they came from, then opened boxes of the product (filled up until they are
     * full again), then emptied boxes (the one they were sold from first), and
     * only then a new box. Never loses stock.
     *
     * @return int[] the boxes the pieces went into
     */
    private function restock(Product $product, int $locationId, int $pieces, ?SaleItem $saleItem, ReturnModel $return, User $by,
        LocationType $where = LocationType::SHOP, ?int $firstBoxId = null, array $preferEmpty = [], ?string $openedNote = null): array
    {
        return app(\App\Services\Inventory\StockPutBack::class)->put($product, $where, $locationId, $pieces, $by, [
            'first'       => $firstBoxId,
            'preferEmpty' => array_filter(array_merge($preferEmpty, [$saleItem?->box_id])),
            'refType'     => 'return',
            'refId'       => $return->id,
            'label'       => "Return {$return->return_number}",
            'prefix'      => 'RTN',
            'openedNote'  => $openedNote,
        ]);
    }

    /**
     * Hand the customer replacement goods out of the shop's or the warehouse's stock.
     * Whole boxes come from sealed boxes first; loose pieces from opened boxes first.
     * Returns the first box used.
     */
    private function takeFrom(Product $product, LocationType $type, int $locationId, int $pieces, bool $wholeBoxes, ReturnModel $return,
        ?int $preferBoxId = null): ?int
    {
        // Loose pieces: the box the customer's pieces came from (if still opened), then
        // any other opened box of the product, and a sealed box only for what is left.
        // A sealed box opened here becomes an opened (loose) box: for a box-only product
        // it is then sold by the piece from Loose boxes, while its sealed boxes stay box-only.
        $boxes = Box::where('product_id', $product->id)
            ->where('location_type', $type)->where('location_id', $locationId)
            ->whereIn('status', [BoxStatus::PARTIAL, BoxStatus::FULL])
            ->where('items_remaining', '>', 0)
            ->when(! $wholeBoxes && $preferBoxId, fn ($q) => $q->orderByRaw("CASE WHEN id = ? AND status = 'partial' THEN 0 ELSE 1 END", [$preferBoxId]))
            ->orderByRaw($wholeBoxes
                ? "CASE WHEN status = 'full' THEN 0 ELSE 1 END"
                : "CASE WHEN status = 'partial' THEN 0 ELSE 1 END")
            ->orderBy('received_at')->orderBy('id')
            ->lockForUpdate()->get();

        if ($boxes->sum('items_remaining') < $pieces) {
            $where = $type === LocationType::WAREHOUSE ? 'The warehouse' : 'The shop';
            throw new \DomainException("{$where} only has {$boxes->sum('items_remaining')} of {$product->name} to give as the replacement (needs {$pieces}).");
        }

        $first = null;
        $need  = $pieces;
        foreach ($boxes as $box) {
            if ($need <= 0) {
                break;
            }
            $take = min($need, (int) $box->items_remaining);
            $wasSealed = $box->status === BoxStatus::FULL;
            $box->consumeItems($take, "Exchange replacement for return: {$return->return_number}", $return->id, 'return');
            if ($wasSealed && $box->status === BoxStatus::PARTIAL) {
                // Remember why this box is now short, so the owner can offer it as a short box
                app(\App\Services\Sales\ShortBoxService::class)->noteOpened(
                    $box, "Opened for exchange {$return->return_number} ({$take} given to the customer)", 'return', $return->id
                );
            }
            $first ??= $box->id;
            $need -= $take;
        }

        return $first;
    }

    /** Returned pieces join the shop's waiting record for that product + condition (DamagedGoodsLedger). */
    private function createDamagedGoodsRecord(
        Product $product, int $shopId, int $quantity, ReturnModel $return, User $by,
        string $description, ?string $photoPath = null, ?int $unitPrice = null, int $lineId = 0, string $condition = 'damaged'
    ): void {
        // Valued at the price the customer was refunded, like every other damaged-goods source
        app(\App\Services\Inventory\DamagedGoodsLedger::class)->add(
            $product, LocationType::SHOP, $shopId, $quantity, ($unitPrice ?: (int) $product->selling_price) * $quantity, $by, [
                'source_type'    => 'return',
                'source_id'      => $return->id,
                'return_item_id' => $lineId ?: null,
                'condition'      => $condition,
                'description'    => $description,
                'photo'          => $photoPath,
            ]
        );
    }

    /**
     * "Back in stock" for returned pieces (one waiting record may hold several
     * returns): opened boxes of the product are filled first, then the boxes
     * they were sold from, else a new box. A box sold whole that came back with
     * broken pieces is noted as opened.
     *
     * @return Box the first box the pieces went into
     */
    public function restockReturnedGoods(DamagedGood $record, int $pieces, User $by): Box
    {
        $record->loadMissing('product');
        $lineIds = DB::table('damaged_good_sources')->where('damaged_good_id', $record->split_from_id ?: $record->id)
            ->whereNotNull('return_item_id')->orderBy('id')->pluck('return_item_id')->all();
        if ($lineIds === [] && $record->return_item_id) {
            $lineIds = [(int) $record->return_item_id];
        }
        $items = ReturnItem::with('originalSaleItem')->whereIn('id', $lineIds)->get()->sortBy(fn ($i) => array_search($i->id, $lineIds));
        $first = $items->first();
        $return = ReturnModel::withTrashed()->findOrFail($first?->return_id ?? $record->source_id);

        // A wrong-item swap returns a different product from the line it was sold on: that line's box is not ours
        $sameProduct = $items->filter(fn ($i) => (int) $i->originalSaleItem?->product_id === (int) $record->product_id);
        $broken = $sameProduct->first(fn ($i) => $i->quantity_damaged > 0 && $i->originalSaleItem->is_full_box);
        $note = $broken
            ? "Came back in return {$return->return_number} with {$broken->quantity_damaged} damaged piece" . ($broken->quantity_damaged === 1 ? '' : 's')
            : null;

        $boxIds = $this->restock($record->product, (int) $record->location_id, $pieces, null, $return, $by, LocationType::SHOP, null,
            $sameProduct->map(fn ($i) => $i->originalSaleItem->box_id)->filter()->values()->all(), $note);

        return Box::findOrFail($boxIds[0]);
    }

    // ─────────────────── exchange from the warehouse ───────────────────

    /**
     * Where an exchange's replacement comes from. From the warehouse it is the
     * shop's own (default) warehouse, handed over by pickup or transporter.
     *
     * @return array<string, mixed> columns for the return
     */
    private function resolveHandover(array $data, int $shopId): array
    {
        if (($data['replacement_source'] ?? 'shop') !== 'warehouse') {
            return ['replacement_source' => 'shop'];
        }

        $warehouseId = (int) Shop::whereKey($shopId)->value('default_warehouse_id');
        if ($warehouseId < 1) {
            throw new \DomainException('This shop has no warehouse to give the replacement from.');
        }
        $method = (string) ($data['fulfillment_method'] ?? '');
        if (! in_array($method, ['pickup', 'transporter'], true)) {
            throw new \DomainException('Choose how the customer gets the replacement: pickup at the warehouse or a transporter.');
        }
        $transporterId = null;
        if ($method === 'transporter') {
            $transporterId = (int) ($data['fulfillment_transporter_id'] ?? 0);
            if ($transporterId < 1 || ! \App\Models\Transporter::active()->whereKey($transporterId)->exists()) {
                throw new \DomainException('Choose the transporter who delivers the replacement.');
            }
        }
        $notes = trim((string) ($data['fulfillment_notes'] ?? ''));

        return [
            'replacement_source'         => 'warehouse',
            'replacement_warehouse_id'   => $warehouseId,
            'fulfillment_method'         => $method,
            'fulfillment_transporter_id' => $transporterId,
            'fulfillment_notes'          => $notes !== '' ? mb_substr($notes, 0, 1000) : null,
            'fulfillment_pickup_code'    => $this->pickupCode(),
        ];
    }

    /** Same shape as a warehouse sale's code; unique across sales and returns (both are scanned). */
    private function pickupCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        do {
            $code = '';
            for ($i = 0; $i < 12; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Sale::where('fulfillment_pickup_code', $code)->exists()
            || ReturnModel::withTrashed()->where('fulfillment_pickup_code', $code)->exists());

        return $code;
    }

    /**
     * The warehouse hands an exchange replacement to the customer or the driver.
     * Stock already left the warehouse when the return was approved.
     *
     * @throws \DomainException
     */
    public function handOverReplacement(ReturnModel $return, User $by, string $recipient, ?string $signature): ReturnModel
    {
        return DB::transaction(function () use ($return, $by, $recipient, $signature) {
            RowLock::fresh($return);

            $allowed = $by->isOwner() || $by->isAdmin()
                || ($by->isWarehouseManager() && (int) $by->location_id === (int) $return->replacement_warehouse_id);
            if (! $allowed) {
                throw new \DomainException('Only this warehouse can hand over the replacement.');
            }
            if ($return->trashed() || $return->fulfillment_status !== 'pending') {
                throw new \DomainException('This replacement is not waiting to be handed over.');
            }
            $recipient = trim($recipient);
            if ($recipient === '') {
                throw new \DomainException('Enter who is taking the replacement.');
            }
            if (app(SettingsService::class)->fulfillmentRequireSignature() && ! $signature) {
                throw new \DomainException('Please capture a signature before confirming.');
            }

            $return->forceFill([
                'fulfillment_status'         => 'fulfilled',
                'fulfillment_recipient_name' => mb_substr($recipient, 0, 255),
                'fulfillment_signature'      => $signature ?: null,
                'fulfillment_confirmed_at'   => now(),
                'fulfillment_confirmed_by'   => $by->id,
            ])->save();

            AuditLogger::log([
                'actor'             => $by,
                'action'            => 'exchange_handed_over',
                'module'            => 'returns',
                'entity_type'       => 'ReturnModel',
                'entity_id'         => $return->id,
                'entity_identifier' => $return->return_number,
                'details'           => [
                    'warehouse_id' => (int) $return->replacement_warehouse_id,
                    'shop_id'      => (int) $return->shop_id,
                    'recipient'    => $recipient,
                    'via'          => $return->fulfillment_method,
                    'signed'       => (bool) $signature,
                ],
            ]);

            return $return;
        });
    }

    /** The box the returned pieces were sold from, when the replacement is the same product. */
    private function soldFromBox(ReturnItem $item, Product $replacement): ?int
    {
        $sold = $item->originalSaleItem;

        return $sold && (int) $sold->product_id === (int) $replacement->id && $sold->box_id ? (int) $sold->box_id : null;
    }

    /** Loose pieces of this product are only sold out of opened boxes (its category is box-only). */
    private function looseOnly(Product $product): bool
    {
        return ! app(SettingsService::class)->categoryAllowsIndividualSales($product->category_id ? (int) $product->category_id : null);
    }

    /** Who may change a waiting hand-over: owner/admin, the shop that took the return, or the warehouse. */
    private function mayChangeHandover(ReturnModel $return, User $by, bool $warehouseToo): bool
    {
        return $by->isOwner() || $by->isAdmin()
            || ($by->isShopManager() && (int) $by->location_id === (int) $return->shop_id)
            || ($warehouseToo && $by->isWarehouseManager() && (int) $by->location_id === (int) $return->replacement_warehouse_id);
    }

    /**
     * Change how a waiting replacement reaches the customer (pickup ↔ transporter, note).
     *
     * @throws \DomainException
     */
    public function changeHandover(ReturnModel $return, User $by, string $method, ?int $transporterId, ?string $notes): ReturnModel
    {
        return DB::transaction(function () use ($return, $by, $method, $transporterId, $notes) {
            RowLock::fresh($return);
            if (! $this->mayChangeHandover($return, $by, true)) {
                throw new \DomainException('You can only change exchanges of your own shop or warehouse.');
            }
            if ($return->fulfillment_status !== 'pending') {
                throw new \DomainException('This replacement is not waiting at the warehouse any more.');
            }

            $new = $this->resolveHandover([
                'replacement_source' => 'warehouse', 'fulfillment_method' => $method,
                'fulfillment_transporter_id' => $transporterId, 'fulfillment_notes' => $notes,
            ], (int) $return->shop_id);
            unset($new['fulfillment_pickup_code'], $new['replacement_warehouse_id'], $new['replacement_source']);   // same code, same warehouse

            $old = $return->only(['fulfillment_method', 'fulfillment_transporter_id', 'fulfillment_notes']);
            $return->forceFill($new)->save();

            AuditLogger::log([
                'actor' => $by, 'action' => 'exchange_handover_changed', 'module' => 'returns',
                'entity_type' => 'ReturnModel', 'entity_id' => $return->id, 'entity_identifier' => $return->return_number,
                'old_values' => $old, 'new_values' => $new,
                'details' => ['shop_id' => (int) $return->shop_id, 'warehouse_id' => (int) $return->replacement_warehouse_id],
            ]);

            return $return;
        });
    }

    /**
     * The customer takes the replacement at the shop after all: it comes out of the
     * shop's stock now, the warehouse gets its pieces back, and the exchange leaves
     * the Fulfillment queue. All or nothing: if the shop is short, nothing changes.
     *
     * @throws \DomainException
     */
    public function moveReplacementToShop(ReturnModel $return, User $by, string $reason): ReturnModel
    {
        return DB::transaction(function () use ($return, $by, $reason) {
            RowLock::fresh($return);
            if (! $this->mayChangeHandover($return, $by, false)) {
                throw new \DomainException('Only the owner or the shop that took the return can do this.');
            }
            if ($return->fulfillment_status !== 'pending') {
                throw new \DomainException('This replacement is not waiting at the warehouse any more.');
            }
            $reason = trim($reason);
            if (mb_strlen($reason) < 3) {
                throw new \DomainException('Say why the replacement is given at the shop instead.');
            }

            $warehouseId = (int) $return->replacement_warehouse_id;
            $items = $return->items()->with('replacementProduct')->get()->filter(fn ($i) => $i->is_replacement && $i->replacementProduct);

            foreach ($items as $item) {
                $product = $item->replacementProduct;
                $pieces  = $item->replacementPieces();
                $fromWarehouseBox = $item->replacement_box_id;

                $shopBox = $this->takeFrom($product, LocationType::SHOP, (int) $return->shop_id, $pieces, $item->replacement_boxes !== null, $return,
                    $this->soldFromBox($item, $product));
                $this->restock($product, $warehouseId, $pieces, null, $return, $by, LocationType::WAREHOUSE, $fromWarehouseBox);
                $item->update(['replacement_box_id' => $shopBox]);
            }

            $old = $return->only(['replacement_warehouse_id', 'fulfillment_method', 'fulfillment_transporter_id', 'fulfillment_pickup_code']);
            $return->forceFill([
                'replacement_source'         => 'shop',
                'replacement_warehouse_id'   => null,
                'fulfillment_status'         => null,
                'fulfillment_method'         => null,
                'fulfillment_transporter_id' => null,
                'fulfillment_pickup_code'    => null,
            ])->save();

            AuditLogger::log([
                'actor' => $by, 'action' => 'exchange_moved_to_shop', 'module' => 'returns',
                'entity_type' => 'ReturnModel', 'entity_id' => $return->id, 'entity_identifier' => $return->return_number,
                'old_values' => $old, 'new_values' => ['replacement_source' => 'shop'],
                'details' => ['shop_id' => (int) $return->shop_id, 'warehouse_id' => $warehouseId, 'reason' => $reason],
            ]);

            return $return;
        });
    }

    // ───────────────────────── alerts ─────────────────────────

    private function alertOwners(ReturnModel $return, string $why): void
    {
        $owners = User::where('role', 'owner')->where('is_active', true)->get();
        $amount = $return->is_short
            ? ($return->is_exchange ? 'missing pieces from a short box' : 'a short-box refund of RWF ' . number_format((int) $return->requested_refund))
            : ($return->is_wrong_item && $return->is_exchange ? 'a wrong-item swap'
            : ($return->is_exchange ? 'an exchange' : 'a refund of RWF ' . number_format((int) $return->requested_refund)));

        foreach ($owners as $owner) {
            Alert::create([
                'title'        => 'Return Needs Your Approval',
                'message'      => "Return {$return->return_number} ({$amount}) is waiting: {$why}. Nothing has happened yet.",
                'severity'     => AlertSeverity::WARNING,
                'entity_type'  => 'return',
                'entity_id'    => $return->id,
                'user_id'      => $owner->id,
                'action_url'   => route('owner.returns.index') . '?statusFilter=pending',
                'action_label' => 'Review & Approve',
            ]);
        }
    }

    private function resolveAlerts(ReturnModel $return, User $by): void
    {
        Alert::where('entity_type', 'return')->where('entity_id', $return->id)
            ->where('is_resolved', false)
            ->whereIn('title', ['Return Needs Your Approval', 'Large Return Requires Approval'])
            ->update(['is_resolved' => true, 'resolved_at' => now(), 'resolved_by' => $by->id]);
    }
}
