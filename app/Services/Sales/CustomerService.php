<?php

namespace App\Services\Sales;

use App\Models\Customer;
use App\Services\AuditLogger;

class CustomerService
{
    /**
     * This shop's customer with that phone, or null.
     */
    public function findByPhone(string $phone, int $shopId): ?Customer
    {
        return Customer::forShop($shopId)->where('phone', Customer::normalisePhone($phone))->first();
    }

    /**
     * Create a new customer record.
     */
    public function create(array $data, ?int $shopId = null): Customer
    {
        $customer = Customer::create([
            'name'          => $data['name'],
            'phone'         => $data['phone'],
            'email'         => $data['email'] ?? null,
            'notes'         => $data['notes'] ?? null,
            'registered_by' => auth()->id(),
            'shop_id'       => $shopId,
        ]);

        // Customers carry credit, so who registered one, and with which phone, is audit material
        AuditLogger::log([
            'action'            => 'customer_registered',
            'module'            => 'customers',
            'entity'            => $customer,
            'entity_identifier' => $customer->name,
            'new_values'        => ['name' => $customer->name, 'phone' => $customer->phone, 'email' => $customer->email, 'shop_id' => $shopId],
        ]);

        return $customer;
    }

    /**
     * Mark a sale as made to this customer and optionally extend credit.
     * Called inside the sale transaction.
     */
    public function recordSalePurchase(Customer $customer, int $creditAmount = 0, ?int $shopId = null): void
    {
        $customer->update(['last_purchase_at' => now()]);

        if ($creditAmount > 0) {
            if (! $shopId) {
                throw new \InvalidArgumentException('Credit must be attached to the shop that gave it.');
            }
            // Credit belongs to the shop that gave it (customer_shop_balances)
            app(CustomerCreditLedger::class)->extend($customer, $shopId, $creditAmount);
        }
    }
}
