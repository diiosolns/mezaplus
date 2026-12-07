<?php

namespace Tests\Feature\Access;

use App\DTOs\Access\EmployeeAccessData;
use App\DTOs\Access\EmployeeData;
use App\Enums\Access\BranchScope;
use App\Livewire\Tenant\EmployeeTable;
use App\Livewire\Tenant\InvitationTable;
use App\Models\Access\Role;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Services\Access\EmployeeService;
use App\Services\Access\RoleService;
use App\Support\Access\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * No privilege escalation (ADR-0013): actors only hand out roles/branches within their own
 * authority, only manage members below them, never the owner or themselves; ids from other
 * restaurants are rejected; HTTP and Livewire entry points enforce the same rules.
 */
class PrivilegeEscalationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private TenantMembership $ownerMembership;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $r = $this->registerTenant(['slug' => 'escalation']);
        $this->tenant = $r->tenant;
        $this->owner = $r->owner;
        $this->ownerMembership = $r->membership;
    }

    private function role(string $code, ?Tenant $tenant = null): Role
    {
        return Role::query()->forTenant(($tenant ?? $this->tenant)->id)->where('code', $code)->firstOrFail();
    }

    private function roleCodes(TenantMembership $m): array
    {
        return $this->inTenant($this->tenant, fn () => $m->roles()->pluck('code')->sort()->values()->all());
    }

    private function addEmployee(User $actor, array $input)
    {
        return $this->actingAs($actor)->post($this->tenantUrl($this->tenant, 'employees'), $input + [
            'method' => 'add',
            'email' => 'new.person@example.com',
            'name' => 'New Person',
            'branch_scope' => 'all',
        ]);
    }

    public function test_nobody_can_assign_the_owner_role(): void
    {
        $this->addEmployee($this->owner, ['roles' => [$this->role('owner')->public_id]])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'new.person@example.com']);
    }

    public function test_manager_cannot_assign_a_role_with_permissions_they_lack(): void
    {
        $manager = $this->addMember($this->tenant, 'manager');
        // A custom role carrying subscription.view (managers do not hold it).
        $custom = $this->inTenant($this->tenant, fn () => app(RoleService::class)
            ->create('Billing clerk', null, ['dashboard.view', 'subscription.view'], $this->owner));

        $this->addEmployee($manager->user, ['roles' => [$custom->public_id]])->assertForbidden();
        $this->addEmployee($manager->user, ['roles' => [$this->role('cashier')->public_id]])->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'new.person@example.com']);
    }

    public function test_manager_cannot_raise_an_employee_or_themself(): void
    {
        $manager = $this->addMember($this->tenant, 'manager');
        $waiter = $this->addMember($this->tenant, 'waiter');
        $owner = $this->role('owner')->public_id;

        $this->actingAs($manager->user)->put($this->tenantUrl($this->tenant, "employees/{$waiter->public_id}/access"), [
            'roles' => [$owner], 'branch_scope' => 'all',
        ])->assertForbidden();
        $this->assertSame(['waiter'], $this->roleCodes($waiter));

        // Self-management is refused even with permissions in hand.
        $this->actingAs($manager->user)->put($this->tenantUrl($this->tenant, "employees/{$manager->public_id}/access"), [
            'roles' => [$this->role('manager')->public_id], 'branch_scope' => 'all',
        ])->assertForbidden();
    }

    public function test_nobody_changes_the_owner_membership(): void
    {
        $manager = $this->addMember($this->tenant, 'manager');

        $this->actingAs($manager->user)->put($this->tenantUrl($this->tenant, "employees/{$this->ownerMembership->public_id}/access"), [
            'roles' => [$this->role('waiter')->public_id], 'branch_scope' => 'all',
        ])->assertForbidden();
        $this->actingAs($manager->user)->patch($this->tenantUrl($this->tenant, "employees/{$this->ownerMembership->public_id}/status"), [
            'status' => 'inactive',
        ])->assertForbidden();
        // Not even the owner, on their own membership (last-owner protection).
        $this->actingAs($this->owner)->patch($this->tenantUrl($this->tenant, "employees/{$this->ownerMembership->public_id}/status"), [
            'status' => 'inactive',
        ])->assertForbidden();

        $this->assertTrue($this->ownerMembership->refresh()->isActive());
        $this->assertTrue((bool) $this->ownerMembership->is_owner);
    }

    public function test_cannot_manage_a_member_holding_more_than_the_actor(): void
    {
        $branchManager = $this->addMember($this->tenant, 'branch_manager');
        // Give the branch manager employees.* so only the authority check stands in the way.
        $custom = $this->inTenant($this->tenant, fn () => app(RoleService::class)
            ->create('Staff lead', null, ['employees.view', 'employees.update', 'employees.deactivate'], $this->owner));
        $this->inTenant($this->tenant, fn () => $branchManager->roles()->attach($custom->id, ['tenant_id' => $this->tenant->id]));
        $manager = $this->addMember($this->tenant, 'manager');

        $this->actingAs($branchManager->user)->patch($this->tenantUrl($this->tenant, "employees/{$manager->public_id}/status"), [
            'status' => 'inactive',
        ])->assertForbidden();
        $this->assertTrue($manager->refresh()->isActive());
    }

    public function test_branch_limited_actor_cannot_grant_all_branches_or_other_branches(): void
    {
        $main = $this->inTenant($this->tenant, fn () => Branch::query()->where('is_primary', true)->firstOrFail());
        $second = $this->addBranch($this->tenant, 'Second');
        $manager = $this->limitToBranches($this->addMember($this->tenant, 'manager'), [$main]);

        $this->addEmployee($manager->user, ['roles' => [$this->role('waiter')->public_id], 'branch_scope' => 'all'])->assertForbidden();
        $this->addEmployee($manager->user, ['roles' => [$this->role('waiter')->public_id], 'branch_scope' => 'selected', 'branches' => [$second->public_id]])->assertForbidden();
        $this->addEmployee($manager->user, ['roles' => [$this->role('waiter')->public_id], 'branch_scope' => 'selected', 'branches' => [$main->public_id]])->assertRedirect();

        $created = TenantMembership::acrossTenants()->whereHas('user', fn ($q) => $q->where('email', 'new.person@example.com'))->firstOrFail();
        $this->assertSame([$main->id], $this->inTenant($this->tenant, fn () => $created->branches()->pluck('branches.id')->all()));
    }

    public function test_branch_limited_actor_cannot_manage_an_all_branch_member(): void
    {
        $main = $this->inTenant($this->tenant, fn () => Branch::query()->where('is_primary', true)->firstOrFail());
        $manager = $this->limitToBranches($this->addMember($this->tenant, 'manager'), [$main]);
        $waiter = $this->addMember($this->tenant, 'waiter'); // all branches

        $this->actingAs($manager->user)->patch($this->tenantUrl($this->tenant, "employees/{$waiter->public_id}/status"), ['status' => 'inactive'])->assertForbidden();
    }

    public function test_roles_and_branches_from_another_restaurant_are_rejected(): void
    {
        $other = $this->registerTenant(['slug' => 'other-place']);
        $foreignRole = $this->inTenant($other->tenant, fn () => app(RoleService::class)
            ->create('Foreign', null, ['dashboard.view'], $other->owner));
        $foreignBranch = $this->inTenant($other->tenant, fn () => Branch::query()->firstOrFail());

        $this->addEmployee($this->owner, ['roles' => [$foreignRole->public_id]])->assertSessionHasErrors('roles.0');
        $this->addEmployee($this->owner, [
            'roles' => [$this->role('waiter')->public_id], 'branch_scope' => 'selected', 'branches' => [$foreignBranch->public_id],
        ])->assertSessionHasErrors('branches.0');
        $this->assertDatabaseMissing('users', ['email' => 'new.person@example.com']);

        // Foreign roles and memberships do not resolve at all in this workspace.
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'roles/'.$foreignRole->public_id))->assertNotFound();
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'employees/'.$other->membership->public_id))->assertNotFound();
    }

    public function test_custom_roles_only_from_held_permissions_and_never_owner_only(): void
    {
        $manager = $this->addMember($this->tenant, 'manager');

        $this->actingAs($manager->user)->post($this->tenantUrl($this->tenant, 'roles'), [
            'name' => 'Sneaky', 'permissions' => ['dashboard.view', 'subscription.view'],
        ])->assertForbidden();
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'roles'), [
            'name' => 'Biller', 'permissions' => ['subscription.manage'],
        ])->assertSessionHasErrors('permissions.0');
        $this->assertSame(0, Role::query()->whereNotNull('tenant_id')->count());

        $this->actingAs($manager->user)->post($this->tenantUrl($this->tenant, 'roles'), [
            'name' => 'Host', 'permissions' => ['dashboard.view', 'coupons.view'],
        ])->assertRedirect();
        $this->assertSame(1, Role::query()->whereNotNull('tenant_id')->count());
    }

    public function test_system_roles_cannot_be_edited_or_deleted(): void
    {
        $waiter = $this->role('waiter');

        $this->actingAs($this->owner)->put($this->tenantUrl($this->tenant, 'roles/'.$waiter->public_id), [
            'name' => 'Waiter+', 'permissions' => array_keys(PermissionCatalog::tenantPermissions()),
        ])->assertForbidden();
        $this->actingAs($this->owner)->delete($this->tenantUrl($this->tenant, 'roles/'.$waiter->public_id))->assertForbidden();
        $this->assertSame('Waiter', $waiter->refresh()->name);
    }

    public function test_role_in_use_cannot_be_deleted_and_editing_cannot_exceed_the_editor(): void
    {
        $custom = $this->inTenant($this->tenant, fn () => app(RoleService::class)
            ->create('Host', null, ['dashboard.view'], $this->owner));
        $waiter = $this->addMember($this->tenant, 'waiter');
        $this->inTenant($this->tenant, fn () => $waiter->roles()->attach($custom->id, ['tenant_id' => $this->tenant->id]));
        $manager = $this->addMember($this->tenant, 'manager');

        $this->actingAs($this->owner)->delete($this->tenantUrl($this->tenant, 'roles/'.$custom->public_id))->assertSessionHas('error');
        $this->assertNotNull($custom->fresh());

        $this->actingAs($manager->user)->put($this->tenantUrl($this->tenant, 'roles/'.$custom->public_id), [
            'name' => 'Host', 'permissions' => ['dashboard.view', 'subscription.view'],
        ])->assertForbidden();
    }

    public function test_requests_without_the_permission_are_refused_over_http(): void
    {
        $waiter = $this->addMember($this->tenant, 'waiter');
        $cashier = $this->addMember($this->tenant, 'cashier');
        $u = $waiter->user;

        $this->addEmployee($u, ['roles' => [$this->role('waiter')->public_id]])->assertForbidden();
        $this->actingAs($u)->put($this->tenantUrl($this->tenant, "employees/{$cashier->public_id}/access"), ['roles' => [$this->role('waiter')->public_id], 'branch_scope' => 'all'])->assertForbidden();
        $this->actingAs($u)->put($this->tenantUrl($this->tenant, "employees/{$cashier->public_id}/details"), ['job_title' => 'x'])->assertForbidden();
        $this->actingAs($u)->patch($this->tenantUrl($this->tenant, "employees/{$cashier->public_id}/status"), ['status' => 'inactive'])->assertForbidden();
        $this->actingAs($u)->post($this->tenantUrl($this->tenant, "employees/{$waiter->public_id}/ownership"), ['password' => 'password', 'confirm_slug' => 'escalation'])->assertForbidden();
        $this->actingAs($u)->post($this->tenantUrl($this->tenant, 'roles'), ['name' => 'X', 'permissions' => ['dashboard.view']])->assertForbidden();
        $this->actingAs($u)->post($this->tenantUrl($this->tenant, 'branches'), ['name' => 'X', 'slug' => 'x'])->assertForbidden();

        $this->assertTrue($cashier->refresh()->isActive());
    }

    public function test_livewire_actions_reauthorize_every_call(): void
    {
        $waiter = $this->addMember($this->tenant, 'waiter');
        $manager = $this->addMember($this->tenant, 'manager');
        $cashier = $this->addMember($this->tenant, 'cashier');

        // A manager's component cannot deactivate the owner or themself. A refused call ends
        // the component, so each attempt starts from a fresh mount.
        $this->actingAs($manager->user);
        $mount = fn () => $this->inTenant($this->tenant, fn () => Livewire::test(EmployeeTable::class));
        $mount()->call('deactivate', $this->ownerMembership->public_id)->assertForbidden();
        $mount()->call('deactivate', $manager->public_id)->assertForbidden();
        $mount()->call('deactivate', '00000000000000000000000000')->assertNotFound();
        $this->assertTrue($this->ownerMembership->refresh()->isActive());
        $this->assertTrue($manager->refresh()->isActive());

        // The tenant id is locked in the snapshot.
        try {
            $mount()->set('tenantPublicId', 'tampered');
            $this->fail('The locked tenant id was changed');
        } catch (CannotUpdateLockedPropertyException) {
            $this->addToAssertionCount(1);
        }

        // Waiters cannot even mount the component.
        $this->actingAs($waiter->user);
        $mount()->assertForbidden();

        // A manager whose access is downgraded mid-session loses the action on the next call.
        $this->actingAs($manager->user);
        $component = $mount();
        $this->inTenant($this->tenant, fn () => $manager->roles()->sync([$this->role('waiter')->id => ['tenant_id' => $this->tenant->id]]));
        $component->call('deactivate', $cashier->public_id)->assertForbidden();
        $this->assertTrue($cashier->refresh()->isActive());

        // And a legitimate call goes through (the control case).
        $this->actingAs($this->owner);
        $mount()->call('deactivate', $cashier->public_id)->assertOk();
        $this->assertFalse($cashier->refresh()->isActive());
    }

    public function test_livewire_invitation_actions_reauthorize(): void
    {
        $manager = $this->addMember($this->tenant, 'manager');
        $invitation = $this->inTenant($this->tenant, fn () => app(EmployeeService::class)->invite(
            new EmployeeData('x@example.com', 'X', null, null, null,
                new EmployeeAccessData([$this->role('waiter')->id], BranchScope::All, [])),
            $this->owner,
        ))->invitation;

        $this->actingAs($manager->user);
        $component = $this->inTenant($this->tenant, fn () => Livewire::test(InvitationTable::class));
        $this->inTenant($this->tenant, fn () => $manager->forceFill(['status' => 'inactive'])->save());
        $component->call('revoke', $invitation->public_id)->assertForbidden();
        $this->assertNull($invitation->refresh()->revoked_at);
    }
}
