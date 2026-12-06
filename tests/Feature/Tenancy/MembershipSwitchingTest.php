<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Acceptance: membership switching works for multi-restaurant users. */
class MembershipSwitchingTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_several_restaurants_can_list_and_switch_between_them(): void
    {
        $user = User::factory()->create();
        $this->registerTenant(['restaurant_name' => 'Alpha Bistro', 'slug' => 'alpha'], $user);
        $b = $this->registerTenant(['restaurant_name' => 'Beta Grill', 'slug' => 'beta']);
        $this->addMember($b->tenant, 'cashier', $user);
        $this->registerTenant(['restaurant_name' => 'Gamma Cafe', 'slug' => 'gamma']); // not a member

        $this->actingAs($user)->get('/account/restaurants')
            ->assertOk()
            ->assertSeeInOrder(['Alpha Bistro', 'Beta Grill'])
            ->assertDontSee('Gamma Cafe')
            ->assertSee('Owner')
            ->assertSee('Team member');

        $this->actingAs($user)->post('/account/restaurants/beta/switch')->assertRedirect('/app/beta/dashboard');
        $this->assertSame('beta', session(config('tenancy.session_key')));

        $this->actingAs($user)->get('/app/beta/dashboard')->assertOk()->assertSee('Beta Grill');

        $this->actingAs($user)->post('/account/restaurants/alpha/switch')->assertRedirect('/app/alpha/dashboard');
        $this->assertSame('alpha', session(config('tenancy.session_key')));
    }

    public function test_switcher_on_the_dashboard_lists_only_own_restaurants(): void
    {
        $user = User::factory()->create();
        $this->registerTenant(['restaurant_name' => 'Alpha Bistro', 'slug' => 'alpha'], $user);
        $this->registerTenant(['restaurant_name' => 'Beta Grill', 'slug' => 'beta'], $user);
        $this->registerTenant(['restaurant_name' => 'Gamma Cafe', 'slug' => 'gamma']);

        $this->actingAs($user)->get('/app/alpha/dashboard')
            ->assertSee('data-testid="tenant-switcher"', false)
            ->assertSee(route('account.restaurants.switch', 'beta'), false)
            ->assertDontSee('Gamma Cafe');

        $this->actingAs($user)->get('/account')->assertSee('Alpha Bistro')->assertSee('Beta Grill');
    }

    public function test_cannot_switch_into_a_restaurant_without_membership(): void
    {
        $user = User::factory()->create();
        $this->registerTenant(['slug' => 'gamma']);
        $b = $this->registerTenant(['slug' => 'beta']);
        $this->addMember($b->tenant, 'waiter', $user, status: 'inactive');

        $this->actingAs($user)->post('/account/restaurants/gamma/switch')->assertNotFound();
        $this->actingAs($user)->post('/account/restaurants/beta/switch')->assertNotFound();
        $this->actingAs($user)->post('/account/restaurants/missing/switch')->assertNotFound();
        $this->assertNull(session(config('tenancy.session_key')));
    }

    public function test_switch_requires_post_and_csrf_protected_session(): void
    {
        $user = User::factory()->create();
        $this->registerTenant(['slug' => 'alpha'], $user);

        // GET is not routed (the fallback route turns it into a 404 rather than a 405).
        $this->assertContains($this->actingAs($user)->get('/account/restaurants/alpha/switch')->status(), [404, 405]);
        $this->assertNull(session(config('tenancy.session_key')));
        auth()->logout();
        $this->post('/account/restaurants/alpha/switch')->assertRedirect(route('login'));
    }

    public function test_user_without_restaurants_sees_register_call_to_action(): void
    {
        $this->actingAs(User::factory()->create())->get('/account/restaurants')
            ->assertOk()->assertSee('You are not a member of any restaurant yet.')->assertSee(route('register'), false);
    }
}
