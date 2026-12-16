<?php

namespace App\Livewire\Shop\Returns;

use App\Enums\ReturnReason;
use App\Models\Sale;
use App\Models\Shop;
use App\Services\Returns\ReturnService;
use Livewire\Component;
use Livewire\Attributes\Locked;

class ProcessReturn extends Component
{
    use \App\Livewire\Concerns\RequiresOpenSession;
    use \Livewire\WithFileUploads;

    /** Photos of the damage per product row (row key => uploads), max 3 each. */
    public array $photos = [];
    // Shop
    #[Locked]
    public $shopId;
    public $shopName;

    // Step tracking
    // 1 sale · 2 what happened · 3 items · 4 what the customer gets · 5 reason & customer · 6 check
    public $currentStep = 1;
    public const LAST_STEP = 6;

    // Sale linking (required) — store ID, not model
    public $saleSearch = '';
    public $linkedSaleId = null;
    public $saleSearchResults = []; // stored as array, not collection
    public $showSaleSearchDropdown = false;
    public $showQuickSales = false;
    public $saleAgeWarning = false;
    public $salePeriod = 'today';

    // What comes back, per row of the sale (see groupsFor()):
    // [rowKey => [boxes, pieces, damaged (pieces), notes, replacement_product_id]]
    public array $picks = [];

    // Return details
    public $reason = 'customer_request';
    public $customerName = '';
    public $customerPhone = '';
    /** Step 2, what happened: '' (not answered) | back | wrong_item | short. */
    #[Locked]
    public string $problem = '';
    /** Step 4, what the customer gets: '' (not answered) | money | goods. */
    #[Locked]
    public string $remedy = '';
    // The three below follow from the two answers above (chooseProblem / chooseRemedy)
    #[Locked]
    public $isExchange = false;
    #[Locked]
    public bool $isWrongItem = false;
    #[Locked]
    public bool $isShort = false;
    public string $actualSearch = '';
    public $refundMethod = 'cash';

    // Exchange: where the replacement comes from (shop | warehouse) and, from the warehouse, how it reaches the customer
    public string $replacementSource = 'shop';
    public string $fulfillmentMethod = 'pickup';
    public $fulfillmentTransporterId = '';
    public string $fulfillmentNotes = '';
    public $notes = '';

    // Confirmation
    public $showConfirmation = false;
    public $showReceiptPreview = false;

    // Flags
    public $requiresApproval = false;
    public $existingReturnWarning = null;

    protected $rules = [
        'linkedSaleId' => 'required',
        'reason' => 'required|in:defective,wrong_item,damaged,expired,customer_request,other,short_box',
        'customerName' => 'nullable|string|max:255',
        'customerPhone' => 'nullable|string|max:20',
        'isExchange' => 'boolean',
        'refundMethod' => 'required_if:isExchange,false|in:cash,card,mobile_money,bank_transfer,credit_balance',
        'notes' => 'nullable|string',
        'picks' => 'required|array|min:1',
    ];

    protected $messages = [
        'linkedSaleId.required' => 'You must link a sale before processing a return.',
        'picks.required' => 'Choose at least one product to return.',
        'picks.min' => 'Choose at least one product to return.',
    ];

    public function mount()
    {
        $shopId = $this->shopId ?? auth()->user()->location_id;
        if (!$this->checkSession($shopId)) {
            return;
        }

        $user = auth()->user();

        if (!$user->isShopManager()) {
            abort(403, 'Only shop managers can process returns.');
        }

        $this->shopId = $user->location_id;
        $shop = Shop::find($this->shopId);
        $this->shopName = $shop->name ?? 'Unknown Shop';
    }

    /**
     * Load the linked sale fresh from DB (never stored as public property).
     */
    protected function getLinkedSale()
    {
        if (!$this->linkedSaleId) return null;

        return Sale::where('id', $this->linkedSaleId)
            ->where('shop_id', $this->shopId)
            ->with('items.product')
            ->first();
    }

    /**
     * How much of a refund can go against the customer's debt instead of
     * being paid out: only when the linked sale was (partly) on credit and
     * the customer still owes THIS shop. 0 = "Reduce credit balance" is not offered.
     */
    public function getCreditRefundAvailableProperty(): int
    {
        $sale = $this->getLinkedSale();
        if (! $sale || ! $sale->customer_id) {
            return 0;
        }
        if (! $sale->payments()->where('payment_method', 'credit')->exists()) {
            return 0;
        }

        return app(\App\Services\Sales\CustomerCreditLedger::class)->balanceAt($sale->customer_id, (int) $this->shopId);
    }

    // --- Step 1: Search and Select Sale ---

    public function updatedSaleSearch()
    {
        $this->searchSales();
    }

