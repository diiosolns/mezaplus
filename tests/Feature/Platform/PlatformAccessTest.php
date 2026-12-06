<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Services\Access\PlatformAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** Platform access comes from platform roles only (ADR-0010) and fails closed. */
class PlatformAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/platform/dashboard')->assertRedirect(route('login'));
        $this->get('/platform/settings')->assertRedirect(route('login'));
        $this->get('/platform/tenants')->assertRedirect(route('login'));
    }

    public function test_ordinary_user_is_forbidden(): void
    {
        $this->seedAccessCatalog();
        $user = User::factory()->create();

        foreach (['/platform/dashboard', '/platform/settings', '/platform/tenants', '/platform/tenants/create'] as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_platform_owner_can_open_platform_area(): void
    {
        $owner = $this->platformOwner();

        $this->actingAs($owner)->get('/platform/dashboard')
            ->assertOk()
            ->assertSee('data-layout="platform"', false)
            ->assertSee(route('platform.settings.index'), false)
            ->assertSee(route('platform.tenants.index'), false);

        $this->actingAs($owner)->get('/account')->assertSee('Platform administration');
    }

    public function test_support_role_has_read_only_platform_access(): void
    {
        $support = $this->platformOwner(role: 'support');

        $this->actingAs($support)->get('/platform/dashboard')->assertOk()
            ->assertDontSee(route('platform.settings.index'), false);
        $this->actingAs($support)->get('/platform/tenants')->assertOk();
        $this->actingAs($support)->get('/platform/tenants/create')->assertForbidden();
        $this->actingAs($support)->get('/platform/settings')->assertForbidden();
    }

    public function test_administrator_cannot_manage_platform_settings(): void
    {
        $admin = $this->platformOwner(role: 'administrator');

        $this->actingAs($admin)->get('/platform/tenants/create')->assertOk();
        $this->actingAs($admin)->get('/platform/settings')->assertForbidden();
    }

    public function test_legacy_email_allow_list_no_longer_grants_access(): void
    {
        $this->seedAccessCatalog();
        $user = User::factory()->create(['email' => 'boss@example.com']);
        config(['mezaplus.platform_owner_emails' => ['boss@example.com']]);

        $this->actingAs($user)->get('/platform/dashboard')->assertForbidden();
    }

    public function test_unverified_owner_must_verify_first(): void
    {
        $owner = $this->platformOwner(['email_verified_at' => null]);

        $this->actingAs($owner)->get('/platform/dashboard')->assertRedirect(route('verification.notice'));
        $this->assertFalse(Gate::forUser($owner)->allows('platform.access'));
    }

    public function test_suspended_owner_is_signed_out(): void
    {
        $owner = $this->platformOwner(['status' => 'suspended']);

        $this->actingAs($owner)->get('/platform/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_revoked_role_loses_access_immediately(): void
    {
        $owner = $this->platformOwner();
        $this->platformOwner(); // another owner, so revoking is allowed
        $this->actingAs($owner)->get('/platform/dashboard')->assertOk();

        app(PlatformAccessService::class)->revokeRole($owner, 'owner');

        $this->actingAs($owner)->get('/platform/dashboard')->assertForbidden();
    }

    public function test_unknown_or_tenant_abilities_are_denied_to_platform_owner(): void
    {
        $owner = $this->platformOwner();

        $this->assertFalse(Gate::forUser($owner)->allows('platform.does-not-exist'));
        // Platform roles never grant restaurant permissions.
        $this->assertFalse(Gate::forUser($owner)->allows('dashboard.view'));
        $this->assertFalse(Gate::forUser($owner)->allows('menus.publish'));
    }

    public function test_role_grants_and_revocations_are_audited(): void
    {
        $owner = $this->platformOwner();
        $this->platformOwner(); // another owner, so revoking is allowed
        app(PlatformAccessService::class)->revokeRole($owner, 'owner');

        $this->assertDatabaseHas('activity_logs', ['action' => 'platform.role.granted', 'subject_type' => 'users', 'subject_id' => $owner->id, 'tenant_id' => null]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'platform.role.revoked', 'subject_id' => $owner->id]);
    }
}
