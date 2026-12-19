<?php

use App\Http\Controllers\Auth\LoginRedirectController;
use App\Http\Controllers\Owner\DashboardController as OwnerDashboardController;
use App\Http\Controllers\Owner\Reports\DailyReportController as OwnerDailyReportController;
use App\Http\Controllers\Shop\DailyReportController;
use App\Http\Controllers\Shop\ReceiptController;
use App\Http\Controllers\ShopManager\DashboardController as ShopDashboardController;
use App\Http\Controllers\WarehouseManager\DashboardController as WarehouseDashboardController;
use App\Http\Controllers\Transfers\TransferDocumentController;
use App\Http\Middleware\CheckLocation;
use App\Http\Middleware\CheckRole;
use App\Models\Sale;
use App\Models\Transfer;
use Illuminate\Support\Facades\Route;

// Public routes
Route::get('/', function () {
    return redirect()->route('login');
});

// Mobile Scanner (public access for phone scanning)
Route::get('/scanner', function () {
    return view('scanner.mobile');
})->name('scanner.mobile');

// Language switcher — public (guests need it on the login page too).
// Persists to the signed-in user's own record; always stashes it in the
// session as well so it survives for guests across the login flow.
Route::post('/locale/{locale}', function (string $locale) {
    if (!in_array($locale, \App\Http\Middleware\SetLocale::AVAILABLE, true)) {
        abort(404);
    }

    if (!app(\App\Services\SettingsService::class)->multilingualEnabled()) {
        abort(404);
    }

    session(['locale' => $locale]);

    if (auth()->check()) {
        auth()->user()->update(['locale' => $locale]);
    }

    return back();
})->where('locale', 'en|rw')->name('locale.set');

// Authentication routes
require __DIR__.'/auth.php';

// Post-login redirect handler
Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [LoginRedirectController::class, 'redirect'])->name('dashboard');
    Route::get('/damage-photos/{photo}', [\App\Http\Controllers\DamagePhotoController::class, 'show'])->whereNumber('photo')->name('damage-photos.show');

    // Two-step sign-in for platform support (see RequireTwoFactor). Plain
    // controller routes, never Livewire: the update endpoint stays shut until the code is passed.
    Route::prefix('two-factor')->name('two-factor.')->controller(\App\Http\Controllers\Auth\TwoFactorController::class)->group(function () {
        Route::get('/', 'challenge')->name('challenge');
        Route::post('/', 'verify')->name('verify');
        Route::get('/setup', 'setup')->name('setup');
        Route::post('/setup', 'confirm')->name('confirm');
        Route::get('/codes', 'codes')->name('codes');
        Route::post('/codes', 'codesDone')->name('codes.done');
        Route::get('/manage', 'manage')->name('manage');
        Route::post('/manage', 'regenerate')->name('regenerate');
        Route::post('/devices/revoke', 'revokeDevices')->name('devices.revoke');
    });

    // Forced password change (new users)
    Route::get('/change-password', function () {
        return view('auth.change-password');
    })->name('password.change');
});

// Platform support — account management only (see App\Livewire\Support\Accounts)
Route::middleware(['auth', CheckRole::class . ':super_admin'])->prefix('support')->name('support.')->group(function () {
    Route::get('/accounts', function () { return view('support.accounts'); })->name('accounts');
    Route::get('/activity-logs', function () { return view('support.activity-logs'); })->name('activity-logs');

    // Read-only "view as": see another account's screens, change nothing
    Route::post('/view-as/{user}', [\App\Http\Controllers\Support\ViewAsController::class, 'start'])->whereNumber('user')->name('view-as.start');
    Route::post('/view-as-stop', [\App\Http\Controllers\Support\ViewAsController::class, 'stop'])->name('view-as.stop');
});

