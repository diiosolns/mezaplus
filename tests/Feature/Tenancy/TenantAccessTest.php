<?php

namespace Tests\Feature\Tenancy;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Enums\Tenancy\TenantStatus;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Tenant middleware and permissions: inactive tenants blocked, non-members and platform
 * administrators get no restaurant access, permissions follow roles and fail closed.
 */
class TenantAccessTest extends TestCase
{
    use RefreshDatabase;

    private TenantRegistrationResult $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->registerTenant(['restaurant_name' => 'Alpha Bistro', 'slug' => 'alpha']);
    }

    public function test_guest_and_unverified_users_are_redirected(): void
    {
        $this->get('/app/alpha/dashboard')->assertRedirect(route('login'));

        $this->a->owner->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($this->a->owner)->get('/app/alpha/dashboard')->assertRedirect(route('verification.notice'));
    }

    public function test_owner_reaches_dashboard_and_root_redirects_there(): void
    {
        $this->actingAs($this->a->owner)->get('/app/alpha')->assertRedirect('/app/alpha/dashboard');
        $this->actingAs($this->a->owner)->get('/app/alpha/dashboard')
            ->assertOk()
            ->assertSee('data-tenant="alpha"', false)
            ->assertSee('Getting started');
    }

    public function test_unknown_or_malformed_tenant_is_not_found(): void
    {
        $this->actingAs($this->a->owner)->get('/app/no-such-place/dashboard')->assertNotFound();
        $this->actingAs($this->a->owner)->get('/app/'.str_repeat('x', 80).'/dashboard')->assertNotFound();
        $this->actingAs($this->a->owner)->get('/app/al%20pha/dashboard')->assertNotFound();
    }

    public function test_non_member_gets_not_found_without_learning_the_status(): void
    {
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get('/app/alpha/dashboard')->assertNotFound()->assertDontSee('Alpha Bistro');

        $this->a->tenant->forceFill(['status' => TenantStatus::Suspended])->save();
        $this->actingAs($stranger)->get('/app/alpha/dashboard')->assertNotFound()->assertDontSee('suspended');
    }

    public function test_platform_owner_does_not_inherit_restaurant_access(): void
    {
        $platformOwner = $this->platformOwner();

        $this->actingAs($platformOwner)->get('/app/alpha/dashboard')->assertNotFound();

        app(TenantContext::class)->set($this->a->tenant);
        $this->assertFalse(Gate::forUser($platformOwner)->allows('dashboard.view'));
        $this->assertFalse(Gate::forUser($platformOwner)->allows('settings.manage'));
    }

    public function test_restaurant_owner_does_not_gain_platform_access(): void
    {
        $this->actingAs($this->a->owner)->get('/platform/dashboard')->assertForbidden();
        $this->actingAs($this->a->owner)->get('/platform/tenants')->assertForbidden();

        app(TenantContext::class)->set($this->a->tenant, $this->a->membership);
        $this->assertFalse(Gate::forUser($this->a->owner)->allows('platform.access'));
    }

    public function test_pending_restaurant_is_open_to_its_owner_only(): void
    {
        $this->a->tenant->forceFill(['status' => TenantStatus::Pending])->save();
        $manager = $this->addMember($this->a->tenant, 'manager');

        $this->actingAs($this->a->owner)->get('/app/alpha/dashboard')->assertOk()->assertSee('Awaiting approval');
        $this->actingAs($manager->user)->get('/app/alpha/dashboard')->assertForbidden()->assertSee('awaiting approval');
    }

    public function test_suspended_and_archived_restaurants_are_blocked_for_everyone(): void
    {
        $manager = $this->addMember($this->a->tenant, 'manager');

        $this->a->tenant->forceFill(['status' => TenantStatus::Suspended])->save();
        $this->actingAs($this->a->owner)->get('/app/alpha/dashboard')->assertForbidden()->assertSee('This restaurant is suspended.');
        $this->actingAs($manager->user)->get('/app/alpha/dashboard')->assertForbidden();

        $this->a->tenant->forceFill(['status' => TenantStatus::Archived])->save();
        $this->actingAs($this->a->owner)->get('/app/alpha/dashboard')->assertForbidden()->assertSee('This restaurant is no longer available.');
    }

    public function test_inactive_membership_and_inactive_user_are_refused(): void
    {
        $member = $this->addMember($this->a->tenant, 'manager', status: 'inactive');
        $this->actingAs($member->user)->get('/app/alpha/dashboard')->assertNotFound();

        $this->a->owner->forceFill(['status' => 'suspended'])->save();
        $this->actingAs($this->a->owner)->get('/app/alpha/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_member_without_dashboard_permission_is_forbidden(): void
    {
        $member = $this->addMember($this->a->tenant, 'manager');
        \DB::table('membership_roles')->where('membership_id', $member->id)->delete();

        $this->actingAs($member->user)->get('/app/alpha/dashboard')->assertForbidden();
    }

    /** @return array<string, array{0: string, 1: list<string>, 2: list<string>}> */
    public static function roleMatrix(): array
    {
        // SRS §08 capability matrix.
        return [
            'manager' => ['manager', ['employees.view', 'menus.publish', 'campaigns.publish', 'coupons.redeem', 'loyalty.adjust', 'branding.manage'], ['subscription.manage', 'subscription.view']],
            'marketing' => ['marketing_manager', ['qr_codes.create', 'campaigns.publish', 'loyalty.configure', 'customers.view'], ['menus.update', 'coupons.redeem', 'loyalty.adjust', 'employees.view', 'branding.manage']],
            'menu manager' => ['menu_manager', ['menus.create', 'menus.publish'], ['campaigns.create', 'coupons.validate', 'employees.view']],
            'cashier' => ['cashier', ['coupons.validate', 'coupons.redeem', 'loyalty.award'], ['loyalty.adjust', 'menus.update', 'customers.view']],
            'waiter' => ['waiter', ['dashboard.view', 'coupons.validate'], ['coupons.redeem', 'loyalty.award', 'menus.view']],
            'read only' => ['read_only', ['dashboard.view', 'menus.view', 'reports.view'], ['menus.update', 'subscription.view', 'customers.export']],
        ];
    }

    #[DataProvider('roleMatrix')]
    public function test_system_roles_follow_the_srs_capability_matrix(string $role, array $allowed, array $denied): void
    {
        $member = $this->addMember($this->a->tenant, $role);
        $access = app(TenantAccessService::class);

        foreach ($allowed as $permission) {
            $this->assertTrue($access->can($member->user, $permission, $this->a->tenant), "{$role} should have {$permission}");
        }
        foreach ($denied as $permission) {
            $this->assertFalse($access->can($member->user, $permission, $this->a->tenant), "{$role} must not have {$permission}");
        }
    }

    public function test_owner_holds_every_tenant_permission_but_only_in_their_tenant(): void
    {
        $b = $this->registerTenant(['slug' => 'beta']);
        $access = app(TenantAccessService::class);

        $this->assertTrue($access->can($this->a->owner, 'subscription.manage', $this->a->tenant));
        $this->assertTrue($access->can($this->a->owner, 'audit_logs.view', $this->a->tenant));
        $this->assertFalse($access->can($this->a->owner, 'dashboard.view', $b->tenant));

        app(TenantContext::class)->set($b->tenant, $b->membership);
        $this->assertFalse(Gate::forUser($this->a->owner)->allows('dashboard.view'));
        $this->assertTrue(Gate::forUser($b->owner)->allows('dashboard.view'));
    }

    public function test_permission_checks_fail_closed(): void
    {
        $access = app(TenantAccessService::class);

        // No tenant context and no explicit tenant.
        $this->assertFalse($access->can($this->a->owner, 'dashboard.view'));
        // Unknown and platform codes are never tenant permissions.
        $this->assertFalse($access->can($this->a->owner, 'menus.fly', $this->a->tenant));
        $this->assertFalse($access->can($this->a->owner, 'platform.access', $this->a->tenant));
        $this->assertFalse($access->can(null, 'dashboard.view', $this->a->tenant));
        // Inactive user.
        $this->a->owner->forceFill(['status' => 'deactivated'])->save();
        $this->assertFalse($access->can($this->a->owner, 'dashboard.view', $this->a->tenant));
    }

    public function test_navigation_only_shows_permitted_items(): void
    {
        $this->actingAs($this->a->owner)->get('/app/alpha/dashboard')
            ->assertSee(route('tenant.dashboard', 'alpha'), false)
            ->assertDontSee('/platform/dashboard', false);
    }
}
