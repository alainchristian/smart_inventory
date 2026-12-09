<?php

namespace Tests\Feature\Reports;

use App\Models\User;
use App\Services\DayClose\DailySessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** One row per customer, a column per channel; a split-paid sale counts once. */
class PaymentsByCustomerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_one_row_per_customer_with_a_column_per_channel(): void
    {
        $u = uniqid();
        $shop = DB::table('shops')->insertGetId(['name' => "P $u", 'code' => 'P' . substr($u, -8), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $seller = User::forceCreate(['name' => 'S', 'email' => "s$u@example.test", 'password' => 'x', 'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $shop]);

        $sale = function (string $customer, array $pay) use ($shop, $seller, $u) {
            $total = array_sum($pay);
            $id = DB::table('sales')->insertGetId(['sale_number' => 'PC-' . uniqid(), 'shop_id' => $shop, 'sold_by' => $seller->id, 'sale_date' => now(), 'subtotal' => $total, 'total' => $total,
                'payment_method' => array_key_first($pay), 'type' => 'individual_items', 'customer_name' => $customer, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($pay as $m => $a) {
                DB::table('sale_payments')->insert(['sale_id' => $id, 'payment_method' => $m, 'amount' => $a, 'created_at' => now(), 'updated_at' => now()]);
            }
        };
        $sale('ANNA', ['cash' => 1000, 'mobile_money' => 2000]);   // split sale: one sale
        $sale('ANNA', ['cash' => 500]);
        $sale('BOB', ['bank_transfer' => 4000]);
        $sale('BOB', ['credit' => 9000]);                           // credit is not money received

        $day = business_today()->toDateString();
        $rows = collect(app(DailySessionService::class)->computeRangeSummary($shop, $day, $day)['payments_by_customer'])->keyBy('customer_name');

        $this->assertSame(['cash' => 1500, 'momo' => 2000, 'card' => 0, 'bank' => 0, 'total' => 3500, 'sales_count' => 2],
            collect($rows['ANNA'])->only(['cash', 'momo', 'card', 'bank', 'total', 'sales_count'])->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['bank' => 4000, 'total' => 4000, 'sales_count' => 1],
            collect($rows['BOB'])->only(['bank', 'total', 'sales_count'])->map(fn ($v) => (int) $v)->all());
    }
}
