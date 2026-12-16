<?php

namespace App\Services\Inventory;

use Illuminate\Support\Facades\DB;

/**
 * Stock lost to damage, theft, transit and dismissed returns, AT COST: the
 * line profit reports take off. Sold goods are in cost of sales; these pieces
 * are never sold, so without this line profit is overstated.
 *
 * Damage records: pieces still lost (replaced ones off) × purchase price, less
 * what the supplier credited. Selling them on clearance then books revenue at
 * no cost, so nothing is counted twice.
 *
 * Returned goods: a refunded damaged piece is already a loss (its cost was not
 * given back with the refund). A good one that is later thrown away counts
 * here, as does the exchanged share of a damaged one.
 *
 * Short boxes made up from stock: pieces given that no sale carries.
 */
class StockLossFigures
{
    /** $from / $to are UTC bounds. Without a shop, every location counts. */
    public function total(?int $shopId, $from, $to): int
    {
        return $this->records($shopId, $from, $to) + $this->shortBoxes($shopId, $from, $to);
    }

    private function records(?int $shopId, $from, $to): int
    {
        $exchanged = "COALESCE((SELECT SUM(s.quantity) FILTER (WHERE r.is_exchange AND NOT r.is_wrong_item)::numeric / NULLIF(SUM(s.quantity), 0)
            FROM damaged_good_sources s JOIN returns r ON r.id = s.source_id AND s.source_type = 'return'
            WHERE s.damaged_good_id = COALESCE(d.split_from_id, d.id)), 0)";
        $thrownAway = "d.disposition IN ('write_off', 'dispose', 'discount_sale', 'return_to_supplier')";

        $sql = "GREATEST(0, (d.quantity_damaged - COALESCE(d.claim_pieces, 0)) * COALESCE(p.purchase_price, 0) - COALESCE(d.claim_amount, 0))
            * (CASE
                WHEN d.source_type <> 'return' THEN 1
                WHEN d.condition = 'good' THEN (CASE WHEN {$thrownAway} THEN 1 ELSE 0 END)
                WHEN d.disposition <> 'restocked' THEN {$exchanged}
                ELSE 0 END)";

        $q = DB::table('damaged_goods as d')->join('products as p', 'p.id', '=', 'd.product_id')
            ->whereNull('d.deleted_at')->whereBetween('d.recorded_at', [$from, $to]);
        if ($shopId) {
            $q->where('d.location_type', 'shop')->where('d.location_id', $shopId);
        }

        return (int) round((float) $q->selectRaw("COALESCE(SUM({$sql}), 0) AS v")->value('v'));
    }

    private function shortBoxes(?int $shopId, $from, $to): int
    {
        $q = DB::table('return_items as i')
            ->join('returns as r', 'r.id', '=', 'i.return_id')
            ->join('products as p', 'p.id', '=', DB::raw('COALESCE(i.replacement_product_id, i.product_id)'))
            ->whereNull('r.deleted_at')->whereNotNull('r.effects_applied_at')
            ->where('r.is_short', true)->where('r.is_exchange', true)
            ->whereRaw("COALESCE(r.replacement_source, 'shop') <> 'mixed_box'")
            ->whereBetween('r.processed_at', [$from, $to]);
        if ($shopId) {
            $q->where('r.shop_id', $shopId);
        }

        return (int) $q->selectRaw('COALESCE(SUM(COALESCE(i.replacement_quantity, i.quantity_returned) * p.purchase_price), 0) AS v')->value('v');
    }
}