// Owner routes - Full system access
Route::middleware(['auth', CheckRole::class . ':owner'])->prefix('owner')->name('owner.')->group(function () {
    Route::get('/dashboard', [OwnerDashboardController::class, 'index'])->name('dashboard');

    // User management
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', function () { return view('owner.users.index'); })->name('index');
    });

    // Location management
    Route::prefix('warehouses')->name('warehouses.')->group(function () {
        Route::get('/', function () {
            return view('owner.warehouses.index');
        })->name('index');
    });

    Route::prefix('shops')->name('shops.')->group(function () {
        Route::get('/', function () {
            return view('owner.shops.index');
        })->name('index');
    });

    // Products (owner can manage all)
    Route::prefix('products')->name('products.')->group(function () {
        Route::get('/', function () { return view('owner.products.index'); })->name('index');
        Route::get('/create', function () { return view('owner.products.create'); })->name('create');
        Route::get('/{product}/edit', function (\App\Models\Product $product) {
            return view('owner.products.edit', compact('product'));
        })->name('edit');
    });

    // Customers (owner/admin registration & management)
    Route::prefix('customers')->name('customers.')->group(function () {
        Route::get('/', function () { return view('owner.customers.index'); })->name('index');
    });

    // Categories
    Route::prefix('categories')->name('categories.')->group(function () {
        Route::get('/', function () { return view('owner.categories.index'); })->name('index');
    });

    // Expense Categories
    Route::prefix('expense-categories')->name('expense-categories.')->group(function () {
        Route::get('/', function () { return view('owner.expense-categories.index'); })->name('index');
    });

    // Boxes/Inventory
    Route::prefix('boxes')->name('boxes.')->group(function () {
        Route::get('/', function () { return view('owner.boxes.index'); })->name('index');
        Route::get('/{box}', function ($box) { return view('owner.boxes.show', ['boxId' => $box]); })->name('show');
    });

    // Opened boxes: pieces of box-only products sold one by one, or a box offered whole
    Route::get('/loose-boxes', fn () => view('inventory.loose-boxes'))->name('loose-boxes');

    // Returned pieces waiting for a decision (back in stock, sell as is, dismiss…)
    Route::get('/returned-items', fn () => view('inventory.returned-items'))->name('returned-items');

    // Stock intake
    Route::get('/inventory/receive', fn () => view('owner.inventory.receive'))->name('inventory.receive');

    // Transfers
    Route::prefix('transfers')->name('transfers.')->group(function () {
        Route::get('/', function () { return view('owner.transfers.index'); })->name('index');
        Route::get('/{transfer}', function (Transfer $transfer) { return view('owner.transfers.show', compact('transfer')); })->name('show');
        Route::get('/{transfer}/delivery-note', [TransferDocumentController::class, 'deliveryNote'])->name('delivery-note');
            Route::get('/{transfer}/received-note', [TransferDocumentController::class, 'receivedNote'])->name('received-note');
        Route::get('/{transfer}/picking-list', [TransferDocumentController::class, 'pickingList'])->name('picking-list');
    });

    // Sales
    Route::prefix('sales')->name('sales.')->group(function () {
        Route::get('/', function () { return redirect()->route('owner.reports.sales'); })->name('index');
        Route::get('/{sale}', function (int $saleId) {
            $sale = Sale::withTrashed()->findOrFail($saleId);
            return view('owner.sales.show', compact('sale'));
        })->name('show');
    });

    // Returns
    Route::prefix('returns')->name('returns.')->group(function () {
        Route::get('/', function () { return view('owner.returns.index'); })->name('index');
    });

    // Damaged Goods
    Route::prefix('damaged-goods')->name('damaged-goods.')->group(function () {
        Route::get('/', function () { return view('owner.damaged-goods.index'); })->name('index');
    });

    // Transporters
    Route::prefix('transporters')->name('transporters.')->group(function () {
        Route::get('/', function () { return view('owner.transporters.index'); })->name('index');
    });

    // Alerts
    Route::prefix('alerts')->name('alerts.')->group(function () {
        Route::get('/', function () { return view('owner.alerts.index'); })->name('index');
    });

    // Activity Logs
    Route::prefix('activity-logs')->name('activity-logs.')->group(function () {
        Route::get('/', function () { return view('owner.activity-logs.index'); })->name('index');
    });

    // Reports
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/inventory', function () { return view('owner.reports.inventory'); })->name('inventory');
        Route::get('/sales', function () { return view('owner.reports.sales'); })->name('sales');
        Route::get('/transfers', function () { return view('owner.reports.transfers'); })->name('transfers');
        Route::get('/losses', function () { return view('owner.reports.losses'); })->name('losses');
        Route::get('/payment-methods', function () { return view('owner.reports.payment-methods'); })->name('payment-methods');
        Route::get('/customer-credit', function () { return view('owner.reports.customer-credit'); })->name('customer-credit');
        Route::get('/daily', function () { return view('owner.reports.daily'); })->name('daily');
        Route::get('/daily/print', [OwnerDailyReportController::class, 'print'])->name('daily.print');
        Route::get('/daily/pdf', [OwnerDailyReportController::class, 'pdf'])->name('daily.pdf');

        // Custom report builder
        Route::get('/custom',            [\App\Http\Controllers\Owner\Reports\CustomReportController::class, 'library'])->name('custom.library');
        Route::get('/custom/builder',    [\App\Http\Controllers\Owner\Reports\CustomReportController::class, 'builder'])->name('custom.builder');
        Route::get('/custom/{report}',   [\App\Http\Controllers\Owner\Reports\CustomReportController::class, 'view'])->name('custom.view');
        Route::get('/custom/{report}/edit', [\App\Http\Controllers\Owner\Reports\CustomReportController::class, 'edit'])->name('custom.edit');
        Route::get('/custom/{report}/export/{format}', [\App\Http\Controllers\Owner\Reports\CustomReportController::class, 'export'])
            ->whereIn('format', ['pdf', 'xlsx', 'csv'])->name('custom.export');
        Route::get('/custom/{report}/print', [\App\Http\Controllers\Owner\Reports\CustomReportController::class, 'print'])->name('custom.print');
    });

    // Finance (Day Close)
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('/daily',            function () { return view('owner.finance.daily'); })->name('daily');
        Route::get('/overview',         function () { return view('owner.finance.overview'); })->name('overview');
        Route::get('/balances',         function () { return view('owner.finance.balances'); })->name('balances');
        Route::get('/income-statement', function () { return view('owner.finance.income-statement'); })->name('income-statement');
    });

    // Credit write-offs
    Route::prefix('credit')->name('credit.')->group(function () {
        Route::get('/writeoffs', function () { return view('owner.credit.writeoffs'); })->name('writeoffs');
        Route::get('/old', function () { return view('owner.credit.opening'); })->name('opening');
    });

    // System settings
    Route::get('/settings', function () { return view('owner.settings'); })->name('settings');

    Route::get('/system', function () { return view('owner.system'); })->name('system');
});