    public function searchSales()
    {
        if (strlen($this->saleSearch) < 2) {
            $this->saleSearchResults = [];
            $this->showSaleSearchDropdown = false;
            $this->showQuickSales = false;
            return;
        }

        // Convert to array to avoid Livewire model serialization issues
        $this->saleSearchResults = Sale::where('shop_id', $this->shopId)
            ->whereNull('voided_at')
            ->where(function ($query) {
                $term = '%' . addcslashes($this->saleSearch, '\\%_') . '%';
                $query->where('sale_number', 'ilike', $term)
                    ->orWhere('customer_name', 'ilike', $term)
                    ->orWhere('customer_phone', 'ilike', $term);
            })
            ->with(['items.product', 'soldBy'])
            ->latest()
            ->limit(10)
            ->get()
            ->map(function ($sale) {
                return [
                    'id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                    'customer_name' => $sale->customer_name,
                    'customer_phone' => $sale->customer_phone,
                    'total' => $sale->total ?? 0,
                    'created_at' => local_time($sale->sale_date)->format('M d, Y'),
                    'items_count' => $sale->items->count(),
                    'sold_by' => $sale->soldBy?->name ?? null,
                ];
            })
            ->toArray();

        $this->showSaleSearchDropdown = count($this->saleSearchResults) > 0;
    }

    public function loadTodaySales()
    {
        $this->loadSalesByPeriod('today');
    }

    public function loadSalesByPeriod(string $period): void
    {
        $this->salePeriod = $period;
        $this->saleSearch = '';
        $this->showSaleSearchDropdown = false;

        $query = Sale::where('shop_id', $this->shopId)->whereNull('voided_at');

        // Business-day bounds (Kigali), converted to UTC for the timestamp column
        $today = business_today();
        [$from, $to] = match ($period) {
            'yesterday'  => [$today->copy()->subDay(), $today->copy()],
            'this_week'  => [$today->copy()->startOfWeek(), $today->copy()->addDay()],
            'this_month' => [$today->copy()->startOfMonth(), $today->copy()->addDay()],
            default      => [$today->copy(), $today->copy()->addDay()],
        };
        $query->where('sale_date', '>=', $from->copy()->utc())->where('sale_date', '<', $to->copy()->utc());

        $this->saleSearchResults = $query
            ->with(['items.product', 'soldBy'])
            ->latest('sale_date')
            ->limit(30)
            ->get()
            ->map(fn($sale) => [
                'id'             => $sale->id,
                'sale_number'    => $sale->sale_number,
                'customer_name'  => $sale->customer_name,
                'customer_phone' => $sale->customer_phone,
                'total'          => $sale->total ?? 0,
                'created_at'     => local_time($sale->sale_date)->format('d M Y · g:i A'),
                'items_count'    => $sale->items->count(),
                'sold_by'        => $sale->soldBy?->name ?? null,
            ])
            ->toArray();

        $this->showQuickSales = true;
    }

    public function selectSale($saleId)
    {
        $sale = Sale::where('id', $saleId)
            ->where('shop_id', $this->shopId)
            ->whereNull('voided_at')
            ->first();

        if ($sale) {
            // Earlier returns (including ones waiting for the owner) already use up part of the sale
            $existingReturn = \App\Models\ReturnModel::where('sale_id', $saleId)->latest('id')->first();
            $this->existingReturnWarning = $existingReturn
                ? "This sale already has a return ({$existingReturn->return_number}). Only what has not been returned yet can be returned now."
                : null;

            // Check sale age against settings
            $saleAge = $sale->sale_date->diffInDays(now());
            $maxDays = app(\App\Services\SettingsService::class)->maxReturnDays();
            if ($maxDays > 0 && $saleAge > $maxDays) {
                $this->toast('error', "Returns cannot be processed for sales older than {$maxDays} days.");
                return;
            }
            $this->saleAgeWarning = $saleAge > 7;

            $this->linkedSaleId = $sale->id;
            $this->saleSearch = $sale->sale_number;
            $this->showSaleSearchDropdown = false;
            $this->saleSearchResults = [];
            $this->showQuickSales = false;

            // Refund back the way the customer paid
            $used = app(ReturnService::class)->methodsUsedOnSale($sale);
            $this->refundMethod = $used[0] ?? 'cash';

            // Pre-fill customer details
            $this->customerName = $sale->customer_name ?? '';
            $this->customerPhone = $sale->customer_phone ?? '';

            // Start the questions again when the sale changes
            $this->resetAnswers();

            // Move to step 2
            $this->currentStep = 2;
        } else {
            $this->toast('error', 'Sale not found or already voided.');
        }
    }

    public function changeSale()
    {
        $this->linkedSaleId = null;
        $this->saleSearch = '';
        $this->saleSearchResults = [];
        $this->showSaleSearchDropdown = false;
        $this->showQuickSales = false;
        $this->resetAnswers();
        $this->saleAgeWarning = false;
        $this->existingReturnWarning = null;
        $this->currentStep = 1;
    }

    // --- Step 2: what comes back ---
    //
    // The sale's lines are shown one row per product + way sold + price (a sale of
    // 3 boxes is 3 lines, one per box). A pick says how many whole boxes and loose
    // pieces come back and how many PIECES are damaged; buildLines() spreads it back
    // over the real sale lines for the server, which prices and checks everything.

