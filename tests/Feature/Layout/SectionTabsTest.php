<?php

namespace Tests\Feature\Layout;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Returns and opened boxes live behind tabs, not extra sidebar links. */
class SectionTabsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_shop_manager_sees_tabs_and_no_extra_sidebar_links(): void
    {
        $u = uniqid();
        $shop = DB::table('shops')->insertGetId(['name' => "Tab $u", 'code' => 'T' . substr($u, -8), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $m = User::forceCreate(['name' => 'T', 'email' => "t$u@example.test", 'password' => 'x', 'role' => 'shop_manager', 'location_type' => 'shop', 'location_id' => $shop, 'is_active' => true, 'must_change_password' => false]);
        $this->actingAs($m);

        foreach (['shop.returns.index', 'shop.returned-items'] as $r) {
            $this->get(route($r))->assertOk()->assertSee('Customer returns')->assertSee('Returned goods');
        }
        foreach (['shop.inventory.stock', 'shop.loose-boxes'] as $r) {
            $html = $this->get(route($r))->assertOk()->assertSee('Opened boxes')->getContent();
            // the only link to opened boxes is the tab, not a sidebar entry
            $this->assertSame(1, substr_count($html, 'href="' . route('shop.loose-boxes') . '"'));
        }
        $html = $this->get(route('shop.returns.index'))->getContent();
        $this->assertSame(1, substr_count($html, 'href="' . route('shop.returned-items') . '"'));
    }

    public function test_owner_sees_tabs(): void
    {
        $o = User::forceCreate(['name' => 'O', 'email' => 'o' . uniqid() . '@example.test', 'password' => 'x', 'role' => 'owner', 'is_active' => true, 'must_change_password' => false]);
        $this->actingAs($o);
        $this->get(route('owner.returns.index'))->assertOk()->assertSee('Returned goods');
        $this->get(route('owner.returned-items'))->assertOk()->assertSee('Customer returns');
        $this->get(route('owner.boxes.index'))->assertOk()->assertSee('Opened boxes');
        $this->get(route('owner.loose-boxes'))->assertOk()->assertSee('Opened boxes');
    }
}
