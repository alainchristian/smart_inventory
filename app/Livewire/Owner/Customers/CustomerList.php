<?php

namespace App\Livewire\Owner\Customers;

use App\Models\Customer;
use App\Models\Shop;
use App\Services\Sales\CustomerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Services\SettingsService;
use Livewire\Component;
use Livewire\WithPagination;

class CustomerList extends Component
{
    use WithPagination;

    public string $search = '';
    public bool $outstandingOnly = false;
    /** '' = every shop, a shop id, or 'none' (customers not yet given a shop) */
    public string $shopFilter = '';

    // ── Drawer state ─────────────────────────────────────────────────────────
    public bool $showDrawer = false;
    public bool $isEditing  = false;
    public ?int $editingId  = null;

    // ── Form fields ──────────────────────────────────────────────────────────
    public string $form_name  = '';
    public string $form_phone = '';
    public string $form_email = '';
    public string $form_notes = '';
    public ?int $form_shop_id = null;

    protected $queryString = [
        'search'          => ['except' => ''],
        'outstandingOnly' => ['except' => false],
        'shopFilter'      => ['except' => '', 'as' => 'shop'],
    ];

    public function mount(): void
    {
        $user = auth()->user();
        if (!$user->isOwner() && !$user->isAdmin()) {
            abort(403, 'Access denied. Owner and admin only.');
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingOutstandingOnly(): void
    {
        $this->resetPage();
    }

    public function updatingShopFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'outstandingOnly', 'shopFilter']);
        $this->resetPage();
    }

    // ── Drawer: open for create ─────────────────────────────────────────────

    public function openCreate(): void
    {
        $this->resetForm();
        $this->isEditing  = false;
        $this->editingId  = null;
        $this->showDrawer = true;
    }

    // ── Drawer: open for edit ───────────────────────────────────────────────

    public function openEdit(int $customerId): void
    {
        $customer = Customer::findOrFail($customerId);

        $this->resetForm();
        $this->isEditing = true;
        $this->editingId = $customerId;

        $this->form_name    = $customer->name;
        $this->form_phone   = $customer->phone;
        $this->form_email   = $customer->email ?? '';
        $this->form_notes   = $customer->notes ?? '';
        $this->form_shop_id = $customer->shop_id;

        $this->showDrawer = true;
    }

    public function closeDrawer(): void
    {
        $this->showDrawer = false;
        $this->resetForm();
    }

    // ── Save (create or update) ─────────────────────────────────────────────

    /** Sales, credit or repayments tie an account to its shop: it can't be moved afterwards. */
    public static function hasHistory(int $customerId): bool
    {
        foreach (['sales', 'held_sales', 'customer_shop_balances', 'credit_repayments', 'credit_writeoffs', 'opening_credits'] as $table) {
            if (DB::table($table)->where('customer_id', $customerId)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function save(CustomerService $customerService): void
    {
        $this->form_phone = Customer::normalisePhone($this->form_phone);

        $rules = [
            'form_name'    => 'required|string|min:2|max:100',
            'form_phone'   => ['required', 'string', 'min:10', 'max:20'],
            'form_email'   => 'nullable|email|max:100',
            'form_notes'   => 'nullable|string|max:500',
            // Every customer belongs to one shop. Only an existing unassigned
            // one may be saved without (the owner places it when they know).
            'form_shop_id' => [
                $this->isEditing && ! Customer::whereKey($this->editingId)->value('shop_id') ? 'nullable' : 'required',
                'exists:shops,id',
            ],
        ];

        // A phone number is one customer within a shop; another shop has its own
        $unique = Rule::unique('customers', 'phone')->where('shop_id', $this->form_shop_id);
        $rules['form_phone'][] = $this->isEditing ? $unique->ignore($this->editingId) : $unique;

        $data = $this->validate($rules, [
            'form_shop_id.required' => 'Choose the shop this customer belongs to.',
            'form_phone.unique'     => 'This shop already has a customer with this phone number.',
        ]);

        if ($this->isEditing) {
            $customer = Customer::findOrFail($this->editingId);
            $before   = $customer->only(['name', 'phone', 'email', 'notes', 'shop_id']);

            if ($customer->shop_id && $customer->shop_id !== (int) ($data['form_shop_id'] ?? 0) && self::hasHistory($customer->id)) {
                $this->addError('form_shop_id', "This customer has sales or credit at their shop, so they can't be moved. Register them at the other shop as well.");
                return;
            }

            $customer->update([
                'name'    => $data['form_name'],
                'phone'   => $data['form_phone'],
                'email'   => $data['form_email'] ?: null,
                'notes'   => $data['form_notes'] ?: null,
                'shop_id' => $data['form_shop_id'],
            ]);

            // The phone number is how credit is matched to a person, so any change is on the record
            $after   = $customer->only(['name', 'phone', 'email', 'notes', 'shop_id']);
            $changed = array_keys(array_filter($after, fn ($v, $k) => (string) $v !== (string) $before[$k], ARRAY_FILTER_USE_BOTH));
            if ($changed) {
                \App\Services\AuditLogger::log([
                    'action'            => 'customer_updated',
                    'module'            => 'customers',
                    'entity'            => $customer,
                    'entity_identifier' => $customer->name,
                    'old_values'        => array_intersect_key($before, array_flip($changed)),
                    'new_values'        => array_intersect_key($after, array_flip($changed)),
                    'severity'          => in_array('phone', $changed, true) ? 'warning' : 'info',
                ]);
            }

            $this->dispatch('notification', ['type' => 'success', 'message' => "Customer \"{$customer->name}\" updated."]);
        } else {
            $customer = $customerService->create([
                'name'  => $data['form_name'],
                'phone' => $data['form_phone'],
                'email' => $data['form_email'] ?: null,
                'notes' => $data['form_notes'] ?: null,
            ], $data['form_shop_id']);

            $this->dispatch('notification', ['type' => 'success', 'message' => "Customer \"{$customer->name}\" registered."]);
        }

        $this->closeDrawer();
    }

    private function resetForm(): void
    {
        $this->form_name    = '';
        $this->form_phone   = '';
        $this->form_email   = '';
        $this->form_notes   = '';
        $this->form_shop_id = null;
        $this->resetValidation();
    }

    // ── Computed properties ─────────────────────────────────────────────────

    public function getShopsProperty()
    {
        return Shop::orderBy('name')->get(['id', 'name']);
    }

    public function render()
    {
        $inShop = fn ($q) => $q
            ->when($this->shopFilter === 'none', fn ($q) => $q->whereNull('customers.shop_id'))
            ->when(ctype_digit($this->shopFilter), fn ($q) => $q->where('customers.shop_id', (int) $this->shopFilter));

        $customers = Customer::query()
            ->with('shop')
            ->tap($inShop)
            ->matching($this->search)
            ->when($this->outstandingOnly, fn ($q) => $q->where('outstanding_balance', '>', 0))
            ->orderBy('name')
            ->paginate(25);

        // Overdue: same definition as CreditRepayments / GenerateSystemAlerts
        $overdueCutoff = now()->subDays(app(SettingsService::class)->overdueCreditDays());
        $c = Customer::query()->tap($inShop)->toBase()->selectRaw('
                COUNT(*)                                                     AS total,
                COUNT(*) FILTER (WHERE outstanding_balance > 0)              AS outstanding,
                COUNT(*) FILTER (WHERE created_at >= ?)                      AS added_this_month,
                COUNT(*) FILTER (WHERE last_purchase_at >= ?)                AS bought_30d,
                COALESCE(SUM(outstanding_balance), 0)                        AS total_owed,
                COALESCE(MAX(outstanding_balance), 0)                        AS largest_balance,
                COUNT(*) FILTER (WHERE outstanding_balance > 0 AND (
                    (last_repayment_at IS NULL AND last_credit_at < ?) OR last_repayment_at < ?
                ))                                                           AS overdue
            ', [business_today()->startOfMonth()->utc(), now()->subDays(30), $overdueCutoff, $overdueCutoff])
            ->first();

        $stats = collect((array) $c)->map(fn ($v) => (int) $v)->all();

        // Owner only: the same phone registered at other shops
        $editing = $this->editingId ? Customer::with('registeredBy')->find($this->editingId) : null;

        return view('livewire.owner.customers.customer-list', [
            'customers'       => $customers,
            'stats'           => $stats,
            'editingCustomer' => $editing,
            'otherAccounts'   => $editing
                ? Customer::with('shop')->where('phone', $editing->phone)->whereKeyNot($editing->id)->get()
                : collect(),
            'unassigned'      => Customer::whereNull('shop_id')->count(),
        ]);
    }
}
