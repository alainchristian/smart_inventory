<?php

namespace Tests\Feature\DayClose;

use App\Livewire\Shop\DayClose\CloseWizard;
use App\Models\ChannelBalanceEntry;
use App\Models\DailySession;
use App\Models\User;
use App\Services\DayClose\DailySessionService;
use App\Services\DayClose\MoneyTrailService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** The shop manager enters what the MoMo phone shows while closing; it becomes the real balance. */
class CloseMomoBalanceTest extends TestCase
{
    use DatabaseTransactions;

    private int $shopId;
    private User $manager;
    private DailySession $session;

    protected function setUp(): void
    {
        parent::setUp();
        $u = uniqid();
        $this->shopId = DB::table('shops')->insertGetId(['name' => "Momo Close $u", 'code' => 'M' . substr($u, -8), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->manager = User::forceCreate(['name' => 'Closer', 'email' => "cl$u@example.test", 'password' => bcrypt('x'), 'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $this->shopId]);
        $this->session = app(DailySessionService::class)->openSession($this->manager, $this->shopId, 10000, business_today()->toDateString());

        $id = DB::table('sales')->insertGetId([
            'sale_number' => 'MC-' . uniqid(), 'shop_id' => $this->shopId, 'sold_by' => $this->manager->id, 'sale_date' => now(),
            'subtotal' => 30000, 'total' => 30000, 'payment_method' => 'mobile_money', 'type' => 'individual_items', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('sale_payments')->insert(['sale_id' => $id, 'payment_method' => 'mobile_money', 'amount' => 30000, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function wizardAtLastStep()
    {
        return Livewire::actingAs($this->manager)->test(CloseWizard::class, ['dailySessionId' => $this->session->id])
            ->call('nextStep')->call('nextStep')
            ->set('actualCashCounted', '10000')->call('nextStep')->assertSet('currentStep', 4);
    }

    public function test_the_field_is_offered_and_explains_what_to_enter(): void
    {
        $this->wizardAtLastStep()->assertSee('MoMo balance now')->assertSee('No real MoMo balance has been recorded yet');
    }

    public function test_the_balance_entered_at_close_is_saved_as_a_count_for_that_day(): void
    {
        $this->wizardAtLastStep()->set('momoBalance', '12500')->call('submitClose')->assertHasNoErrors();

        $entry = ChannelBalanceEntry::where('shop_id', $this->shopId)->where('channel', 'momo')->firstOrFail();
        $this->assertSame('count', $entry->kind);
        $this->assertSame(12500, $entry->amount);
        $this->assertSame(business_today()->toDateString(), $entry->entry_date->toDateString());
        $this->assertSame($this->manager->id, $entry->recorded_by);
        $this->assertSame(ChannelBalanceEntry::CLOSE_NOTE, $entry->note);
        $this->assertDatabaseHas('activity_logs', ['action' => 'channel_balance_recorded', 'entity_id' => $entry->id]);

        // The report starts from it
        $d = business_today()->toDateString();
        $momo = app(MoneyTrailService::class)->build($this->shopId, $d, $d)['shops'][$this->shopId]['channels']['momo'];
        $this->assertSame(12500, $momo['closing']);
    }

    public function test_leaving_it_blank_records_nothing(): void
    {
        $this->wizardAtLastStep()->call('submitClose')->assertHasNoErrors();
        $this->assertSame(0, ChannelBalanceEntry::where('shop_id', $this->shopId)->count());
    }

    public function test_a_negative_balance_is_refused_and_the_day_stays_open(): void
    {
        $this->wizardAtLastStep()->set('momoBalance', '-5')->call('submitClose')->assertHasErrors('momoBalance');
        $this->assertTrue($this->session->fresh()->isOpen());
    }

    public function test_reopening_the_day_removes_its_close_count_but_not_the_owners(): void
    {
        $this->wizardAtLastStep()->set('momoBalance', '12500')->call('submitClose');
        $owner = ChannelBalanceEntry::create(['shop_id' => $this->shopId, 'channel' => 'momo', 'kind' => 'owner_withdrawal',
            'entry_date' => business_today()->toDateString(), 'amount' => 700, 'recorded_by' => $this->manager->id]);

        app(DailySessionService::class)->reopenSession($this->session->fresh(), $this->manager, 'Wrong MoMo figure');

        $this->assertSame(0, ChannelBalanceEntry::where('kind', 'count')->where('shop_id', $this->shopId)->count());
        $this->assertNotNull(ChannelBalanceEntry::find($owner->id));
    }
}
