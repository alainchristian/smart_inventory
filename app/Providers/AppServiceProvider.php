<?php

namespace App\Providers;

use App\Services\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Per-request state for platform support's read-only "view as" mode
        $this->app->scoped(\App\Support\ViewAs::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Configure morph map for polymorphic relationships
        // This maps the enum values ('warehouse', 'shop') to actual model classes
        Relation::enforceMorphMap([
            'warehouse'        => \App\Models\Warehouse::class,
            'shop'             => \App\Models\Shop::class,
            'user'             => \App\Models\User::class,
            'daily_session'    => \App\Models\DailySession::class,
            'expense'          => \App\Models\Expense::class,
            'expense_category' => \App\Models\ExpenseCategory::class,
            'expense_request'  => \App\Models\ExpenseRequest::class,
            'owner_withdrawal' => \App\Models\OwnerWithdrawal::class,
            'customer'         => \App\Models\Customer::class,
            'sale'             => \App\Models\Sale::class,
        ]);

        // View-as is read-only: one chokepoint on every SQL statement (Eloquent,
        // query builder and raw alike). The request is also rolled back.
        DB::beforeExecuting(function (string $query) {
            if (app(\App\Support\ViewAs::class)->active() && \App\Support\ViewAs::isBlockedWrite($query)) {
                throw new \App\Exceptions\ViewOnlyException();
            }
        });

        // One password rule app-wide (reset + profile forms use Password::defaults())
        \Illuminate\Validation\Rules\Password::defaults(fn () => \Illuminate\Validation\Rules\Password::min(\App\Support\PasswordPolicy::MIN_LENGTH));

        // Livewire update calls don't re-run route middleware unless it is listed
        // here, so a role or location change would not apply to pages a user
        // already has open. Re-run the role and location checks on every update.
        \Livewire\Livewire::addPersistentMiddleware([
            \App\Http\Middleware\CheckRole::class,
            \App\Http\Middleware\CheckLocation::class,
        ]);

        // Force HTTPS for all URLs when behind ngrok or other proxy
        // This fixes Livewire file upload mixed content errors
        if (request()->header('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }

        Event::listen(Login::class, function (Login $event) {
            // Remember which password this session signed in with (EndSessionsOnPasswordChange)
            if (request()->hasSession()) {
                request()->session()->put(\App\Http\Middleware\EndSessionsOnPasswordChange::sessionKey($event->user->getAuthIdentifier()), (string) $event->user->getAuthPassword());
            }

            AuditLogger::log([
                'actor'             => $event->user,
                'action'            => 'signed_in',
                'module'            => 'auth',
                'entity_type'       => 'User',
                'entity_id'         => $event->user->id,
                'entity_identifier' => $event->user->email,
            ]);
        });

        Event::listen(Logout::class, function (Logout $event) {
            if (!$event->user) {
                return;
            }

            AuditLogger::log([
                'actor'             => $event->user,
                'action'            => 'signed_out',
                'module'            => 'auth',
                'entity_type'       => 'User',
                'entity_id'         => $event->user->id,
                'entity_identifier' => $event->user->email,
            ]);
        });

        Event::listen(Failed::class, function (Failed $event) {
            AuditLogger::log([
                'actor'             => $event->user,
                'actor_name'        => $event->user?->name ?? ($event->credentials['email'] ?? 'Unknown'),
                'action'            => 'failed_login',
                'module'            => 'auth',
                'entity_type'       => 'User',
                'entity_id'         => $event->user?->id,
                'entity_identifier' => $event->credentials['email'] ?? null,
                'status'            => 'failed',
                'severity'          => 'warning',
            ]);
        });

        Event::listen(Lockout::class, function (Lockout $event) {
            AuditLogger::log([
                'action'            => 'lockout',
                'module'            => 'auth',
                'entity_type'       => 'User',
                'entity_identifier' => $event->request->input('email'),
                'status'            => 'failed',
                'severity'          => 'critical',
            ]);
        });
    }
}