    /** Stable row key for a sale line (letters, digits and _ only: it is used in wire:model paths). */
    public static function groupKey(\App\Models\SaleItem $si): string
    {
        $kind = $si->isSpecialSale() ? 'sp' . $si->id
            : ($si->is_full_box ? 'box' : ($si->isPackLine() ? 'pk' . (int) $si->sell_unit_size : 'pc'));

        return 'g' . (int) $si->product_id . '_' . $kind . '_' . (int) round((float) $si->actual_unit_price);
    }

    /** @return array<string,array<string,mixed>> rows of the sale, keyed by groupKey() */
    public function groupsFor(?Sale $sale): array
    {
        if (! $sale) {
            return [];
        }
        $returned = app(ReturnService::class)->alreadyReturned($sale->items->pluck('id'));
        $groups   = [];

        foreach ($sale->items as $si) {
            $p = $si->product;
            if (! $p) {
                continue;
            }
            $key  = self::groupKey($si);
            $ipb  = max(1, (int) $p->items_per_box);
            $sold = max(1, (int) $si->quantity_sold);
            $done = $returned[$si->id] ?? ['pieces' => 0, 'refunded' => 0];
            $left = max(0, $sold - (int) $done['pieces']);

            $groups[$key] ??= [
                'key'          => $key,
                'product_id'   => $p->id,
                'name'         => $p->name,
                'ipb'          => $ipb,
                'kind'         => $si->isSpecialSale() ? 'special' : ($si->is_full_box ? 'box' : 'loose'),
                'special'      => $si->isSpecialSale(),
                'unit_name'    => $si->isPackLine() ? $si->sell_unit_name : null,
                'unit_size'    => $si->isPackLine() ? (int) $si->sell_unit_size : 1,
                'price'        => (int) round((float) $si->actual_unit_price),
                'sold_pieces'  => 0,
                'left_pieces'  => 0,
                'left_boxes'   => 0,
                'left_value'   => 0,
                'sold_value'   => 0,
                'short_max'    => 0,
                'lines'        => [],
            ];
            $g = &$groups[$key];
            $g['sold_pieces'] += $sold;
            $g['left_pieces'] += $left;
            $g['left_boxes']  += intdiv($left, $ipb);
            $g['short_max']   += $si->is_full_box ? min($left, $ipb - 1) : 0;   // a short box still holds something
            $g['left_value']  += max(0, (int) $si->line_total - (int) $done['refunded']);
            $g['sold_value']  += (int) $si->line_total;
            $g['lines'][]      = [
                'id' => $si->id, 'sold' => $sold, 'left' => $left,
                'line_total' => (int) $si->line_total, 'refunded' => (int) $done['refunded'],
            ];
            unset($g);
        }

        foreach ($groups as &$g) {
            $boxes = intdiv($g['sold_pieces'], $g['ipb']);
            $g['sold_label'] = match (true) {
                $g['kind'] === 'box'   => $boxes . ' ' . ($boxes === 1 ? 'box' : 'boxes') . ' · ' . number_format($g['price']) . ' RWF/box',
                $g['unit_name'] !== null => \App\Models\ProductSellUnit::quantityLabel(intdiv($g['sold_pieces'], max(1, $g['unit_size'])), false, $g['unit_name'])
                    . ' (' . $g['sold_pieces'] . ' pieces) · ' . number_format($g['price']) . ' RWF/' . $g['unit_name'],
                default                => $g['sold_pieces'] . ' ' . ($g['sold_pieces'] === 1 ? 'piece' : 'pieces') . ' · '
                    . number_format($g['sold_pieces'] > 0 ? (int) round($g['sold_value'] / $g['sold_pieces']) : $g['price']) . ' RWF/piece',
            };
            $g['returned_pieces'] = $g['sold_pieces'] - $g['left_pieces'];
        }
        unset($g);

        return $groups;
    }

    /** A pick brought inside what the row allows (the browser can send anything). */
    protected static function clampPick(array $g, int $boxes, int $pieces, int $damaged): array
    {
        $boxes   = max(0, min($boxes, $g['left_boxes']));
        $pieces  = max(0, min($pieces, $g['left_pieces'] - $boxes * $g['ipb']));
        $total   = $boxes * $g['ipb'] + $pieces;
        $damaged = max(0, min($damaged, $total));

        return ['boxes' => $boxes, 'pieces' => $pieces, 'damaged' => $damaged, 'total' => $total];
    }

