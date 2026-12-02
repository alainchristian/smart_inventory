<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The "Set Your Password" page, over real HTTP. Livewire::test() skips the web
 * middleware, which is how CheckPasswordChange came to redirect the page's own
 * submit without any test noticing.
 */
class ForcedPasswordChangeTest extends TestCase
{
    use DatabaseTransactions;

    private function newUser(): User
    {
        return User::forceCreate([
            'name' => 'New Person', 'email' => 'new' . uniqid() . '@example.test', 'password' => bcrypt('given-by-owner-1'),
            'role' => 'shop_manager', 'is_active' => true, 'must_change_password' => true,
        ]);
    }

    public function test_a_new_user_can_save_a_password_from_the_page(): void
    {
        $user = $this->newUser();
        $html = $this->actingAs($user)->get(route('password.change'))->assertOk()->getContent();

        preg_match('/wire:snapshot="([^"]+)"/', $html, $m);

        $this->postJson(route('default.livewire.update'), [
            'components' => [[
                'snapshot' => html_entity_decode($m[1], ENT_QUOTES),
                'updates'  => ['password' => 'my-own-password-1', 'password_confirmation' => 'my-own-password-1'],
                'calls'    => [['path' => '', 'method' => 'save', 'params' => []]],
            ]],
        ], ['X-Livewire' => 'true'])->assertOk();

        $this->assertTrue(Hash::check('my-own-password-1', $user->fresh()->password));
        $this->assertFalse($user->fresh()->must_change_password);
    }

    public function test_other_pages_stay_closed_until_the_password_is_changed(): void
    {
        $this->actingAs($this->newUser())->get('/shop/pos')->assertRedirect(route('password.change'));
    }
}
