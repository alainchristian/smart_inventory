<?php

namespace Tests\Feature\Reports;

use App\Livewire\Owner\Finance\ChannelBalances;
use App\Livewire\Owner\Reports\DailyReport as OwnerDailyReport;
use App\Livewire\Shop\Reports\DailyReport as ShopDailyReport;
use App\Models\ChannelBalanceEntry;
use App\Models\DailySession;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** "Where the money is" on the owner and shop Daily Report, print, PDF and its entry page. */
class MoneyTrailScreensTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopId;
    private User $owner;
    private User $manager;
    private string $date = '2020-07-15';

    protected function setUp(): void
    {
        parent::setUp();
        $u = uniqid();
        $this->shopId = DB::table('shops')->insertGetId(['name' => "Screen $u", 'code' => 'S' . substr($u, -8), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->owner = User::forceCreate(['name' => 'Owner', 'email' => "o$u@example.test", 'password' => 'x', 'role' => 'owner', 'is_active' => true, 'must_change_password' => false]);
        $this->manager = User::forceCreate(['name' => 'Mgr', 'email' => "m$u@example.test", 'password' => 'x', 'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $this->shopId, 'is_active' => true, 'must_change_password' => false]);

        DailySession::forceCreate([
            'shop_id' => $this->shopId, 'session_date' => $this->date, 'opening_balance' => 5000, 'opened_by' => $this->owner->id,
            'opened_at' => $this->date . ' 05:00:00', 'status' => 'closed', 'closed_by' => $this->owner->id, 'closed_at' => $this->date . ' 16:00:00',
            'expected_cash' => 5000, 'actual_cash_counted' => 5000, 'cash_variance' => 0, 'cash_retained' => 5000,
        ]);
        ChannelBalanceEntry::create(['channel' => 'momo', 'kind' => 'count', 'entry_date' => '2020-07-14', 'amount' => 70000, 'recorded_by' => $this->owner->id]);
    }

    public function test_owner_report_shows_it_right_after_the_summary(): void
    {
        $html = Livewire::actingAs($this->owner)->test(OwnerDailyReport::class)
            ->set('locationFilter', 'shop:' . $this->shopId)->set('dateFrom', $this->date)->set('dateTo', $this->date)
            ->assertSee('Where the money is')->assertDontSee('All locations')->assertDontSee('Record a real balance')
            ->html();

        // All locations: the table ends with the section that carries the real balance
        Livewire::actingAs($this->owner)->test(OwnerDailyReport::class)
            ->set('locationFilter', 'all')->set('dateFrom', $this->date)->set('dateTo', $this->date)
            ->assertSee('All locations')->assertSee('70,000')->assertSee('Record a real balance');

        $summary = strpos($html, '>Summary</div>');
        $trail   = strpos($html, 'Where the money is');
        $sold    = strpos($html, '>Sold by Product</div>');
        $this->assertTrue($summary !== false && $summary < $trail && $trail < $sold, 'order: Summary, Where the money is, Sold by Product');
    }

    public function test_owner_all_shops_has_a_total_and_a_block_per_shop_with_activity(): void
    {
        $other = DB::table('shops')->insertGetId(['name' => 'Other ' . uniqid(), 'code' => 'O' . substr(uniqid(), -8), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DailySession::forceCreate([
            'shop_id' => $other, 'session_date' => $this->date, 'opening_balance' => 100, 'opened_by' => $this->owner->id, 'opened_at' => $this->date . ' 05:00:00',
            'status' => 'closed', 'closed_by' => $this->owner->id, 'closed_at' => $this->date . ' 16:00:00', 'expected_cash' => 100, 'actual_cash_counted' => 100, 'cash_variance' => 0, 'cash_retained' => 100,
        ]);

        $trail = Livewire::actingAs($this->owner)->test(OwnerDailyReport::class)
            ->set('locationFilter', 'all')->set('dateFrom', $this->date)->set('dateTo', $this->date)
            ->viewData('moneyTrail');

        $this->assertNotNull($trail['total']);
        $this->assertArrayHasKey($this->shopId, $trail['shops']);
        $this->assertArrayHasKey($other, $trail['shops']);
        $this->assertSame(5100, $trail['total']['channels']['cash']['closing']);
    }

    public function test_shop_report_shows_it_without_owner_links(): void
    {
        $html = Livewire::actingAs($this->manager)->test(ShopDailyReport::class)
            ->set('dateFrom', $this->date)->set('dateTo', $this->date)
            ->assertSee('Where the money is')->assertDontSee('70,000')->assertDontSee('Record a real balance')
            ->html();
        $this->assertStringNotContainsString(route('owner.finance.balances'), $html);
    }

    public function test_print_and_pdf_start_with_all_locations_and_drop_the_explanations(): void
    {
        $other = DB::table('shops')->insertGetId(['name' => 'Other ' . uniqid(), 'code' => 'O' . substr(uniqid(), -8), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DailySession::forceCreate([
            'shop_id' => $other, 'session_date' => $this->date, 'opening_balance' => 100, 'opened_by' => $this->owner->id, 'opened_at' => $this->date . ' 05:00:00',
            'status' => 'closed', 'closed_by' => $this->owner->id, 'closed_at' => $this->date . ' 16:00:00', 'expected_cash' => 100, 'actual_cash_counted' => 100, 'cash_variance' => 0, 'cash_retained' => 100,
        ]);
        $q = ['date_from' => $this->date, 'date_to' => $this->date, 'shop' => 'all'];

        $html = $this->actingAs($this->owner)->get(route('owner.reports.daily.print', $q))->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'Screen '), strpos($html, 'All locations'));
        $this->assertStringNotContainsString('Cash is checked by the count at close', $html);
        $this->assertStringNotContainsString('in transit (not counted)', $html);

        $pdf = $this->actingAs($this->owner)->get(route('owner.reports.daily.print', $q));
        $data = collect(['summary', 'cashRegister', 'position', 'isAllShops', 'shopName', 'dateFrom', 'dateTo', 'viewMode', 'reconciliation', 'comparison', 'checks', 'generatedBy', 'inventorySnapshot', 'moneyTrail'])
            ->mapWithKeys(fn ($k) => [$k => $pdf->viewData($k)])->all();
        $data['shop'] = $data['shopName'];
        $pdfHtml = view('pdf.daily-report', $data)->render();
        $this->assertLessThan(strpos($pdfHtml, 'Screen '), strpos($pdfHtml, 'All locations'));
        $this->assertStringNotContainsString('One table, a section per location', $pdfHtml);
        $this->assertStringNotContainsString('in transit (not counted)', $pdfHtml);
    }

    public function test_print_and_pdf_carry_it_for_the_summary_only(): void
    {
        $q = ['date_from' => $this->date, 'date_to' => $this->date];

        $this->actingAs($this->owner)->get(route('owner.reports.daily.print', $q + ['shop' => 'shop:' . $this->shopId]))
            ->assertOk()->assertSee('Where the money is');
        $this->actingAs($this->manager)->get(route('shop.reports.daily.print', $q))
            ->assertOk()->assertSee('Where the money is');
        $this->actingAs($this->owner)->get(route('owner.reports.daily.pdf', $q + ['shop' => 'shop:' . $this->shopId]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->owner)->get(route('owner.reports.daily.print', $q + ['shop' => 'shop:' . $this->shopId, 'view' => 'transactions']))
            ->assertOk()->assertDontSee('Where the money is');
    }

    public function test_owner_records_and_removes_entries(): void
    {
        Livewire::actingAs($this->owner)->test(ChannelBalances::class)
            ->set('channel', 'momo')->set('kind', 'owner_withdrawal')
            ->set('entryDate', '2020-07-15')->set('amount', '5000')->set('note', 'School fees')
            ->call('save')->assertHasNoErrors();

        $entry = ChannelBalanceEntry::where('kind', 'owner_withdrawal')->firstOrFail();
        $this->assertSame(5000, $entry->amount);
        $this->assertDatabaseHas('activity_logs', ['action' => 'channel_balance_recorded']);

        Livewire::actingAs($this->owner)->test(ChannelBalances::class)
            ->call('askRemove', $entry->id)->call('remove')->assertHasErrors('removeReason')
            ->set('removeReason', 'Entered twice')->call('remove')->assertHasNoErrors();
        $this->assertSoftDeleted('channel_balance_entries', ['id' => $entry->id]);
    }

    public function test_entries_are_checked(): void
    {
        $c = Livewire::actingAs($this->owner)->test(ChannelBalances::class);

        $c->set('kind', 'count')->set('amount', '-5')->call('save')->assertHasErrors('amount');
        $c->set('kind', 'owner_withdrawal')->set('amount', '0')->call('save')->assertHasErrors('amount');
        $c->set('kind', 'count')->set('amount', '100')->set('entryDate', now()->addDays(3)->toDateString())->call('save')->assertHasErrors('entryDate');
        // an adjustment may be negative
        $c->set('kind', 'adjustment')->set('amount', '-300')->set('entryDate', '2020-07-15')->call('save')->assertHasNoErrors();
        $this->assertSame(-300, ChannelBalanceEntry::where('kind', 'adjustment')->value('amount'));
    }

    public function test_only_the_owner_can_open_the_entry_page(): void
    {
        $this->actingAs($this->owner)->get(route('owner.finance.balances'))->assertOk()->assertSee('MoMo');
        $this->actingAs($this->manager)->get(route('owner.finance.balances'))->assertForbidden();
    }
}