    /** Sheet "Done": what of this row comes back. Returns false (with a message) when it can't be saved. */
    public function savePick(string $key, $boxes, $pieces, $damaged, $notes = ''): bool
    {
        $g = $this->groupsFor($this->getLinkedSale())[$key] ?? null;
        if (! $g) {
            $this->toast('error', 'That product is not on this sale.');
            return false;
        }
        if ($g['special']) {
            $this->toast('error', "{$g['name']} was a special sale (short box or damaged item at a reduced price). It is final and can't be returned.");
            return false;
        }
        if ($g['left_pieces'] <= 0) {
            $this->toast('error', "{$g['name']} on this sale has already been returned in full.");
            return false;
        }

        if ($this->isShort) {
            if ($g['kind'] !== 'box') {
                $this->toast('error', "{$g['name']} was not sold as a whole box, so it can't be short.");
                return false;
            }
            $boxes   = 0;
            $damaged = 0;
            $pieces  = min((int) $pieces, $g['short_max']);
        }

        $c     = self::clampPick($g, (int) $boxes, (int) $pieces, (int) $damaged);
        $notes = trim((string) $notes);
        if ($c['total'] < 1) {
            unset($this->picks[$key]);
            return true;
        }
        if ($c['damaged'] > 0 && $notes === '') {
            $this->toast('error', 'Describe the damage.');
            return false;
        }

        $this->picks[$key] = [
            'boxes'                  => $c['boxes'],
            'pieces'                 => $c['pieces'],
            'damaged'                => $c['damaged'],
            'notes'                  => mb_substr($notes, 0, 1000),
            'replacement_product_id' => $this->picks[$key]['replacement_product_id'] ?? null,
            'actual_product_id'      => $this->picks[$key]['actual_product_id'] ?? null,
            'actual_name'            => $this->picks[$key]['actual_name'] ?? null,
        ];

        return true;
    }

    public function removePick(string $key): void
    {
        unset($this->picks[$key], $this->photos[$key]);
    }

    public function updatedPhotos(): void
    {
        foreach ($this->photos as $key => $files) {
            $files = array_slice(array_values(array_filter((array) $files)), -3);
            $this->photos[$key] = $files;
        }
        $this->validate(['photos.*.*' => 'image|max:10240'], [
            'photos.*.*.image' => 'Only photos (JPG, PNG, WEBP).',
            'photos.*.*.max'   => 'A photo may be at most 10 MB.',
        ]);
    }

    public function clearPhotos(string $key): void
    {
        unset($this->photos[$key]);
    }

    /** Store the photos against the return lines of each row that has damaged pieces. */
    private function savePhotos(\App\Models\ReturnModel $return): void
    {
        if (! $this->photos) {
            return;
        }
        $groups = $this->groupsFor($this->getLinkedSale());
        $items  = $return->items()->get();
        $store  = app(\App\Services\Inventory\DamagePhotos::class);
        foreach ($this->photos as $key => $files) {
            $lineIds = collect($groups[$key]['lines'] ?? [])->pluck('id')->all();
            $line = $items->first(fn ($i) => in_array($i->original_sale_item_id, $lineIds) && $i->quantity_damaged > 0)
                ?? $items->first(fn ($i) => in_array($i->original_sale_item_id, $lineIds));
            if (! $line) {
                continue;
            }
            foreach (array_slice((array) $files, 0, 3) as $file) {
                try {
                    $store->store($file, auth()->user(), $line->id);
                } catch (\Throwable $e) {
                    report($e);   // a bad photo never undoes the return
                }
            }
        }
    }

    /**
     * Spread every pick over the real sale lines: whole boxes from lines that still
     * hold a whole box, loose pieces from what is left, damage on loose pieces first
     * (so whole boxes stay whole where possible).
     *
     * @return array<int,array<string,mixed>> service rows + 'estimate' (refund) + 'group'
     */
    public function buildLines(?array $groups = null): array
    {
        $groups ??= $this->groupsFor($this->getLinkedSale());
        $rows = [];

        foreach ($this->picks as $key => $pick) {
            $g = $groups[$key] ?? null;
            if (! $g || $g['special']) {
                continue;
            }
            $c   = self::clampPick($g, (int) ($pick['boxes'] ?? 0), (int) ($pick['pieces'] ?? 0), (int) ($pick['damaged'] ?? 0));
            $ipb = $g['ipb'];

            $boxes = $c['boxes'];
            $loose = $c['pieces'];
            $alloc = [];
            foreach ($g['lines'] as $l) {
                $b = min($boxes, intdiv($l['left'], $ipb));
                $boxes -= $b;
                $alloc[$l['id']] = ['box' => $b, 'loose' => 0, 'dmg' => 0];
            }
            foreach ($g['lines'] as $l) {
                $room = $l['left'] - $alloc[$l['id']]['box'] * $ipb;
                $t = min($loose, $this->isShort ? min($room, $ipb - 1) : $room);
                $loose -= $t;
                $alloc[$l['id']]['loose'] = $t;
            }
            $dmg = $c['damaged'];
            foreach (['loose', 'box'] as $part) {
                foreach ($g['lines'] as $l) {
                    $room = $part === 'loose' ? $alloc[$l['id']]['loose'] : $alloc[$l['id']]['box'] * $ipb;
                    $d    = min($dmg, $room);
                    $alloc[$l['id']]['dmg'] += $d;
                    $dmg -= $d;
                }
            }

            foreach ($g['lines'] as $l) {
                $a      = $alloc[$l['id']];
                $pieces = $a['box'] * $ipb + $a['loose'];
                if ($pieces < 1) {
                    continue;
                }
                $estimate = $pieces >= $l['left']
                    ? max(0, $l['line_total'] - $l['refunded'])
                    : min((int) round($l['line_total'] * $pieces / max(1, $l['sold'])), max(0, $l['line_total'] - $l['refunded']));

                $rows[] = [
                    'original_sale_item_id'  => $l['id'],
                    'mode'                   => $a['loose'] === 0 && ! $this->isShort ? 'box' : 'item',
                    'qty'                    => $a['loose'] === 0 && ! $this->isShort ? $a['box'] : $pieces,
                    'pieces_damaged'         => $a['dmg'],
                    'condition_notes'        => ($pick['notes'] ?? '') !== '' ? $pick['notes'] : null,
                    'replacement_product_id' => $this->isExchange && ! $this->isWrongItem && ! $this->isShort ? ($pick['replacement_product_id'] ?? null) : null,
                    'actual_product_id'      => $this->isWrongItem ? ($pick['actual_product_id'] ?? null) : null,
                    'estimate'               => $estimate,
                    'pieces'                 => $pieces,
                    'group'                  => $key,
                ];
            }
        }

        return $rows;
    }

