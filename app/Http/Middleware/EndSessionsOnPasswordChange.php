<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A new password ends every other signed-in device on its next request,
 * "remember me" included. Each session remembers the password hash it signed in
 * with; the device that changes its own password gets the new one (User::booted).
 *
 * Like Laravel's AuthenticateSession, but it must run BEFORE ViewAsMiddleware
 * and only ever look at the real account: the built-in one would store the
 * viewed person's hash in platform support's session and sign support out.
 */
class EndSessionsOnPasswordChange
{
    /** Per user, so one account's marker is never compared with another's. */
    public static function sessionKey(int $userId): string
    {
        return "signed_in_with_password.{$userId}";
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $current = (string) $user->getAuthPassword();
        $guard   = Auth::guard();
        $stale   = false;
        $key     = self::sessionKey($user->id);

        // Signed back in by the "remember me" cookie: it carries the hash from when it was made
        if ($guard->viaRemember()) {
            $cookie = (string) $request->cookies->get($guard->getRecallerName());
            $stale  = ! hash_equals($current, explode('|', $cookie)[2] ?? '');
        }

        if ($session->has($key)) {
            $stale = $stale || ! hash_equals((string) $session->get($key), $current);
        } elseif (! $stale) {
            $session->put($key, $current);
        }

        if (! $stale) {
            return $next($request);
        }

        // This device only: signing out "everywhere" would end the new password's own sessions too
        $guard->logoutCurrentDevice();
        $session->invalidate();
        $session->regenerateToken();

        $message = 'Your password was changed. Please sign in again.';

        // 419 makes Livewire reload the page, which then lands on the sign-in screen.
        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return response()->json(['message' => $message], 419);
        }

        return redirect()->route('login')->with('status', $message);
    }
}
