<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EndSessionsOnPasswordChange;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** A new password signs out the other devices. Over real HTTP: Livewire::test() skips middleware. */
class PasswordChangeSignsOutTest extends TestCase
{
    use DatabaseTransactions;

    private function user(bool $mustChange = false): User
    {
        return User::forceCreate([
            'name' => 'Person', 'email' => 'pc' . uniqid() . '@example.test', 'password' => Hash::make('first-password-1'),
            'role' => 'shop_manager', 'is_active' => true, 'must_change_password' => $mustChange,
        ]);
    }

    public function test_a_device_signed_in_with_the_old_password_is_signed_out(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get(route('password.change'));
        $this->assertSame($user->password, session(EndSessionsOnPasswordChange::sessionKey($user->id)));

        // Someone else resets the password (owner, support, another device)
        User::find($user->id)->forceFill(['password' => Hash::make('second-password-2')])->saveQuietly();
        Auth::setUser(User::find($user->id));            // what the next request would load

        $this->get(route('password.change'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_an_open_livewire_page_on_that_device_is_told_to_reload(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->withSession([EndSessionsOnPasswordChange::sessionKey($user->id) => Hash::make('an-older-password')])
            ->postJson(route('default.livewire.update'), ['components' => []], ['X-Livewire' => 'true'])
            ->assertStatus(419);
        $this->assertGuest();
    }

    public function test_the_device_that_changes_its_own_password_stays_signed_in(): void
    {
        $user = $this->user(true);
        $html = $this->actingAs($user)->get(route('password.change'))->assertOk()->getContent();
        preg_match('/wire:snapshot="([^"]+)"/', $html, $m);

        $this->postJson(route('default.livewire.update'), [
            'components' => [[
                'snapshot' => html_entity_decode($m[1], ENT_QUOTES),
                'updates'  => ['password' => 'my-own-password-1', 'password_confirmation' => 'my-own-password-1'],
                'calls'    => [['path' => '', 'method' => 'save', 'params' => []]],
            ]],
        ], ['X-Livewire' => 'true'])->assertOk();

        $this->assertSame($user->fresh()->password, session(EndSessionsOnPasswordChange::sessionKey($user->id)));
        $this->get(route('password.change'))->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_old_remember_me_cookie_no_longer_signs_in(): void
    {
        $user  = $this->user();
        $user->forceFill(['remember_token' => 'remember-token-1'])->save();
        $name  = Auth::guard('web')->getRecallerName();
        $stale = $user->id . '|remember-token-1|' . $user->password;
        $good  = fn () => $user->id . '|remember-token-1|' . $user->fresh()->password;

        $this->withCookie($name, $good())->get(route('password.change'))->assertOk();

        $this->flushSession();
        Auth::forgetGuards();
        $user->forceFill(['password' => Hash::make('second-password-2')])->save();

        $this->withCookie($name, $stale)->get(route('password.change'))->assertRedirect(route('login'));
    }
}