    /** Totals for the summary: pieces back, damaged, to stock, refund estimate (per row too). */
    public function pickTotals(?array $groups = null): array
    {
        $lines = $this->buildLines($groups);
        $byRow = [];
        foreach ($lines as $l) {
            $byRow[$l['group']] = ($byRow[$l['group']] ?? 0) + $l['estimate'];
        }
        $pieces  = array_sum(array_column($lines, 'pieces'));
        $damaged = array_sum(array_column($lines, 'pieces_damaged'));

        return [
            'rows'     => count($this->picks),
            'pieces'   => $pieces,
            'damaged'  => $damaged,
            'good'     => $pieces - $damaged,
            'refund'   => array_sum(array_column($lines, 'estimate')),
            'by_row'   => $byRow,
        ];
    }

    /**
     * Move to a step. Going forward checks every step before it (the browser can
     * jump anywhere); on the first one that isn't complete the wizard stops there.
     */
    public function goToStep($step)
    {
        $step = max(1, min(self::LAST_STEP, (int) $step));

        for ($s = 1; $s < $step; $s++) {
            if ($problem = $this->stepProblem($s)) {
                $this->currentStep = $s;
                $this->toast('error', $problem);
                return;
            }
        }

        $this->resetErrorBag();
        $this->currentStep = $step;
    }

    public function nextStep(): void
    {
        $this->goToStep((int) $this->currentStep + 1);
    }

    public function previousStep(): void
    {
        $this->goToStep((int) $this->currentStep - 1);
    }

    /** What still has to be done on a step before the next one, or null. */
    public function stepProblem(int $step): ?string
    {
        return match ($step) {
            1 => $this->linkedSaleId ? null : 'Choose the sale first.',
            2 => $this->problem !== '' ? null : 'Choose what happened.',
            3 => $this->itemsProblem(),
            4 => match ($this->remedy) {
                'money' => $this->refundMethodProblem(),
                'goods' => $this->replacementProblem(),
                default => 'Choose what the customer gets: money or goods.',
            },
            5 => in_array($this->reason, array_map(fn ($c) => $c->value, ReturnReason::cases()), true) ? null : 'Choose why it comes back.',
            default => null,
        };
    }

    protected function itemsProblem(): ?string
    {
        if (count($this->picks) === 0) {
            return $this->isShort ? 'Choose the box and how many pieces are missing.' : 'Choose at least one product.';
        }
        if ($this->isShort) {
            return $this->shortProblem();
        }
        if ($this->isWrongItem) {
            $groups = $this->groupsFor($this->getLinkedSale());
            foreach ($this->picks as $key => $pick) {
                if (empty($pick['actual_product_id'])) {
                    return 'Choose what was in the box instead of ' . ($groups[$key]['name'] ?? 'each product') . '.';
                }
            }
        }

        return null;
    }

    protected function refundMethodProblem(): ?string
    {
        if ($this->refundMethod === 'credit_balance') {
            return $this->creditRefundAvailable > 0 ? null : 'This customer owes nothing to this shop: choose another way to refund.';
        }

        return array_key_exists($this->refundMethod, $this->refundMethodOptions) ? null : 'Choose how the money goes back.';
    }

    /** A short box only fits boxes sold whole, and what is missing is counted in pieces. */
    protected function shortProblem(): ?string
    {
        $groups = $this->groupsFor($this->getLinkedSale());
        foreach ($this->picks as $key => $pick) {
            $g = $groups[$key] ?? null;
            if ($g && ($g['kind'] !== 'box' || ($pick['boxes'] ?? 0) > 0 || ($pick['damaged'] ?? 0) > 0)) {
                return "Short box: for {$g['name']}, enter only the missing pieces (0 whole boxes, nothing damaged) on a box sold whole.";
            }
        }

        return null;
    }

