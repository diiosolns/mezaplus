<?php

namespace Tests\Feature\Platform;

use App\Livewire\Platform\UserTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Platform users screen (ADR-0013): Support views; Owner/Administrator suspend and
 * reactivate (never themselves or a platform Owner); only Owners grant/revoke platform
 * roles; the last Owner cannot be removed.
 */
class PlatformUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_can_view_but_not_change(): void
    {
        $support = $this->platformOwner(role: 'support');
        $target = User::factory()->create(['name' => 'Rehema Ali']);

        $this->actingAs($support)->get('/platform/users')->assertOk()->assertSee('Rehema Ali');
        $this->actingAs($support)->get('/platform/users/'.$target->public_id)->assertOk()
            ->assertDontSee('Suspend account')->assertDontSee('Grant');
        $this->actingAs($support)->patch('/platform/users/'.$target->public_id.'/status', ['status' => 'suspended', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($support)->post('/platform/users/'.$target->public_id.'/roles', ['role' => 'support'])->assertForbidden();
        $this->assertTrue($target->refresh()->isActive());
    }

    public function test_administrator_suspends_and_reactivates_users(): void
    {
        $admin = $this->platformOwner(role: 'administrator');
        $target = User::factory()->create();

        $this->actingAs($admin)->patch('/platform/users/'.$target->public_id.'/status', ['status' => 'suspended'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->patch('/platform/users/'.$target->public_id.'/status', ['status' => 'suspended', 'reason' => 'Fraud report'])->assertSessionHas('status');
        $this->assertFalse($target->refresh()->isActive());
        $this->assertDatabaseHas('activity_logs', ['action' => 'platform.user.status_changed', 'actor_id' => $admin->id]);

        // The suspended user is signed out on their next request.
        $this->actingAs($target)->get(route('account.profile'))->assertRedirect(route('login'));

        $this->actingAs($admin)->patch('/platform/users/'.$target->public_id.'/status', ['status' => 'active'])->assertSessionHas('status');
        $this->assertTrue($target->refresh()->isActive());
    }

    public function test_nobody_suspends_themself_or_a_platform_owner(): void
    {
        $owner = $this->platformOwner();
        $admin = $this->platformOwner(role: 'administrator');

        $this->actingAs($admin)->patch('/platform/users/'.$admin->public_id.'/status', ['status' => 'suspended', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($admin)->patch('/platform/users/'.$owner->public_id.'/status', ['status' => 'suspended', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($owner)->patch('/platform/users/'.$owner->public_id.'/status', ['status' => 'suspended', 'reason' => 'x'])->assertForbidden();
        $this->assertTrue($owner->refresh()->isActive());
        $this->assertTrue($admin->refresh()->isActive());
    }

    public function test_only_owners_grant_and_revoke_platform_roles(): void
    {
        $owner = $this->platformOwner();
        $admin = $this->platformOwner(role: 'administrator');
        $target = User::factory()->create();

        $this->actingAs($admin)->post('/platform/users/'.$target->public_id.'/roles', ['role' => 'support'])->assertForbidden();
        $this->actingAs($admin)->post('/platform/users/'.$admin->public_id.'/roles', ['role' => 'owner'])->assertForbidden();

        $this->actingAs($owner)->post('/platform/users/'.$target->public_id.'/roles', ['role' => 'support'])->assertSessionHas('status');
        $this->assertSame(['support'], $target->platformRoles()->pluck('code')->all());
        $this->actingAs($target)->get('/platform/users')->assertOk();

        $this->actingAs($owner)->post('/platform/users/'.$target->public_id.'/roles', ['role' => 'superuser'])->assertSessionHasErrors('role');
        $this->actingAs($owner)->delete('/platform/users/'.$target->public_id.'/roles/support')->assertSessionHas('status');
        $this->assertSame([], $target->platformRoles()->pluck('code')->all());
        $this->actingAs($owner)->delete('/platform/users/'.$target->public_id.'/roles/unknown')->assertNotFound();

        $this->assertDatabaseHas('activity_logs', ['action' => 'platform.role.revoked', 'actor_id' => $owner->id]);
    }

    public function test_the_last_platform_owner_cannot_be_removed(): void
    {
        $owner = $this->platformOwner();

        $this->actingAs($owner)->delete('/platform/users/'.$owner->public_id.'/roles/owner')->assertSessionHas('error');
        $this->assertSame(['owner'], $owner->platformRoles()->pluck('code')->all());
    }

    public function test_restaurant_staff_cannot_reach_the_platform_users_screen(): void
    {
        $r = $this->registerTenant();

        $this->actingAs($r->owner)->get('/platform/users')->assertForbidden();
        $this->actingAs($r->owner)->get('/platform/users/'.$r->owner->public_id)->assertForbidden();
    }

    public function test_user_table_search_and_platform_filter(): void
    {
        $owner = $this->platformOwner(['name' => 'Platform Boss']);
        User::factory()->create(['name' => 'Ordinary Diner']);

        $this->actingAs($owner);
        Livewire::test(UserTable::class)->assertSee('Ordinary Diner')
            ->set('search', 'Ordinary')->assertSee('Ordinary Diner')->assertDontSee('Platform Boss');
    }
}
