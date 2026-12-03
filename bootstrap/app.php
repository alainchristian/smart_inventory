<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Console\Scheduling\Schedule;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Register middleware aliases
        $middleware->alias([
            'role'                  => \App\Http\Middleware\CheckRole::class,
            'location'              => \App\Http\Middleware\CheckLocation::class,
            'check.password.change' => \App\Http\Middleware\CheckPasswordChange::class,
        ]);

        // Clickjacking / sniffing / referrer / camera-permission headers on every response
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Server-Timing header (app / db time + query count) for measuring
        // production speed from DevTools; logs requests slower than 1s
        $middleware->prependToGroup('web', \App\Http\Middleware\ServerTiming::class);

        // A deactivated account is signed out on its next request (incl. Livewire updates)
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureUserIsActive::class);

        // A changed password signs every other device out (before view-as: real account only)
        $middleware->appendToGroup('web', \App\Http\Middleware\EndSessionsOnPasswordChange::class);

        // Platform support must pass its second sign-in step before anything else
        $middleware->appendToGroup('web', \App\Http\Middleware\RequireTwoFactor::class);

        // Platform support's read-only "view as": runs the request as the
        // target account, rolled back. After the session starts, before the
        // locale and password-change checks (which read the user).
        $middleware->appendToGroup('web', \App\Http\Middleware\ViewAsMiddleware::class);

        // Resolve and set the request's locale before anything else runs
        // (flash messages, validation errors, etc. must already be in the right language)
        $middleware->appendToGroup('web', \App\Http\Middleware\SetLocale::class);

        // Force password change wall for new users
        $middleware->appendToGroup('web', \App\Http\Middleware\CheckPasswordChange::class);

        // Trust all proxies (ngrok, load balancers, etc.)
        // This fixes HTTPS detection when behind proxy
        $middleware->trustProxies(at: '*', headers: Illuminate\Http\Request::HEADER_X_FORWARDED_FOR |
            Illuminate\Http\Request::HEADER_X_FORWARDED_HOST |
            Illuminate\Http\Request::HEADER_X_FORWARDED_PORT |
            Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO |
            Illuminate\Http\Request::HEADER_X_FORWARDED_AWS_ELB);
    })
    ->withSchedule(function (Schedule $schedule) {
        // Generate system alerts every 5 minutes
        $schedule->command('alerts:generate')->everyFiveMinutes();
        // Email custom reports whose daily / weekly / monthly time has come round
        $schedule->command('reports:run-scheduled')->everyFifteenMinutes()->withoutOverlapping();
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Redirect cleanly to login on session/CSRF expiry instead of showing 419
        $exceptions->render(function (
            \Illuminate\Session\TokenMismatchException $e,
            \Illuminate\Http\Request $request
        ) {
            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return response()->json(['message' => 'Session expired.'], 419);
            }
            return redirect()->route('login')->with('status', 'Your session has expired. Please sign in again.');
        });

        // A save/delete attempted while platform support is viewing as someone else
        $exceptions->dontReport(\App\Exceptions\ViewOnlyException::class);
        $exceptions->render(function (
            \App\Exceptions\ViewOnlyException $e,
            \Illuminate\Http\Request $request
        ) {
            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return response()->json(['message' => $e->getMessage(), 'view_only' => true], 423);
            }
            return redirect()->back()->with('error', $e->getMessage());
        });

        // Redirect authenticated users to their own dashboard on 403 instead of error page
        $exceptions->render(function (
            \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e,
            \Illuminate\Http\Request $request
        ) {
            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return null; // Let Livewire/API handle it normally
            }

            if (auth()->check()) {
                $user = auth()->user();
                $route = match (true) {
                    $user->isSuperAdmin()       => 'support.accounts',
                    $user->isOwner()            => 'owner.dashboard',
                    $user->isWarehouseManager() => 'warehouse.dashboard',
                    default                     => 'shop.dashboard',
                };
                return redirect()->route($route)
                    ->with('error', 'You don\'t have permission to access that page.');
            }
        });
    })->create();