// Warehouse Manager routes - Allow warehouse managers and owners
Route::middleware(['auth', CheckRole::class . ':warehouse_manager,owner', CheckLocation::class])
    ->prefix('warehouse')
    ->name('warehouse.')
    ->group(function () {
        Route::get('/dashboard', [WarehouseDashboardController::class, 'index'])->name('dashboard');

        // Inventory management
        Route::prefix('inventory')->name('inventory.')->group(function () {
            Route::get('/boxes', function () { return view('warehouse.inventory.boxes'); })->name('boxes');
            Route::get('/stock-levels', function () { return view('warehouse.inventory.stock-levels'); })->name('stock-levels');
        });

        // Transfers
        Route::prefix('transfers')->name('transfers.')->group(function () {
            Route::get('/', function () { return view('warehouse.transfers.index'); })->name('index');
            Route::get('/{transfer}', function (\App\Models\Transfer $transfer) { return view('warehouse.transfers.show', compact('transfer')); })->name('show');
            Route::get('/{transfer}/pack', function (\App\Models\Transfer $transfer) { return view('warehouse.transfers.pack', compact('transfer')); })->name('pack');
            Route::get('/{transfer}/delivery-note', [TransferDocumentController::class, 'deliveryNote'])->name('delivery-note');
            Route::get('/{transfer}/received-note', [TransferDocumentController::class, 'receivedNote'])->name('received-note');
            Route::get('/{transfer}/picking-list', [TransferDocumentController::class, 'pickingList'])->name('picking-list');
        });

        // Expense Requests
        Route::prefix('expense-requests')->name('expense-requests.')->group(function () {
            Route::get('/', function () { return view('warehouse.expense-requests.index'); })->name('index');
        });

        // Sales fulfillment queue
        Route::prefix('sales')->name('sales.')->group(function () {
            Route::get('/fulfillment', function () {
                return view('warehouse.sales.fulfillment-queue');
            })->name('fulfillment');

            // Pick notes for the warehouse operator: warehouse products and
            // quantities only.
            Route::get('/fulfillment/{sale}/picking-slip', [ReceiptController::class, 'print'])
                ->name('fulfillment.picking-slip');
            Route::get('/fulfillment/exchange/{return}/picking-slip', [ReceiptController::class, 'exchangePickNote'])
                ->name('fulfillment.exchange-picking-slip');
        });

        // Returns from shops (Return to warehouse — receiving side)
        Route::get('/stock-returns', function () {
            return view('warehouse.stock-returns');
        })->name('stock-returns');

        // Damaged & lost stock at the warehouse
        Route::get('/damaged-goods', function () { return view('warehouse.damaged-goods.index'); })->name('damaged-goods.index');
    });

