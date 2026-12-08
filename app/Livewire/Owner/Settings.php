<?php

namespace App\Livewire\Owner;

use App\Models\Category;
use App\Services\SettingsService;
use Livewire\Component;

class Settings extends Component
{
    // Sales
    public bool  $allowIndividualItemSales  = true;
    public array $individualSaleCategoryIds = [];

    // Returns
    public bool $allowSellerReturns       = true;
    public int  $returnApprovalThreshold  = 100000;
    public int  $returnedItemsAlertDays   = 3;
    public int  $maxReturnDays            = 30;

    // Credit
    public bool $allowCreditSales       = true;
    public bool $creditRequiresCustomer = true;
    public int  $maxCreditPerCustomer   = 0;
    public int  $overdueCreditDays      = 14;

    // Price
    public bool $allowPriceOverride       = true;
    public int  $priceOverrideThreshold   = 20;

    // Payment methods
    public bool $allowCardPayment         = false;
    public bool $allowBankTransferPayment = false;

    // Inventory policy
    public int $lowStockBoxesShop      = 2;
    public int $lowStockBoxesWarehouse = 5;

    // Fulfillment
    public string $fulfillmentDispatchMethod = 'queue';
    public bool   $fulfillmentRequireSignature = true;
    public bool   $transferRequireSignature    = true;
    public int    $transferAlertPackHours      = 24;
    public int    $transferAlertTransitHours   = 48;
    public int    $transferAlertReceiveHours   = 12;

    // Localization
    public bool   $multilingualEnabled = false;
    public string $defaultLocale       = 'en';

    public function mount(): void
    {
        if (!auth()->user()->isOwner() && !auth()->user()->isAdmin()) abort(403);

        $svc = app(SettingsService::class);

        $this->allowIndividualItemSales  = $svc->allowIndividualItemSales();
        $this->individualSaleCategoryIds = $svc->individualSaleCategoryIds();
        $this->allowSellerReturns        = $svc->allowSellerReturns();
        $this->returnApprovalThreshold   = $svc->returnApprovalThreshold();
        $this->returnedItemsAlertDays    = $svc->returnedItemsAlertDays();
        $this->maxReturnDays             = $svc->maxReturnDays();
        $this->allowCreditSales          = $svc->allowCreditSales();
        $this->creditRequiresCustomer    = $svc->creditRequiresCustomer();
        $this->maxCreditPerCustomer      = $svc->maxCreditPerCustomer();
        $this->overdueCreditDays         = $svc->overdueCreditDays();
        $this->allowPriceOverride        = $svc->allowPriceOverride();
        $this->priceOverrideThreshold    = $svc->priceOverrideThreshold();
        $this->allowCardPayment          = $svc->allowCardPayment();
        $this->allowBankTransferPayment  = $svc->allowBankTransferPayment();
        $this->lowStockBoxesShop         = $svc->lowStockBoxesShop();
        $this->lowStockBoxesWarehouse    = $svc->lowStockBoxesWarehouse();
        $this->fulfillmentDispatchMethod = $svc->fulfillmentDispatchMethod();
        $this->fulfillmentRequireSignature = $svc->fulfillmentRequireSignature();
        $this->transferRequireSignature    = $svc->transferRequireSignature();
        $this->transferAlertPackHours      = $svc->transferAlertPackHours();
        $this->transferAlertTransitHours   = $svc->transferAlertTransitHours();
        $this->transferAlertReceiveHours   = $svc->transferAlertReceiveHours();
        $this->multilingualEnabled       = $svc->multilingualEnabled();
        $this->defaultLocale             = $svc->defaultLocale();
    }

    public function save(): void
    {
        $this->validate([
            'returnApprovalThreshold' => 'required|integer|min:0',
            'returnedItemsAlertDays'  => 'required|integer|min:1|max:90',
            'maxReturnDays'           => 'required|integer|min:0',
            'maxCreditPerCustomer'    => 'required|integer|min:0',
            'overdueCreditDays'       => 'required|integer|min:0|max:365',
            'priceOverrideThreshold'  => 'required|integer|min:1|max:100',
            'lowStockBoxesShop'       => 'required|integer|min:1',
            'lowStockBoxesWarehouse'  => 'required|integer|min:1',
            'fulfillmentDispatchMethod' => 'required|in:scan,queue',
            'defaultLocale'           => 'required|in:' . implode(',', \App\Http\Middleware\SetLocale::AVAILABLE),
        ]);

        $svc = app(SettingsService::class);

        $svc->set('allow_individual_item_sales',  $this->allowIndividualItemSales);
        $svc->set('individual_sale_category_ids', $this->individualSaleCategoryIds);
        $svc->set('allow_seller_returns',         $this->allowSellerReturns);
        $svc->set('return_approval_threshold',    $this->returnApprovalThreshold);
        $svc->set('returned_items_alert_days',    $this->returnedItemsAlertDays);
        $svc->set('max_return_days',              $this->maxReturnDays);
        $svc->set('allow_credit_sales',           $this->allowCreditSales);
        $svc->set('credit_requires_customer',     $this->creditRequiresCustomer);
        $svc->set('max_credit_per_customer',      $this->maxCreditPerCustomer);
        $svc->set('overdue_credit_days',          $this->overdueCreditDays);
        $svc->set('allow_price_override',         $this->allowPriceOverride);
        $svc->set('price_override_threshold',     $this->priceOverrideThreshold);
        $svc->set('allow_card_payment',           $this->allowCardPayment);
        $svc->set('allow_bank_transfer_payment',  $this->allowBankTransferPayment);
        $svc->set('low_stock_boxes_shop',         $this->lowStockBoxesShop);
        $svc->set('low_stock_boxes_warehouse',    $this->lowStockBoxesWarehouse);
        $svc->set('fulfillment_dispatch_method',  $this->fulfillmentDispatchMethod);
        $svc->set('fulfillment_require_signature', $this->fulfillmentRequireSignature);
        $svc->set('transfer_require_signature',   $this->transferRequireSignature);
        $svc->set('transfer_alert_pack_hours',    max(1, min(720, (int) $this->transferAlertPackHours)));
        $svc->set('transfer_alert_transit_hours', max(1, min(720, (int) $this->transferAlertTransitHours)));
        $svc->set('transfer_alert_receive_hours', max(1, min(720, (int) $this->transferAlertReceiveHours)));
        $svc->set('multilingual_enabled',         $this->multilingualEnabled);
        $svc->set('default_locale',               $this->defaultLocale);

        $this->dispatch('notification', [
            'type'    => 'success',
            'message' => 'Settings saved successfully',
        ]);
        $this->dispatch('settings-saved');
    }

    public function toggleCategory(int $categoryId): void
    {
        if (in_array($categoryId, $this->individualSaleCategoryIds)) {
            $this->individualSaleCategoryIds = array_values(
                array_filter($this->individualSaleCategoryIds, fn ($id) => $id !== $categoryId)
            );
        } else {
            $this->individualSaleCategoryIds[] = $categoryId;
        }
    }

    public function render()
    {
        return view('livewire.owner.settings', [
            'categories' => Category::with('parent')
                ->orderBy('name')
                ->get(),
        ]);
    }
}