    /** Step 4 when the customer gets goods. */
    protected function replacementProblem(): ?string
    {
        $groups = $this->groupsFor($this->getLinkedSale());
        foreach ($this->picks as $key => $pick) {
            if ($this->isWrongItem) {
                if ($this->replacementSource === 'mixed_box' && ($pick['damaged'] ?? 0) > 0) {
                    return 'Damaged pieces can\'t go straight into a box: give the right ones from the shop or the warehouse.';
                }
            } elseif (! $this->isShort && empty($pick['replacement_product_id'])) {
                return 'Choose what the customer takes instead of ' . ($groups[$key]['name'] ?? 'each product') . '.';
            }
        }
        if ($this->replacementSource === 'warehouse' && $this->fulfillmentMethod === 'transporter' && $this->fulfillmentTransporterId === '') {
            return 'Choose the transporter.';
        }

        return null;
    }

    /** Exchange: the product handed over in place of one returned row. */
    public function chooseReplacement(string $key, int $productId): void
    {
        if (! isset($this->picks[$key])) {
            return;
        }
        if (! collect($this->replacementOptions)->contains('id', $productId)) {
            $this->toast('error', 'That product is not in stock there any more.');
            return;
        }
        $this->picks[$key]['replacement_product_id'] = $productId;
    }

    /** Step 2. A different answer changes what the quantities mean, so they start again. */
    public function chooseProblem(string $problem): void
    {
        if (! in_array($problem, ['back', 'wrong_item', 'short'], true) || $problem === $this->problem) {
            return;
        }
        if ($this->problem !== '') {
            $this->resetAnswers();
        }
        $this->problem     = $problem;
        $this->isWrongItem = $problem === 'wrong_item';
        $this->isShort     = $problem === 'short';
        $this->reason      = match ($problem) {
            'wrong_item' => ReturnReason::WRONG_ITEM->value,
            'short'      => ReturnReason::SHORT_BOX->value,
            default      => ReturnReason::CUSTOMER_REQUEST->value,
        };
    }

    /** Step 4: the customer gets money back, or goods. Every problem allows both. */
    public function chooseRemedy(string $remedy): void
    {
        if (! in_array($remedy, ['money', 'goods'], true)) {
            return;
        }
        $this->remedy     = $remedy;
        $this->isExchange = $remedy === 'goods';
        if (! $this->isExchange && $this->replacementSource === 'mixed_box') {
            $this->replacementSource = 'shop';
        }
    }

    private function resetAnswers(): void
    {
        $this->picks = [];
        $this->photos = [];
        $this->problem = '';
        $this->remedy = '';
        $this->isExchange = false;
        $this->isWrongItem = false;
        $this->isShort = false;
        $this->replacementSource = 'shop';
        $this->reason = ReturnReason::CUSTOMER_REQUEST->value;
    }

    /** Wrong item: the product that was really in the box. */
    public function chooseActual(string $key, int $productId): void
    {
        $g = $this->groupsFor($this->getLinkedSale())[$key] ?? null;
        $product = $this->shopProducts()->find($productId);
        if (! isset($this->picks[$key]) || ! $g || ! $product) {
            return;
        }
        if ($product->id === $g['product_id']) {
            $this->toast('error', "{$g['name']} is what the customer bought. Choose what was in the box instead.");
            return;
        }
        $this->picks[$key]['actual_product_id'] = $product->id;
        $this->picks[$key]['actual_name']       = $product->name;
        $this->actualSearch = '';
    }