// Shop Manager routes - Allow shop managers and owners
Route::middleware(['auth', CheckRole::class . ':shop_manager,owner', CheckLocation::class])
    ->prefix('shop')
    ->name('shop.')
    ->group(function () {
        Route::get('/dashboard', [ShopDashboardController::class, 'index'])->name('dashboard');

        // Point of Sale
        Route::get('/pos', function () { return view('shop.pos'); })->name('pos');

        // Opened boxes at this shop: piece prices for box-only products
        Route::get('/loose-boxes', fn () => view('inventory.loose-boxes'))->name('loose-boxes');

        // Returned pieces at this shop waiting for a decision
        Route::get('/returned-items', fn () => view('inventory.returned-items'))->name('returned-items');

        // Receipts — print view (standalone, no layout)
        Route::get('/receipt/{sale}/print', [ReceiptController::class, 'print'])->name('receipt.print');
        // What a transporter takes to the warehouse: items and quantities only
        Route::get('/receipt/{sale}/transporter-slip', [ReceiptController::class, 'transporterSlip'])->name('receipt.transporter-slip');

        // Receipt search / reprint page
        Route::get('/receipts', function () { return view('shop.receipts'); })->name('receipts');

        // Sales
        Route::prefix('sales')->name('sales.')->group(function () {
            Route::get('/', function () { return view('shop.sales.index'); })->name('index');
            Route::get('/{sale}/receipt', [ReceiptController::class, 'print'])->name('receipt');
        });

        // Transfers
        Route::prefix('transfers')->name('transfers.')->group(function () {
            Route::get('/', function () { return view('shop.transfers.index'); })->name('index');
            Route::get('/request', function () { return view('shop.transfers.request'); })->name('request');
            // Return to warehouse (reverse transfer) — sending side
            Route::get('/returns', function () { return view('shop.stock-returns'); })->name('returns');
            Route::get('/{transfer}', function (\App\Models\Transfer $transfer) { return view('shop.transfers.show', compact('transfer')); })->name('show');
            Route::get('/{transfer}/receive', function (\App\Models\Transfer $transfer) { return view('shop.transfers.receive', compact('transfer')); })->name('receive');
            Route::get('/{transfer}/delivery-note', [TransferDocumentController::class, 'deliveryNote'])->name('delivery-note');
            Route::get('/{transfer}/received-note', [TransferDocumentController::class, 'receivedNote'])->name('received-note');
        });

        // Returns
        Route::prefix('returns')->name('returns.')->group(function () {
            Route::get('/', function () { return view('shop.returns.index'); })->name('index');
            Route::get('/create', function () { return view('shop.returns.create'); })->name('create');
        });

        // Damaged Goods
        Route::prefix('damaged-goods')->name('damaged-goods.')->group(function () {
            Route::get('/', function () { return view('shop.damaged-goods.index'); })->name('index');
        });

        // Inventory
        Route::prefix('inventory')->name('inventory.')->group(function () {
            Route::get('/stock', function () { return view('shop.inventory.stock'); })->name('stock');
        });

        // Reports
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/daily', function () { return view('shop.reports.daily'); })->name('daily');
            Route::get('/daily/print', [DailyReportController::class, 'print'])->name('daily.print');
            Route::get('/daily/pdf', [DailyReportController::class, 'pdf'])->name('daily.pdf');
        });

        // Warehouse Sale (sell directly from warehouse stock)
        Route::get('/warehouse-sale', function () {
            return view('shop.sales.warehouse-sale');
        })->name('warehouse-sale');

        // Credit Repayments
        Route::get('/credit-repayments', function () { return view('shop.credit-repayments'); })->name('credit-repayments');

        // Day Close
        Route::prefix('day-close')->name('day-close.')->group(function () {
            Route::get('/',      function () { return view('shop.day-close.index'); })->name('index');
            Route::get('/close', function () { return view('shop.day-close.close', ['session' => null]); })->name('close');
        });

        // Session management
        Route::prefix('session')->name('session.')->group(function () {
            Route::get('/open', function () {
                return view('shop.day-close.index');
            })->name('open');

            Route::get('/close/{session?}', function (?\App\Models\DailySession $session = null) {
                return view('shop.day-close.close', compact('session'));
            })->name('close');

            Route::get('/history', function () {
                return view('shop.day-close.history');
            })->name('history');

            Route::get('/requests', function () {
                return view('shop.day-close.requests');
            })->name('requests');
        });

        // Mid-day cash actions (require open session — surfaced from SessionManager action buttons)
        Route::get('/bank-deposits', function () {
            return view('shop.day-close.bank-deposits');
        })->name('bank-deposits');

        Route::get('/expenses/add', function () {
            return view('shop.day-close.add-expense-page');
        })->name('expenses.add');

        Route::get('/withdrawals/add', function () {
            return view('shop.day-close.add-withdrawal-page');
        })->name('withdrawals.add');

        Route::get('/expense-requests', function () {
            return view('shop.day-close.requests');
        })->name('expense-requests');
    });

// Shared routes (accessible by all authenticated users with proper permissions)
Route::middleware(['auth'])->group(function () {
    // Profile
    Route::get('/profile', function () { return view('profile'); })->name('profile');
});

// Debug transporters
Route::get('/debug/transporters', function () {
    $all = \App\Models\Transporter::all();
    $active = \App\Models\Transporter::active()->get();
    return response()->json([
        'total' => $all->count(),
        'active' => $active->count(),
        'all_transporters' => $all,
        'active_transporters' => $active,
    ]);
});
