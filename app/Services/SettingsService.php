<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class SettingsService
{
    private const CACHE_KEY = 'app_settings';
    private const CACHE_TTL = 3600; // 1 hour

    public function get(string $key, mixed $default = null): mixed
    {
        $settings = $this->all();
        return $settings[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        // Previously a no-op when the row didn't exist yet — a key missing
        // from the settings table (e.g. never seeded) would silently fail
        // to save with no error, while the UI still reported success. Now
        // creates the row on first write, inferring its type from the PHP
        // value; an existing row keeps its established type.
        $setting = Setting::where('key', $key)->first();

        $type = $setting?->type ?? match (true) {
            is_bool($value)  => 'boolean',
            is_array($value) => 'json',
            is_int($value)   => 'integer',
            default          => 'string',
        };

        $serialized = match ($type) {
            'boolean' => $value ? 'true' : 'false',
            'json'    => json_encode($value),
            default   => (string) $value,
        };

        Setting::updateOrCreate(['key' => $key], ['value' => $serialized, 'type' => $type]);
        $this->clearCache();
    }

    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            return Setting::all()
                ->mapWithKeys(fn ($s) => [$s->key => $s->getTypedValue()])
                ->toArray();
        });
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    // ── Convenience helpers ───────────────────────────────────────────────

    public function allowIndividualItemSales(): bool
    {
        return (bool) $this->get('allow_individual_item_sales', true);
    }

    public function individualSaleCategoryIds(): array
    {
        return (array) $this->get('individual_sale_category_ids', []);
    }

    /**
     * THE rule for selling loose items (POS add/edit + SaleService all use it).
     * Opt-in: only the ticked categories may be sold by item — everything
     * else is sold by full box. Nothing ticked = everything by box. Ticking
     * a parent category covers its subcategories.
     */
    public function categoryAllowsIndividualSales(?int $categoryId): bool
    {
        if (! $categoryId || ! $this->allowIndividualItemSales()) {
            return false;
        }

        $allowed = array_map('intval', $this->individualSaleCategoryIds());
        if ($allowed === []) {
            return false;
        }

        // Walk up the category tree (guarding against cycles)
        $seen = [];
        for ($id = $categoryId; $id && ! isset($seen[$id]); $id = (int) \App\Models\Category::whereKey($id)->value('parent_id')) {
            if (in_array($id, $allowed, true)) {
                return true;
            }
            $seen[$id] = true;
        }

        return false;
    }

    public function allowSellerReturns(): bool
    {
        return (bool) $this->get('allow_seller_returns', true);
    }

    /** Days returned items may wait for a decision before a reminder. */
    public function returnedItemsAlertDays(): int
    {
        return max(1, (int) $this->get('returned_items_alert_days', 3));
    }

    public function returnApprovalThreshold(): int
    {
        return (int) $this->get('return_approval_threshold', 100000);
    }

    public function maxReturnDays(): int
    {
        return (int) $this->get('max_return_days', 30);
    }

    public function allowCreditSales(): bool
    {
        return (bool) $this->get('allow_credit_sales', true);
    }

    public function creditRequiresCustomer(): bool
    {
        return (bool) $this->get('credit_requires_customer', true);
    }

    public function maxCreditPerCustomer(): int
    {
        return (int) $this->get('max_credit_per_customer', 0);
    }

    public function priceOverrideThreshold(): int
    {
        return (int) $this->get('price_override_threshold', 20);
    }

    public function allowPriceOverride(): bool
    {
        return (bool) $this->get('allow_price_override', true);
    }

    public function allowCardPayment(): bool
    {
        return (bool) $this->get('allow_card_payment', false);
    }

    public function allowBankTransferPayment(): bool
    {
        return (bool) $this->get('allow_bank_transfer_payment', false);
    }

    public function overdueCreditDays(): int
    {
        return (int) $this->get('overdue_credit_days', 14);
    }

    public function lowStockBoxesShop(): int
    {
        return (int) $this->get('low_stock_boxes_shop', 2);
    }

    public function lowStockBoxesWarehouse(): int
    {
        return (int) $this->get('low_stock_boxes_warehouse', 5);
    }

    public function fulfillmentDispatchMethod(): string
    {
        return (string) $this->get('fulfillment_dispatch_method', 'queue');
    }

    /** Whether the person collecting a warehouse-direct order must sign on screen. */
    public function fulfillmentRequireSignature(): bool
    {
        return (bool) $this->get('fulfillment_require_signature', true);
    }

    /** Hours a transfer may wait to be packed / dispatched before an overdue alert. */
    public function transferAlertPackHours(): int
    {
        return max(1, (int) $this->get('transfer_alert_pack_hours', 24));
    }

    /** Hours on the road (when no expected arrival was given) before an overdue alert. */
    public function transferAlertTransitHours(): int
    {
        return max(1, (int) $this->get('transfer_alert_transit_hours', 48));
    }

    /** Hours between "arrived" and "received" before an overdue alert. */
    public function transferAlertReceiveHours(): int
    {
        return max(1, (int) $this->get('transfer_alert_receive_hours', 12));
    }

    public function transferRequireSignature(): bool
    {
        return (bool) $this->get('transfer_require_signature', true);
    }

    public function defaultLocale(): string
    {
        return (string) $this->get('default_locale', 'en');
    }

    public function multilingualEnabled(): bool
    {
        return (bool) $this->get('multilingual_enabled', false);
    }
}