    /** @return \Illuminate\Support\Collection<int,\App\Models\Product> */
    public function getActualResultsProperty()
    {
        $search = trim($this->actualSearch);
        $term   = '%' . addcslashes($search, '\\%_') . '%';

        // The list is what the shop holds now; typing also finds what it has sold out of
        return $this->shopProducts(includeSoldOut: $search !== '')
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('name', 'ilike', $term)->orWhere('sku', 'ilike', $term)->orWhere('barcode', 'ilike', $term)
            ))
            ->orderBy('name')->limit(30)->get(['id', 'name', 'sku']);
    }

    /**
     * This shop's own products: in the categories it sells, and in stock here.
     * With sold out ones: also those it has had or sold before.
     */
    private function shopProducts(bool $includeSoldOut = true)
    {
        $shopId     = (int) $this->shopId;
        $categories = Shop::find($shopId)?->sellableCategoryIds();
        $boxes      = fn () => \App\Models\Box::query()->where('location_type', 'shop')->where('location_id', $shopId);

        return \App\Models\Product::query()
            ->when($categories !== null, fn ($q) => $q->whereIn('category_id', $categories))
            ->where(function ($q) use ($boxes, $shopId, $includeSoldOut) {
                if (! $includeSoldOut) {
                    $q->whereIn('products.id', $boxes()->whereIn('status', ['full', 'partial'])
                        ->where('items_remaining', '>', 0)->select('product_id'));

                    return;
                }
                $q->whereIn('products.id', $boxes()->select('product_id'))
                    ->orWhereIn('products.id', \App\Models\SaleItem::query()->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('sales.shop_id', $shopId)->select('sale_items.product_id'));
            });
    }

    // --- Step 3: Confirm and Submit ---

    public function confirmSubmit()
    {
        $this->validate();
        $this->showConfirmation = true;
    }

    public function cancelSubmit()
    {
        $this->showConfirmation = false;
    }

    public function previewReceipt()
    {
        $this->validate();
        $this->showReceiptPreview = true;
    }

    public function closeReceiptPreview()
    {
        $this->showReceiptPreview = false;
    }

    public function submitReturn()
    {
        $this->validate();
        if ($this->problem === '' || $this->remedy === '') {
            $this->goToStep(self::LAST_STEP);   // stops on the question not answered
            return;
        }

        $service = app(ReturnService::class);

        try {
            $return = $service->processReturn([
                'shop_id'        => $this->shopId,
                'sale_id'        => $this->linkedSaleId,
                'reason'         => $this->reason,
                'customer_name'  => $this->customerName,
                'customer_phone' => $this->customerPhone,
                'is_exchange'    => $this->isExchange,
                'is_wrong_item'  => $this->isWrongItem,
                'is_short'       => $this->isShort,
                'refund_method'  => $this->isExchange ? null : $this->refundMethod,
                'notes'          => $this->notes,
                'replacement_source'         => $this->isExchange ? $this->replacementSource : null,
                'fulfillment_method'         => $this->fulfillmentMethod,
                'fulfillment_transporter_id' => $this->fulfillmentTransporterId !== '' ? (int) $this->fulfillmentTransporterId : null,
                'fulfillment_notes'          => $this->fulfillmentNotes,
                // Only WHICH lines come back and how many: the server prices and checks everything
                'items'          => array_map(
                    fn ($l) => array_diff_key($l, array_flip(['estimate', 'pieces', 'group'])),
                    $this->buildLines()
                ),
            ], auth()->user());
        } catch (\DomainException $e) {
            $this->showConfirmation = false;
            $this->toast('error', $e->getMessage());
            return;
        } catch (\Throwable $e) {
            report($e);
            $this->showConfirmation = false;
            $this->toast('error', 'The return could not be saved. Nothing was changed - please try again.');
            return;
        }

        $this->savePhotos($return);

        $fromWarehouse = $return->replacement_source === 'warehouse';
        $next = $return->is_short
            ? ($return->is_exchange ? ' The missing pieces are given to the customer.' : '')
            : ($return->replacement_source === 'mixed_box'
            ? ' Swap them over in the box: stock stays as it is.'
            : ' The returned pieces wait under Returned Items: put them back in stock, sell them as is, send them to the warehouse, or dismiss them.');
        session()->flash('success', $return->approved_at
            ? "Return {$return->return_number} processed and approved." . $next
                . ($fromWarehouse ? " The warehouse will hand over the replacement. Pickup code: {$return->fulfillment_pickup_code}." : '')
            : "Return {$return->return_number} sent to the owner for approval. Nothing is refunded or restocked until it is approved."
                . ($fromWarehouse ? " Pickup code for the warehouse: {$return->fulfillment_pickup_code}." : ''));

        return redirect()->route('shop.returns.index');
    }

    /** Why this return will wait for the owner (same rules the server applies), or null. */
    public function getHoldNoticeProperty(): ?string
    {
        if (count($this->picks) === 0) {
            return null;
        }
        $settings = app(\App\Services\SettingsService::class);
        $value    = $this->returnValue();

        if (! $settings->allowSellerReturns()) {
            return 'The owner approves every return before it is refunded or restocked.';
        }
        if ($value > $settings->returnApprovalThreshold()) {
            return 'Above the approval limit of ' . number_format($settings->returnApprovalThreshold()) . ' RWF: the owner must approve before anything is refunded or restocked.';
        }
        $sale = $this->getLinkedSale();
        if ($sale && $this->remedy === 'money' && $this->refundMethod !== 'credit_balance'
            && ! in_array($this->refundMethod, app(ReturnService::class)->methodsUsedOnSale($sale), true)) {
            return 'This refund method is not how the customer paid: the owner must approve it.';
        }

        return null;
    }

    /** Refund methods to offer: the ones the sale used first, then the shop's enabled ones. */
    public function getRefundMethodOptionsProperty(): array
    {
        $settings = app(\App\Services\SettingsService::class);
        $labels   = ['cash' => 'Cash', 'mobile_money' => 'MoMo', 'card' => 'Card', 'bank_transfer' => 'Bank transfer'];
        $sale     = $this->getLinkedSale();
        $used     = $sale ? app(ReturnService::class)->methodsUsedOnSale($sale) : [];

        $options = [];
        foreach ($labels as $key => $label) {
            $enabled = match ($key) {
                'card'          => $settings->allowCardPayment(),
                'bank_transfer' => $settings->allowBankTransferPayment(),
                default         => true,
            };
            if ($enabled || in_array($key, $used, true)) {
                $options[$key] = ['label' => $label, 'paid_with' => in_array($key, $used, true)];
            }
        }

        return $options;
    }

    /** The shop's warehouse, if it has one (exchange replacements can come from there). */
    public function getShopWarehouseProperty(): ?\App\Models\Warehouse
    {
        $id = Shop::whereKey($this->shopId)->value('default_warehouse_id');

        return $id ? \App\Models\Warehouse::find($id) : null;
    }

    public function getTransportersProperty()
    {
        return \App\Models\Transporter::active()->orderBy('name')->get(['id', 'name', 'company_name']);
    }

    public function updatedReplacementSource(string $value): void
    {
        if (! in_array($value, ['shop', 'warehouse', 'mixed_box'], true) || ($value === 'warehouse' && ! $this->shopWarehouse)
            || ($value === 'mixed_box' && ! $this->isWrongItem && ! $this->isShort)) {
            $this->replacementSource = 'shop';
        }
        // The other place has different stock: choose again
        foreach (array_keys($this->picks) as $key) {
            $this->picks[$key]['replacement_product_id'] = null;
        }
    }

    /** Products that can be handed over in an exchange (in stock where it comes from, sold at this shop). */
    public function getReplacementOptionsProperty(): array
    {
        if (! $this->isExchange) {
            return [];
        }
        $shop = Shop::find($this->shopId);
        $fromWarehouse = $this->replacementSource === 'warehouse' && $this->shopWarehouse;

        $rows = \Illuminate\Support\Facades\DB::table('boxes')
            ->join('products', 'products.id', '=', 'boxes.product_id')
            ->where('boxes.location_type', $fromWarehouse ? 'warehouse' : 'shop')
            ->where('boxes.location_id', $fromWarehouse ? $this->shopWarehouse->id : $this->shopId)
            ->whereIn('boxes.status', ['full', 'partial'])->where('boxes.items_remaining', '>', 0)
            ->where('products.is_active', true)
            ->groupBy('products.id', 'products.name', 'products.sku', 'products.category_id', 'products.items_per_box')
            ->orderBy('products.name')
            ->selectRaw("products.id, products.name, products.sku, products.category_id, products.items_per_box,
                SUM(boxes.items_remaining) as pieces,
                COUNT(*) FILTER (WHERE boxes.status = 'full') as sealed,
                COALESCE(SUM(boxes.items_remaining) FILTER (WHERE boxes.status = 'partial'), 0) as loose,
                array_to_string(array_agg(boxes.items_remaining ORDER BY boxes.items_remaining DESC) FILTER (WHERE boxes.status = 'partial'), ',') as opened")
            ->limit(400)->get();
        $settings = app(\App\Services\SettingsService::class);

        // Box-only products: loose pieces only come out of opened boxes, so say how many there are
        return $rows->filter(fn ($r) => ! $shop || $shop->sellsCategory($r->category_id ? (int) $r->category_id : null))
            ->map(fn ($r) => [
                'id' => (int) $r->id, 'name' => $r->name, 'sku' => (string) $r->sku, 'pieces' => (int) $r->pieces, 'loose' => (int) $r->loose,
                'ipb'    => max(1, (int) $r->items_per_box),
                'sealed' => (int) $r->sealed,
                // pieces left in each opened box, biggest first
                'opened' => $r->opened ? array_map('intval', explode(',', $r->opened)) : [],
                'box_only' => ! $settings->categoryAllowsIndividualSales($r->category_id ? (int) $r->category_id : null),
            ])
            ->values()->all();
    }

    protected function toast(string $type, string $message): void
    {
        $this->dispatch('notification', ['type' => $type, 'message' => $message]);
    }

    protected function returnValue(): int
    {
        return $this->pickTotals()['refund'];
    }

    /** What the customer gets back (an estimate: the server prices the real refund). */
    public function getEstimatedRefund(): int
    {
        if ($this->isExchange || count($this->picks) === 0) {
            return 0;
        }

        return $this->returnValue();
    }

    public function getSaleAgeDays()
    {
        $sale = $this->getLinkedSale();
        return $sale ? $sale->sale_date->diffInDays(now()) : 0;
    }

    public function render()
    {
        // Load the linked sale fresh for the view (not stored as public property)
        $linkedSale = $this->getLinkedSale();
        $groups     = $this->groupsFor($linkedSale);

        return view('livewire.shop.returns.process-return', [
            'linkedSale' => $linkedSale,
            'saleAgeDays' => $this->getSaleAgeDays(),
            'returnReasons' => ReturnReason::cases(),
            'groups' => $groups,
            'totals' => $this->pickTotals($groups),
        ]);
    }
}
