<?php

namespace Tests\Feature\Billing;

use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Billing\SubscriptionRestricted;
use App\Models\Access\Role;
use App\Models\Billing\Feature;
use App\Models\Billing\PlanFeature;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\EmployeeInvitation;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Access\EmployeeService;
use App\Services\Billing\FeatureAccessService;
use App\Services\Billing\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Plan limits (branches, employees incl. invitations), feature flags and the feature middleware. */
class QuotaAndFeatureTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $r = $this->registerTenant(['slug' => 'quota-test', 'plan' => 'starter']); // 1 branch, 3 employees
        $this->tenant = $r->tenant;
        $this->owner = $r->owner;
    }

    private function roleId(string $code): string
    {
        return Role::query()->forTenant($this->tenant->id)->where('code', $code)->value('public_id');
    }

    private function invite(string $email)
    {
        return $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'employees'), [
            'method' => 'invite', 'email' => $email, 'roles' => [$this->roleId('waiter')], 'branch_scope' => 'all',
        ]);
    }

    public function test_seeded_srs_feature_codes_and_plans(): void
    {
        $this->assertEqualsCanonicalizing([
            'branches.limit', 'employees.limit', 'menu_items.limit', 'qr_codes.limit', 'campaigns.limit',
            'campaigns.enabled', 'coupons.enabled', 'loyalty.points.enabled', 'loyalty.visits.enabled',
            'analytics.advanced', 'reports.export', 'branding.advanced', 'custom_domain.enabled',
        ], Feature::query()->pluck('code')->all());

        $features = app(FeatureAccessService::class);
        $this->assertSame(1, $features->limit($this->tenant, 'branches.limit'));
        $this->assertSame(3, $features->limit($this->tenant, 'employees.limit'));
        $this->assertSame(100, $features->limit($this->tenant, 'menu_items.limit'));
        $this->assertTrue($features->enabled($this->tenant, 'coupons.enabled'));
        $this->assertFalse($features->enabled($this->tenant, 'loyalty.points.enabled'));

        $premium = $this->registerTenant(['slug' => 'premium-q', 'plan' => 'premium']);
        $this->assertNull($features->limit($premium->tenant, 'menu_items.limit'), 'unlimited');
        $this->assertSame(9, $features->remaining($premium->tenant, 'branches.limit'));
    }

    public function test_branch_limit_blocks_creation_and_reactivation(): void
    {
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'branches'), ['name' => 'Second', 'slug' => 'second'])
            ->assertSessionHas('error', fn (string $m) => str_contains($m, 'Your plan allows 1 active branches'));
        $this->assertSame(1, $this->inTenant($this->tenant, fn () => Branch::query()->count()));

        // An inactive branch does not count; reactivating it does.
        $extra = $this->addBranch($this->tenant, 'Old');
        $this->inTenant($this->tenant, fn () => $extra->forceFill(['status' => 'inactive'])->save());
        $this->actingAs($this->owner)->patch($this->tenantUrl($this->tenant, "branches/{$extra->public_id}/status"), ['status' => 'active'])
            ->assertSessionHas('error');
        $this->assertSame('inactive', $extra->refresh()->status->value);
    }

    public function test_employee_limit_counts_active_members_and_open_invitations_not_owners(): void
    {
        $this->addMember($this->tenant, 'waiter');
        $this->invite('one@example.com')->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->invite('two@example.com')->assertSessionMissing('error');
        $this->assertSame(3, app(FeatureAccessService::class)->usage($this->tenant, 'employees.limit'));

        $this->invite('three@example.com')->assertSessionHas('error');
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'employees'), [
            'method' => 'add', 'email' => 'four@example.com', 'name' => 'Four', 'roles' => [$this->roleId('waiter')], 'branch_scope' => 'all',
        ])->assertSessionHas('error');

        // Revoking an invitation frees a place.
        $invitation = EmployeeInvitation::acrossTenants()->where('email', 'one@example.com')->firstOrFail();
        $this->inTenant($this->tenant, fn () => app(EmployeeService::class)->revoke($invitation, $this->owner));
        $this->invite('three@example.com')->assertSessionMissing('error');
    }

    public function test_limit_edits_apply_to_subscribers_immediately(): void
    {
        $plan = SubscriptionPlan::query()->where('code', 'starter')->firstOrFail();
        $feature = Feature::query()->where('code', 'branches.limit')->firstOrFail();
        PlanFeature::query()->where('plan_id', $plan->id)->where('feature_id', $feature->id)->update(['usage_limit' => 2]);

        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'branches'), ['name' => 'Second', 'slug' => 'second'])
            ->assertSessionMissing('error');
    }

    public function test_reserve_refuses_restricted_restaurants(): void
    {
        $this->travelTo(app(SubscriptionService::class)->current($this->tenant)->grace_ends_at->copy()->addMinute());
        $this->app->forgetScopedInstances();
        $this->expectException(SubscriptionRestricted::class);
        DB::transaction(fn () => app(FeatureAccessService::class)->reserve($this->tenant, 'branches.limit'));
    }

    public function test_quota_exceeded_names_the_limit(): void
    {
        $e = new QuotaExceeded('employees.limit', 3);
        $this->assertStringContainsString('3 employees (including open invitations)', $e->getMessage());
    }

    public function test_feature_middleware_and_navigation(): void
    {
        Route::middleware(['web', 'auth', 'active', 'verified', 'tenant.resolve', 'tenant.membership', 'tenant.active', 'feature:loyalty.points.enabled'])
            ->get('/app/{tenant}/feature-probe', fn () => 'ok');
        $premium = $this->registerTenant(['slug' => 'feature-premium', 'plan' => 'premium']);

        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'feature-probe'))->assertForbidden();
        $this->app->forgetScopedInstances();
        $this->actingAs($premium->owner)->get($this->tenantUrl($premium->tenant, 'feature-probe'))->assertOk();

        // Restricted restaurants get no features at all.
        $this->travelTo(app(SubscriptionService::class)->current($premium->tenant)->grace_ends_at->copy()->addMinute());
        $this->app->forgetScopedInstances();
        $this->assertFalse(app(FeatureAccessService::class)->enabled($premium->tenant, 'loyalty.points.enabled'));
    }
}
