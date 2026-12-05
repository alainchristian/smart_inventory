<?php

namespace Tests\Feature\DayClose;

use App\Livewire\Shop\DayClose\AddBankDeposit;
use App\Livewire\Shop\DayClose\AddExpense;
use App\Livewire\Shop\DayClose\AddWithdrawal;
use App\Models\BankDeposit;
use App\Models\DailySession;
use App\Models\Expense;
use App\Models\OwnerWithdrawal;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Several expenses / withdrawals / deposits entered together and saved at once. */
class SeveralEntriesTest extends TestCase
{
    use DatabaseTransactions;

    private User $manager;
    private DailySession $session;
    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();

        $u = uniqid();
        $now = now();
        $shopId = DB::table('shops')->insertGetId([
            'name' => "Rows Test $u", 'code' => 'M' . substr($u, -8), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->manager = User::forceCreate([
            'name' => 'Rows Tester', 'email' => "rows$u@example.test", 'password' => 'x',
            'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $shopId,
        ]);
        $this->session = DailySession::forceCreate([
            'shop_id' => $shopId, 'session_date' => business_today()->toDateString(), 'status' => 'open',
            'opening_balance' => 50000, 'opened_by' => $this->manager->id, 'opened_at' => $now,
        ]);
        $this->categoryId = DB::table('expense_categories')->insertGetId([
            'name' => "Transport $u", 'applies_to' => 'both', 'is_active' => true, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    /** Mount a form and fill one row per array given. */
    private function form(string $component, array $rows)
    {
        $form = Livewire::actingAs($this->manager)->test($component, ['dailySessionId' => $this->session->id, 'inDrawer' => true]);

        foreach ($rows as $i => $fields) {
            if ($i > 0) {
                $form->call('addRow');
            }
            $key = array_key_last($form->get('rows'));
            foreach ($fields as $field => $value) {
                $form->set("rows.$key.$field", (string) $value);
            }
        }

        return $form;
    }

    private function expense(int $amount): array
    {
        return ['categoryId' => $this->categoryId, 'amount' => $amount];
    }

    public function test_several_expenses_are_saved_together(): void
    {
        $form = $this->form(AddExpense::class, [$this->expense(10000), $this->expense(5000)])
            ->assertSee('Save 2 expenses')
            ->assertSee('35,000')            // cash left after both
            ->call('addRow')                 // a third left untouched is ignored
            ->call('saveExpenses')
            ->assertHasNoErrors()
            ->assertDispatched('expense-added');

        $saved = Expense::where('daily_session_id', $this->session->id)->orderBy('amount')->get();
        $this->assertSame([5000, 10000], $saved->map(fn ($e) => (int) $e->amount)->all());
        $this->assertCount(1, $form->get('rows'));
        // The description was filled from the category
        $this->assertStringStartsWith('Transport', $saved->first()->description);
    }

    public function test_description_and_receipt_are_hidden_until_asked_for(): void
    {
        $form = $this->form(AddExpense::class, [$this->expense(1000)])
            ->assertSee('Show description')
            ->assertDontSeeHtml('aria-label="Description"')
            ->assertDontSeeHtml('aria-label="Receipt number"')
            ->toggle('showReceipt')
            ->assertSeeHtml('aria-label="Receipt number"')
            ->assertDontSeeHtml('aria-label="Description"');

        // A blanked, hidden description is shown again so it can be fixed
        $key = array_key_first($form->get('rows'));
        $form->set("rows.$key.description", '')
            ->call('saveExpenses')
            ->assertHasErrors("rows.$key.description")
            ->assertSet('showDescription', true)
            ->assertSeeHtml('aria-label="Description"');
    }

    public function test_a_withdrawal_needs_a_reason_only_while_the_column_is_shown(): void
    {
        $form = $this->form(AddWithdrawal::class, [['amount' => 1000]])
            ->assertSee('Show reason')
            ->assertSee('Show MoMo reference')
            ->assertDontSeeHtml('aria-label="Reason"')
            ->toggle('showReason');
        $key = array_key_first($form->get('rows'));

        $form->call('saveWithdrawals')->assertHasErrors("rows.$key.reason");

        $this->travelTo(now()->startOfMinute());
        $form->toggle('showReason')->call('saveWithdrawals')->assertHasNoErrors();
        $this->assertSame(
            'Owner withdrawal ' . business_now()->format('d M Y H:i'),
            OwnerWithdrawal::where('daily_session_id', $this->session->id)->value('reason'),
        );
    }

    /** The view puts a default into the reason when an amount is focused. */
    public function test_a_prefilled_withdrawal_reason_is_restamped_and_alone_adds_nothing(): void
    {
        $this->travelTo(now()->startOfMinute());
        $shown = 'Owner withdrawal 01 Jan 2026 00:00';   // what the browser showed
        $prefill = ['reason' => $shown, 'autoReason' => $shown];

        $form = $this->form(AddWithdrawal::class, [['amount' => 1000] + $prefill])
            ->toggle('showReason')
            ->call('addRow');
        $second = array_key_last($form->get('rows'));

        // A second line with only the default in it is not something to save
        $form->set("rows.$second.reason", $shown)
            ->set("rows.$second.autoReason", $shown)
            ->assertDontSee('Save 2 withdrawals')
            ->call('saveWithdrawals')
            ->assertHasNoErrors();

        $this->assertSame(
            ['Owner withdrawal ' . business_now()->format('d M Y H:i')],
            OwnerWithdrawal::where('daily_session_id', $this->session->id)->pluck('reason')->all(),
        );
    }

    public function test_deposit_slip_and_notes_are_hidden_but_open_when_invalid(): void
    {
        $this->form(AddBankDeposit::class, [['amount' => 1000, 'notes' => str_repeat('a', 501)]])
            ->assertSee('Show slip / reference')
            ->assertDontSeeHtml('aria-label="Notes"')
            ->call('saveDeposits')
            ->assertSet('showNotes', true)
            ->assertSet('showSlip', false)
            ->assertSeeHtml('aria-label="Notes"');
    }

    public function test_a_new_line_needs_the_ones_above_filled_in(): void
    {
        $cases = [
            [AddExpense::class, ['categoryId' => $this->categoryId], ['amount' => 1000]],
            [AddWithdrawal::class, [], ['amount' => 1000]],
            [AddBankDeposit::class, [], ['amount' => 1000]],
        ];
        foreach ($cases as [$component, $partly, $rest]) {
            // Nothing, or only part of a line: no second line
            $form = $this->form($component, [$partly])->call('addRow');
            $this->assertCount(1, $form->get('rows'), $component);
            $form->assertSeeHtml('title="Fill in this line first"');

            $key = array_key_first($form->get('rows'));
            foreach ($rest as $field => $value) {
                $form->set("rows.$key.$field", (string) $value);
            }
            $form->call('addRow')
                ->assertDispatched('row-added')
                // The new, empty line is not counted as something to save
                ->assertDontSee('Save 2');
            $this->assertCount(2, $form->get('rows'), $component);
        }
    }

    public function test_one_bad_row_saves_nothing(): void
    {
        $form = $this->form(AddExpense::class, [$this->expense(10000), ['amount' => 2000]]);
        $second = array_key_last($form->get('rows'));

        $form->call('saveExpenses')
            ->assertHasErrors("rows.$second.categoryId")
            ->assertNotDispatched('expense-added');

        $this->assertSame(0, Expense::where('daily_session_id', $this->session->id)->count());
    }

    public function test_the_balance_has_to_cover_all_rows_together(): void
    {
        // Each fits in the 50,000 drawer; together they don't
        $form = $this->form(AddExpense::class, [$this->expense(30000), $this->expense(30000)]);
        $second = array_key_last($form->get('rows'));
        $form->call('saveExpenses')->assertHasErrors("rows.$second.amount");
        $this->assertSame(0, Expense::where('daily_session_id', $this->session->id)->count());

        $form = $this->form(AddWithdrawal::class, [
            ['amount' => 30000, 'reason' => 'A'], ['amount' => 30000, 'reason' => 'B'],
        ]);
        $second = array_key_last($form->get('rows'));
        $form->call('saveWithdrawals')->assertHasErrors("rows.$second.amount");
        $this->assertSame(0, OwnerWithdrawal::where('daily_session_id', $this->session->id)->count());

        $form = $this->form(AddBankDeposit::class, [['amount' => 30000], ['amount' => 30000]]);
        $second = array_key_last($form->get('rows'));
        $form->call('saveDeposits')->assertHasErrors("rows.$second.amount");
        $this->assertSame(0, BankDeposit::where('daily_session_id', $this->session->id)->count());
    }

    public function test_several_withdrawals_and_deposits(): void
    {
        $this->form(AddWithdrawal::class, [['amount' => 10000, 'reason' => 'School'], ['amount' => 5000, 'reason' => 'Food']])
            ->call('saveWithdrawals')->assertHasNoErrors()->assertDispatched('withdrawal-added');

        $this->form(AddBankDeposit::class, [['amount' => 20000, 'bankReference' => 'S1'], ['amount' => 15000, 'bankReference' => 'S2']])
            ->call('saveDeposits')->assertHasNoErrors()->assertDispatched('deposit-added');

        $this->assertSame(15000, (int) OwnerWithdrawal::where('daily_session_id', $this->session->id)->sum('amount'));
        $this->assertSame(35000, (int) BankDeposit::where('daily_session_id', $this->session->id)->sum('amount'));
    }

    public function test_a_row_can_be_removed_and_one_always_remains(): void
    {
        $form = $this->form(AddBankDeposit::class, [['amount' => 1000], ['amount' => 2000]]);
        [$first, $second] = array_keys($form->get('rows'));

        $form->call('removeRow', $first);
        $this->assertSame([$second], array_keys($form->get('rows')));
        $this->assertSame('2000', $form->get("rows.$second.amount"));

        $form->call('removeRow', $second);
        $this->assertCount(1, $form->get('rows'));
    }
}
