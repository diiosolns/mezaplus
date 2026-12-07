<?php

namespace Tests\Feature\Access;

use App\Models\Access\Role;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Services\Access\EmployeeService;
use App\Services\Access\TenantAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ownership transfer and last-owner protection (ADR-0013): owner-only, password plus typed
 * slug, target must be an active verified member; exactly one owner afterwards; the former
 * owner becomes a manager.
 */
class OwnershipTransferTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'password-for-tests-1';

    private Tenant $tenant;

    private User $owner;

    private TenantMembership $ownerMembership;

    protected function setUp(): void
    {
        parent::setUp();
        $r = $this->registerTenant(['slug' => 'transfer-test']);
        $this->tenant = $r->tenant;
        $this->owner = $r->owner;
        $this->ownerMembership = $r->membership;
    }

    private function transfer(User $actor, TenantMembership $target, array $input = [])
    {
        return $this->actingAs($actor)->post($this->tenantUrl($this->tenant, "employees/{$target->public_id}/ownership"), $input + [
            'password' => self::PASSWORD,
            'confirm_slug' => 'transfer-test',
        ]);
    }

    private function owners(): array
    {
        return TenantMembership::acrossTenants()->where('tenant_id', $this->tenant->id)->where('is_owner', true)->pluck('id')->all();
    }

    public function test_owner_transfers_ownership_and_becomes_manager(): void
    {
        $target = $this->limitToBranches($this->addMember($this->tenant, 'waiter'), []);

        $this->transfer($this->owner, $target)->assertRedirect($this->tenantUrl($this->tenant, 'employees'))->assertSessionHas('status');

        $this->assertSame([$target->id], $this->owners());
        $target->refresh();
        $this->assertSame('all', $target->branch_scope->value);
        $this->inTenant($this->tenant, function () use ($target) {
            $this->assertSame(['owner'], $target->roles()->pluck('code')->all());
            $this->assertSame(['manager'], $this->ownerMembership->roles()->pluck('code')->all());
        });
        $this->assertDatabaseHas('activity_logs', ['action' => 'tenant.ownership_transferred', 'tenant_id' => $this->tenant->id, 'actor_id' => $this->owner->id]);

        // The former owner can no longer reach owner-only billing; the new owner can.
        // (Fresh request state: the finished request's tenant context is discarded.)
        $this->app->forgetScopedInstances();
        $access = app(TenantAccessService::class);
        $this->assertFalse($access->can($this->owner, 'subscription.manage', $this->tenant));
        $this->assertTrue($access->can($target->user, 'subscription.manage', $this->tenant));

        // And cannot take it back.
        $this->transfer($this->owner, $this->ownerMembership)->assertForbidden();
    }

    public function test_wrong_password_or_slug_is_refused(): void
    {
        $target = $this->addMember($this->tenant, 'manager');

        $this->transfer($this->owner, $target, ['password' => 'wrong-password'])->assertSessionHasErrors('password');
        $this->transfer($this->owner, $target, ['confirm_slug' => 'transfer'])->assertSessionHasErrors('confirm_slug');
        $this->transfer($this->owner, $target, ['confirm_slug' => 'TRANSFER-TEST'])->assertSessionHasErrors('confirm_slug');

        $this->assertSame([$this->ownerMembership->id], $this->owners());
    }

    public function test_only_the_owner_may_transfer(): void
    {
        $manager = $this->addMember($this->tenant, 'manager');
        $waiter = $this->addMember($this->tenant, 'waiter');

        $this->transfer($manager->user, $waiter)->assertForbidden();
        $this->transfer($manager->user, $manager)->assertForbidden();
        $this->assertSame([$this->ownerMembership->id], $this->owners());
    }

    public function test_target_must_be_an_active_verified_member_of_this_restaurant(): void
    {
        $inactive = $this->addMember($this->tenant, 'manager', status: 'inactive');
        $unverified = $this->addMember($this->tenant, 'manager', User::factory()->unverified()->create());
        $suspended = $this->addMember($this->tenant, 'manager', User::factory()->create(['status' => 'suspended']));
        $other = $this->registerTenant(['slug' => 'other-place']);

        $this->transfer($this->owner, $inactive)->assertForbidden();
        $this->transfer($this->owner, $unverified)->assertSessionHasErrors('password');
        $this->transfer($this->owner, $suspended)->assertSessionHasErrors('password');
        $this->transfer($this->owner, $other->membership)->assertNotFound();
        $this->transfer($this->owner, $this->ownerMembership)->assertForbidden();

        $this->assertSame([$this->ownerMembership->id], $this->owners());
    }

    public function test_the_last_owner_cannot_be_deactivated_demoted_or_removed(): void
    {
        $service = app(EmployeeService::class);
        $this->expectException(\Throwable::class);

        try {
            $this->inTenant($this->tenant, fn () => $service->deactivate($this->ownerMembership, $this->owner));
        } finally {
            $this->assertTrue($this->ownerMembership->refresh()->isActive());
            $this->assertSame([$this->ownerMembership->id], $this->owners());
        }
    }

    public function test_owner_access_cannot_be_rewritten_by_the_owner_either(): void
    {
        $waiter = Role::query()->forTenant($this->tenant->id)->where('code', 'waiter')->value('public_id');

        $this->actingAs($this->owner)->put($this->tenantUrl($this->tenant, "employees/{$this->ownerMembership->public_id}/access"), [
            'roles' => [$waiter], 'branch_scope' => 'all',
        ])->assertForbidden();
        $this->inTenant($this->tenant, fn () => $this->assertSame(['owner'], $this->ownerMembership->roles()->pluck('code')->all()));
    }

    public function test_transfer_is_rate_limited(): void
    {
        $target = $this->addMember($this->tenant, 'manager');

        for ($i = 0; $i < 10; $i++) { // throttle:auth, 10 per minute
            $this->transfer($this->owner, $target, ['password' => 'wrong-password'])->assertSessionHasErrors('password');
        }
        $this->transfer($this->owner, $target, ['password' => 'wrong-password'])->assertStatus(429);
    }
}
