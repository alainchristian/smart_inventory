<?php

namespace App\Livewire\Warehouse;

use App\Models\Shop;
use App\Models\StockReturn;
use App\Models\StockReturnBox;
use App\Services\Inventory\StockReturnService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Warehouse side of Return to warehouse (warehouse.stock-returns): incoming
 * returns and receiving them box by box (received / damaged / missing), and
 * optionally sending the good boxes straight on to another shop.
 */
class StockReturns extends Component
{
    public ?int $receivingId = null;
    /** box_id => received | damaged | missing */
    public array $outcomes = [];
    public string $notes = '';
    /** Shop to send the returned boxes on to ('' = keep them in the warehouse). */
    public string $forwardShop = '';
    /** An already received return being sent on. */
    public ?int $forwardingId = null;

    public function mount(): void
    {
        $user = auth()->user();
        if (! $user->isOwner() && ! $user->isWarehouseManager()) {
            abort(403);
        }
    }

    private function scoped()
    {
        $user = auth()->user();

        return StockReturn::query()->when(! $user->isOwner(), fn ($q) => $q->where('warehouse_id', $user->location_id));
    }

    public function openReceive(int $id): void
    {
        $return = $this->scoped()->with('boxes')->findOrFail($id);
        $this->receivingId = $return->id;
        $this->outcomes    = $return->boxes->mapWithKeys(fn ($b) => [$b->box_id => StockReturnBox::RECEIVED])->all();
        $this->notes       = '';
        $this->forwardShop = '';
        $this->resetErrorBag();
    }

    public function openForward(int $id): void
    {
        $this->forwardingId = $this->scoped()->findOrFail($id)->id;
        $this->forwardShop  = '';
        $this->resetErrorBag();
    }

    public function closeForward(): void
    {
        $this->forwardingId = null;
        $this->forwardShop  = '';
    }

    public function confirmForward()
    {
        $return = $this->scoped()->findOrFail($this->forwardingId);
        if ($this->forwardShop === '') {
            $this->addError('forwardShop', 'Choose a shop.');
            return;
        }

        try {
            $transfer = app(StockReturnService::class)->forward($return, Shop::findOrFail((int) $this->forwardShop), auth()->user());
        } catch (\Throwable $e) {
            $this->dispatch('notification', ['type' => 'error', 'message' => $e->getMessage()]);
            return;
        }

        return $this->goToTransfer($transfer, "{$transfer->transfer_number} is packed — dispatch it when the transporter is ready.");
    }

    private function goToTransfer($transfer, string $message)
    {
        session()->flash('success', $message);
        $area = auth()->user()->isOwner() ? 'owner' : 'warehouse';

        return $this->redirectRoute("{$area}.transfers.show", $transfer);
    }

    /**
     * Active shops (other than the sender) that sell at least one of these boxes.
     *
     * @return array<int,string> shop id => "Name · n boxes"
     */
    private function shopChoices(Collection $boxes, int $senderShopId): array
    {
        return Shop::active()->whereKeyNot($senderShopId)->orderBy('name')->get()
            ->mapWithKeys(function (Shop $shop) use ($boxes) {
                $n = $boxes->filter(fn ($box) => $box->product && $shop->sellsProduct($box->product))->count();

                return $n ? [$shop->id => "{$shop->name} · {$n} " . ($n === 1 ? 'box' : 'boxes')] : [];
            })->all();
    }

    public function closeReceive(): void
    {
        $this->receivingId = null;
        $this->outcomes    = [];
    }

    public function confirmReceive()
    {
        $return = $this->scoped()->findOrFail($this->receivingId);

        $problems = collect($this->outcomes)->filter(fn ($o) => $o !== StockReturnBox::RECEIVED)->count();
        if ($problems > 0 && trim($this->notes) === '') {
            $this->addError('notes', 'Add a note explaining the damaged or missing boxes.');
            return;
        }

        $shop     = $this->forwardShop === '' ? null : Shop::findOrFail((int) $this->forwardShop);
        $transfer = null;

        try {
            // One transaction: if sending on fails, nothing is received either.
            DB::transaction(function () use ($return, $shop, &$transfer) {
                $service = app(StockReturnService::class);
                $service->receive($return, $this->outcomes, trim($this->notes), auth()->user());
                if ($shop) {
                    $transfer = $service->forward($return, $shop, auth()->user());
                }
            });

            if ($transfer) {
                return $this->goToTransfer($transfer, "{$return->return_number} received. {$transfer->transfer_number} is packed for {$shop->name} — dispatch it when the transporter is ready.");
            }

            $this->dispatch('notification', ['type' => 'success', 'message' => "{$return->return_number} received"
                . ($problems ? " — {$problems} box(es) flagged." : ' — boxes are back in warehouse stock.')]);
            $this->closeReceive();
        } catch (\Throwable $e) {
            $this->dispatch('notification', ['type' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function render()
    {
        $receiving = $this->receivingId
            ? $this->scoped()->with(['shop:id,name', 'boxes.box.product:id,name,sku,category_id'])->find($this->receivingId)
            : null;

        $history = $this->scoped()->where('status', '!=', StockReturn::IN_TRANSIT)->with(['shop:id,name', 'receivedBy:id,name', 'cancelledBy:id,name'])->withCount('boxes')->latest('updated_at')->limit(30)->get();

        $service     = app(StockReturnService::class);
        $forwardable = $history->where('status', StockReturn::RECEIVED)
            ->mapWithKeys(fn ($r) => [$r->id => $service->forwardableBoxes($r)])
            ->filter(fn ($boxes) => $boxes->isNotEmpty());
        $forwarding  = $this->forwardingId ? $history->firstWhere('id', $this->forwardingId) : null;

        $choices = match (true) {
            (bool) $receiving => $this->shopChoices(
                $receiving->boxes->filter(fn ($l) => ($this->outcomes[$l->box_id] ?? 'received') === 'received')->map->box->filter(),
                $receiving->shop_id
            ),
            (bool) $forwarding => $this->shopChoices($forwardable->get($forwarding->id, collect()), $forwarding->shop_id),
            default => [],
        };

        return view('livewire.warehouse.stock-returns', [
            'incoming'  => $this->scoped()->where('status', StockReturn::IN_TRANSIT)->with(['shop:id,name', 'sentBy:id,name', 'boxes.box.product:id,name'])->oldest('sent_at')->get(),
            'history'     => $history,
            'receiving'   => $receiving,
            'forwardable' => $forwardable,
            'forwarding'  => $forwarding,
            'choices'     => $choices,
        ]);
    }
}
