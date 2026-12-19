<?php

namespace Tests\Feature\DayClose;

use App\Livewire\Shop\DayClose\EditEntry;
use App\Livewire\Shop\DayClose\SessionActivityFeed;
use App\Models\ActivityLog;
use App\Models\Alert;
use App\Models\BankDeposit;
use App\Models\DailySession;
use App\Models\Expense;
use App\Models\OwnerWithdrawal;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Changing an expense, withdrawal or bank deposit of an open day. */
class EditEntryTest extends TestCase
{
    use DatabaseTransactions;

    private User $manager;
    private User $owner;
    private DailySession $session;
    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();

        $u = uniqid();
        $now = now();
        $shopId = DB::table('shops')->insertGetId([
            'name' => "Edit Test $u", 'code' => 'E' . substr($u, -8), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $user = fn (string $role, ?string $type, ?int $id) => User::forceCreate([
            'name' => ucfirst($role), 'email' => $role . uniqid() . '@example.test', 'password' => 'x',
            'role' => $role, 'location_type' => $type, 'location_id' => $id, 'is_active' => true,
        ]);
        $this->manager = $user('shop_manager', 'shop', $shopId);
        $this->owner = $user('owner', null, null);
        $this->session = DailySession::forceCreate([
            'shop_id' => $shopId, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 50000, 'opened_by' => $this->manager->id, 'opened_at' => $now,
        ]);
        $this->categoryId = DB::table('expense_categories')->insertGetId([
            'name' => "Transport $u", 'applies_to' => 'both', 'is_active' => true, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function expense(int $amount = 10000): Expense
    {
        return Expense::create([
            'daily_session_id' => $this->session->id, 'expense_category_id' => $this->categoryId, 'amount' => $amount,
            'description' => 'Moto', 'payment_method' => 'cash', 'recorded_by' => $this->manager->id, 'recorded_at' => now(),
        ]);
    }

    private function edit(string $type, int $id, ?User $as = null)
    {
        return Livewire::actingAs($as ?? $this->manager)
            ->test(EditEntry::class, ['dailySessionId' => $this->session->id])
            ->dispatch('dc-edit', type: $type, id: $id);
    }

    private function amountAlerts(): int
    {
        return Alert::where('title', 'Amount Changed')->where('user_id', $this->owner->id)->count();
    }

    public function test_a_manager_changing_an_amount_tells_the_owner(): void
    {
        $expense = $this->expense();

        $this->edit('expense', $expense->id)
            ->assertSet('amount', '10000')
            ->set('amount', '15000')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('expense-updated');

        $this->assertSame(15000, (int) $expense->fresh()->amount);
        $this->assertSame(1, $this->amountAlerts());
        $log = ActivityLog::where('action', 'cash_entry_amount_changed')->where('entity_id', $expense->id)->firstOrFail();
        $this->assertSame('Expense 10,000 → 15,000 RWF', $log->entity_identifier);
    }

    public function test_other_changes_and_the_owners_own_changes_alert_nobody(): void
    {
        $expense = $this->expense();

        $this->edit('expense', $expense->id)->set('text', 'Moto to the bank')->call('save')->assertHasNoErrors();
        $this->edit('expense', $expense->id, $this->owner)->set('amount', '12000')->call('save')->assertHasNoErrors();

        $this->assertSame('Moto to the bank', $expense->fresh()->description);
        $this->assertSame(0, $this->amountAlerts());
    }

    public function test_an_amount_cannot_go_above_the_money_there(): void
    {
        $withdrawal = OwnerWithdrawal::create([
            'daily_session_id' => $this->session->id, 'shop_id' => $this->session->shop_id, 'amount' => 10000,
            'reason' => 'Owner', 'method' => 'cash', 'recorded_by' => $this->manager->id, 'recorded_at' => now(),
        ]);

        $this->edit('withdrawal', $withdrawal->id)->set('amount', '50001')->call('save')->assertHasErrors('amount');
        $this->assertSame(10000, (int) $withdrawal->fresh()->amount);

        // MoMo has nothing; in cash its own 10,000 counts as available
        $this->edit('withdrawal', $withdrawal->id)->set('channel', 'mobile_money')->call('save')->assertHasErrors('amount');
        $this->edit('withdrawal', $withdrawal->id)->set('amount', '50000')->call('save')->assertHasNoErrors();
        $this->assertSame(50000, (int) $withdrawal->fresh()->amount);
    }

    public function test_a_deposit_can_be_edited_from_the_register(): void
    {
        $deposit = BankDeposit::create([
            'daily_session_id' => $this->session->id, 'shop_id' => $this->session->shop_id, 'amount' => 20000,
            'source' => 'cash', 'deposited_by' => $this->manager->id, 'deposited_at' => now(),
        ]);

        Livewire::actingAs($this->manager)->test(SessionActivityFeed::class, ['dailySessionId' => $this->session->id])
            ->assertSeeHtml("dc-edit', { type: 'deposit', id: {$deposit->id} }");

        $this->edit('deposit', $deposit->id)->set('amount', '30000')->set('reference', 'SLIP-9')->call('save')->assertHasNoErrors();
        $this->assertSame(30000, (int) $deposit->fresh()->amount);
        $this->assertSame('SLIP-9', $deposit->fresh()->bank_reference);
        $this->assertSame(1, $this->amountAlerts());
    }

    public function test_a_closed_day_and_the_auto_shortage_cannot_be_edited(): void
    {
        $expense = $this->expense();
        $shortage = $this->expense(500);
        DB::table('expenses')->where('id', $shortage->id)->update(['is_system_generated' => true]);

        $this->edit('expense', $shortage->id)->assertSet('entryId', null);

        $form = $this->edit('expense', $expense->id);
        DB::table('daily_sessions')->where('id', $this->session->id)->update(['status' => 'closed']);
        $form->set('amount', '1')->call('save')->assertHasErrors('amount');
        $this->assertSame(10000, (int) $expense->fresh()->amount);
    }
}
