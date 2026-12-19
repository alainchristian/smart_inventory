<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Livewire\Warehouse\Sales\FulfillmentQueue;
use App\Models\ReturnModel;
use App\Models\Sale;
use App\Models\Warehouse;
use Illuminate\Http\Request;

class ReceiptController extends Controller
{
    public function print(Sale $sale, Request $request)
    {
        $user = auth()->user();

        // Shop and warehouse ids are separate sequences (shop 1 and warehouse 1 both
        // exist), so a location id only means something together with the role.
        $isWarehouseUser = $user->isWarehouseManager()
            && $sale->source_warehouse_id !== null
            && (int) $sale->source_warehouse_id === (int) $user->location_id;
        $isShopUser = $user->isShopManager() && (int) $sale->shop_id === (int) $user->location_id;

        if (! $user->isOwner() && ! $isShopUser && ! $isWarehouseUser) {
            abort(403);
        }

        $sale->load(['items.product', 'items.box', 'payments', 'soldBy', 'shop', 'customer']);

        // The warehouse's print is a pick note for the operator, not a receipt
        if ($request->routeIs('warehouse.sales.fulfillment.picking-slip')) {
            return $this->pickNote($sale->sale_number, $sale->shop?->name, $sale->source_warehouse_id,
                $sale->customer_name, $sale->fulfillment_method === 'transporter' ? $sale->fulfillmentTransporter : null,
                $sale->fulfillment_notes, FulfillmentQueue::packList($sale)->map(fn ($p) => [
                    'name' => $p['name'], 'sku' => $p['sku'], 'qty' => FulfillmentQueue::packLabel($p['boxes'], $p['items']),
                ]), FulfillmentQueue::packLabel(...FulfillmentQueue::packTotals($sale)));
        }

        $groupedItems = $sale->groupedItems();

        return view('receipt.print', compact('sale', 'groupedItems'));
    }

    /** Printed at the shop for the transporter collecting from the warehouse. */
    public function transporterSlip(Sale $sale)
    {
        $user = auth()->user();
        abort_unless($user->isOwner() || ($user->isShopManager() && (int) $sale->shop_id === (int) $user->location_id), 403);
        abort_unless($sale->fulfillment_method === 'transporter' && $sale->source_warehouse_id, 404);

        $sale->load(['items.product', 'items.box', 'fulfillmentTransporter', 'shop']);

        return view('warehouse.transporter-slip', [
            'sale'      => $sale,
            'docNumber' => $sale->sale_number,
            'warehouse' => Warehouse::find($sale->source_warehouse_id)?->name,
            'lines'     => FulfillmentQueue::packList($sale),
        ]);
    }

    /** Pick note for an exchange replacement handed over by the warehouse. */
    public function exchangePickNote(ReturnModel $return)
    {
        $user = auth()->user();

        abort_unless($return->replacement_warehouse_id && ($user->isOwner()
            || ($user->isWarehouseManager() && (int) $return->replacement_warehouse_id === (int) $user->location_id)), 403);
        // Nothing to pick while the return is held, or once it is handed over
        abort_unless($return->fulfillment_status === 'pending', 404);

        $return->load(['items.replacementProduct', 'shop', 'fulfillmentTransporter']);

        return $this->pickNote($return->return_number, $return->shop?->name, $return->replacement_warehouse_id,
            $return->customer_name, $return->fulfillment_method === 'transporter' ? $return->fulfillmentTransporter : null,
            $return->fulfillment_notes, FulfillmentQueue::exchangePackList($return), null);
    }

    /** What the operator fetches: products and quantities, nothing else from the sale. */
    private function pickNote(string $docNumber, ?string $shop, int $warehouseId, ?string $customer, $transporter, ?string $note, $lines, ?string $total)
    {
        return view('warehouse.pick-note', compact('docNumber', 'shop', 'customer', 'transporter', 'note', 'lines', 'total')
            + ['warehouse' => Warehouse::find($warehouseId)?->name]);
    }
}
