<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Every shop has its own customers.
 *
 * A customer record used to be one per phone number for the whole business.
 * It is now one per phone number PER SHOP: somebody who bought at two shops
 * gets an account at each, and each shop's sales, held sales, repayments,
 * write-offs, old credit and balance follow that shop's account.
 *
 * Customers with no shop and no history stay unassigned (shop_id null); only
 * the owner sees them until they are given a shop.
 *
 * Not reversible: accounts that were split can't be told apart from accounts
 * registered separately afterwards. Back up the database before running it.
 */
return new class extends Migration
{
    /** Tables that say which customer did something at which shop. */
    private const HISTORY = ['sales', 'held_sales', 'credit_repayments', 'credit_writeoffs', 'opening_credits'];

    public function up(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->dropUnique('customers_phone_unique'));

        $this->split();
        $this->normalisePhones();

        Schema::table('customers', fn (Blueprint $table) => $table->unique(['shop_id', 'phone'], 'customers_shop_phone_unique'));
    }

    public function down(): void
    {
        // The data split stays; only the per-shop uniqueness rule is dropped.
        Schema::table('customers', fn (Blueprint $table) => $table->dropUnique('customers_shop_phone_unique'));
    }

    /** Give each shop its own account. Safe to run again: a split customer has one shop left. */
    public function split(): void
    {
        $created = 0;
        $touched = [];

        foreach (DB::table('customers')->orderBy('id')->pluck('id') as $id) {
            $customer = DB::table('customers')->find($id);
            $shops    = $this->shopsOf($customer);

            if (! $shops) {
                continue; // nothing ties them to a shop
            }

            $home = $customer->shop_id ? (int) $customer->shop_id : $this->busiestShop($id, $shops);
            if (! $customer->shop_id) {
                DB::table('customers')->where('id', $id)->update(['shop_id' => $home]);
            }

            foreach (array_diff($shops, [$home]) as $shopId) {
                [$targetId, $isNew] = $this->accountAt($customer, $shopId);
                $created += $isNew ? 1 : 0;
                $this->move($id, $targetId, $shopId);
                $touched[$id] = true;
            }

            if (isset($touched[$id])) {
                $this->refreshDates($id);
            }
        }

        // Their balances changed, so overdue alerts are raised again from the new figures
        if ($touched) {
            DB::table('alerts')
                ->where('entity_type', 'Customer')->whereIn('entity_id', array_keys($touched))
                ->whereNull('resolved_at')
                ->update(['resolved_at' => now(), 'resolution_notes' => 'Customer split into one account per shop']);
        }

        Log::info('Customers split per shop', ['customers_split' => count($touched), 'accounts_created' => $created]);
    }

    private function shopsOf(object $customer): array
    {
        $shops = $customer->shop_id ? collect([$customer->shop_id]) : collect();

        foreach (['customer_shop_balances', ...self::HISTORY] as $table) {
            $shops = $shops->merge(
                DB::table($table)->where('customer_id', $customer->id)->whereNotNull('shop_id')->distinct()->pluck('shop_id')
            );
        }

        return $shops->map(fn ($s) => (int) $s)->unique()->values()->all();
    }

    /** For a customer registered nowhere: where they owe most, else where they bought last. */
    private function busiestShop(int $customerId, array $shops): int
    {
        $owing = DB::table('customer_shop_balances')->where('customer_id', $customerId)
            ->where('outstanding_balance', '>', 0)->orderByDesc('outstanding_balance')->value('shop_id');

        return (int) ($owing
            ?? DB::table('sales')->where('customer_id', $customerId)->whereNotNull('shop_id')->orderByDesc('sale_date')->value('shop_id')
            ?? $shops[0]);
    }

    /** The same person's account at $shopId: one already registered there, else a copy. */
    private function accountAt(object $customer, int $shopId): array
    {
        $phone = $this->digits($customer->phone);

        $existing = DB::table('customers')->where('shop_id', $shopId)->where('id', '!=', $customer->id)->get(['id', 'phone'])
            ->first(fn ($c) => $this->digits($c->phone) === $phone);

        if ($existing) {
            return [$existing->id, false];
        }

        $copy = (array) $customer;
        unset($copy['id']);

        return [DB::table('customers')->insertGetId(array_merge($copy, [
            'shop_id'             => $shopId,
            'total_credit_given'  => 0,
            'total_repaid'        => 0,
            'outstanding_balance' => 0,
            'last_purchase_at'    => null,
            'last_credit_at'      => null,
            'last_repayment_at'   => null,
        ])), true];
    }

    private function move(int $from, int $to, int $shopId): void
    {
        foreach (self::HISTORY as $table) {
            DB::table($table)->where('customer_id', $from)->where('shop_id', $shopId)->update(['customer_id' => $to]);
        }

        $row = DB::table('customer_shop_balances')->where('customer_id', $from)->where('shop_id', $shopId)->first();
        if ($row) {
            $held = DB::table('customer_shop_balances')->where('customer_id', $to)->where('shop_id', $shopId)->first();
            if ($held) {
                DB::table('customer_shop_balances')->where('id', $held->id)->update([
                    'total_credit_given'  => $held->total_credit_given + $row->total_credit_given,
                    'total_repaid'        => $held->total_repaid + $row->total_repaid,
                    'total_written_off'   => $held->total_written_off + $row->total_written_off,
                    'outstanding_balance' => $held->outstanding_balance + $row->outstanding_balance,
                    'last_credit_at'      => max($held->last_credit_at, $row->last_credit_at),
                    'last_repayment_at'   => max($held->last_repayment_at, $row->last_repayment_at),
                ]);
                DB::table('customer_shop_balances')->where('id', $row->id)->delete();
            } else {
                DB::table('customer_shop_balances')->where('id', $row->id)->update(['customer_id' => $to]);
            }

            // Moved by the difference, so anything never attributed to a shop stays put
            foreach (['total_credit_given', 'total_repaid', 'outstanding_balance'] as $column) {
                $amount = (int) $row->$column;
                if ($amount === 0) {
                    continue;
                }
                $have = (int) DB::table('customers')->where('id', $from)->value($column);
                DB::table('customers')->where('id', $from)->update([$column => max(0, $have - $amount)]);
                DB::table('customers')->where('id', $to)->increment($column, $amount);
            }
        }

        $this->refreshDates($to);
    }

    private function refreshDates(int $customerId): void
    {
        $balances = DB::table('customer_shop_balances')->where('customer_id', $customerId);

        DB::table('customers')->where('id', $customerId)->update([
            'last_purchase_at'  => DB::table('sales')->where('customer_id', $customerId)->max('sale_date'),
            'last_credit_at'    => (clone $balances)->max('last_credit_at'),
            'last_repayment_at' => (clone $balances)->max('last_repayment_at'),
        ]);
    }

    /** Save numbers as 07XXXXXXXX, unless the shop already has that number on another record. */
    private function normalisePhones(): void
    {
        foreach (DB::table('customers')->orderBy('id')->get(['id', 'shop_id', 'phone']) as $c) {
            $phone = $this->digits($c->phone);
            if ($phone === $c->phone) {
                continue;
            }
            $taken = DB::table('customers')->where('id', '!=', $c->id)->where('phone', $phone)
                ->where('shop_id', $c->shop_id)->exists();
            if (! $taken) {
                DB::table('customers')->where('id', $c->id)->update(['phone' => $phone]);
            }
        }
    }

    private function digits(string $phone): string
    {
        return \App\Models\Customer::normalisePhone($phone);
    }
};
