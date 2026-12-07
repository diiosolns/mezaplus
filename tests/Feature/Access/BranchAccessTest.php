<?php

namespace Tests\Feature\Access;

use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Branch access (SRS §02/§03, ADR-0013) and basic branch management: EnsureBranchAccess
 * refuses branches outside the member's scope, lists are filtered, and the primary branch
 * and branches with assigned staff are protected.
 */
class BranchAccessTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Branch $main;

    protected function setUp(): void
    {
        parent::setUp();
        $r = $this->registerTenant(['slug' => 'branches-test']);
        $this->tenant = $r->tenant;
        $this->owner = $r->owner;
        $this->main = $r->branch;
    }

    public function test_member_limited_to_one_branch_cannot_open_another(): void
    {
        $second = $this->addBranch($this->tenant, 'Second');
        $manager = $this->limitToBranches($this->addMember($this->tenant, 'manager'), [$this->main]);

        $this->actingAs($manager->user)->get($this->tenantUrl($this->tenant, "branches/{$this->main->public_id}/edit"))->assertOk();
        $this->actingAs($manager->user)->get($this->tenantUrl($this->tenant, "branches/{$second->public_id}/edit"))->assertForbidden();
        $this->actingAs($manager->user)->put($this->tenantUrl($this->tenant, "branches/{$second->public_id}"), ['name' => 'Hijacked', 'slug' => 'hijacked'])->assertForbidden();
        $this->actingAs($manager->user)->patch($this->tenantUrl($this->tenant, "branches/{$second->public_id}/status"), ['status' => 'inactive'])->assertForbidden();
        $this->assertSame('Second', $second->refresh()->name);
    }

    public function test_selected_scope_with_no_branches_means_no_branch_access(): void
    {
        $manager = $this->limitToBranches($this->addMember($this->tenant, 'manager'), []);
        $access = app(TenantAccessService::class);

        $this->assertFalse($access->canAccessBranch($manager->user, $this->main, $this->tenant));
        $this->assertTrue($access->can($manager->user, 'branches.view', $this->tenant));
        $this->assertFalse($access->can($manager->user, 'branches.view', $this->tenant, $this->main));
        $this->actingAs($manager->user)->get($this->tenantUrl($this->tenant, 'branches'))->assertOk()
            ->assertSee('You do not have access to any branch.')->assertDontSee($this->main->name);
    }

    public function test_branch_list_is_filtered_to_the_members_branches(): void
    {
        $second = $this->addBranch($this->tenant, 'Kariakoo Outlet');
        $manager = $this->limitToBranches($this->addMember($this->tenant, 'manager'), [$this->main]);

        $this->actingAs($manager->user)->get($this->tenantUrl($this->tenant, 'branches'))->assertOk()
            ->assertSee($this->main->name)->assertDontSee('Kariakoo Outlet');
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'branches'))->assertOk()
            ->assertSee('Kariakoo Outlet');
    }

    public function test_branches_of_another_restaurant_are_not_found(): void
    {
        $other = $this->registerTenant(['slug' => 'other-place']);

        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, "branches/{$other->branch->public_id}/edit"))->assertNotFound();
        $this->actingAs($this->owner)->delete($this->tenantUrl($this->tenant, "branches/{$other->branch->public_id}"))->assertNotFound();
        $this->assertNotNull(Branch::acrossTenants()->find($other->branch->id));
    }

    public function test_owner_creates_updates_and_deletes_a_branch(): void
    {
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'branches'), [
            'name' => 'Mlimani', 'slug' => 'mlimani', 'address' => 'Sam Nujoma Rd', 'phone' => '+255 712 345 678',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $branch = $this->inTenant($this->tenant, fn () => Branch::query()->where('slug', 'mlimani')->firstOrFail());
        $this->assertFalse((bool) $branch->is_primary);

        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'branches'), ['name' => 'Dup', 'slug' => 'mlimani'])
            ->assertSessionHasErrors('slug');

        $this->actingAs($this->owner)->put($this->tenantUrl($this->tenant, "branches/{$branch->public_id}"), ['name' => 'Mlimani City', 'slug' => 'mlimani'])
            ->assertRedirect();
        $this->assertSame('Mlimani City', $branch->refresh()->name);

        $this->actingAs($this->owner)->delete($this->tenantUrl($this->tenant, "branches/{$branch->public_id}"))->assertRedirect();
        $this->assertNull(Branch::acrossTenants()->find($branch->id));

        foreach (['branch.created', 'branch.updated', 'branch.deleted'] as $action) {
            $this->assertDatabaseHas('activity_logs', ['action' => $action, 'tenant_id' => $this->tenant->id]);
        }
    }

    public function test_primary_branch_is_protected_and_can_be_moved(): void
    {
        $second = $this->addBranch($this->tenant, 'Second');

        $this->actingAs($this->owner)->patch($this->tenantUrl($this->tenant, "branches/{$this->main->public_id}/status"), ['status' => 'inactive'])->assertSessionHas('error');
        $this->actingAs($this->owner)->delete($this->tenantUrl($this->tenant, "branches/{$this->main->public_id}"))->assertSessionHas('error');
        $this->assertTrue($this->main->refresh()->isActive());

        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, "branches/{$second->public_id}/primary"))->assertSessionHas('status');
        $this->assertTrue((bool) $second->refresh()->is_primary);
        $this->assertFalse((bool) $this->main->refresh()->is_primary);
        $this->assertSame(1, Branch::acrossTenants()->where('tenant_id', $this->tenant->id)->where('is_primary', true)->count());

        // An inactive branch cannot become primary.
        $this->actingAs($this->owner)->patch($this->tenantUrl($this->tenant, "branches/{$this->main->public_id}/status"), ['status' => 'inactive'])->assertSessionHas('status');
        $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, "branches/{$this->main->public_id}/primary"))->assertSessionHas('error');
    }

    public function test_branch_with_assigned_staff_cannot_be_deleted(): void
    {
        $second = $this->addBranch($this->tenant, 'Second');
        $this->limitToBranches($this->addMember($this->tenant, 'waiter'), [$second]);

        $this->actingAs($this->owner)->delete($this->tenantUrl($this->tenant, "branches/{$second->public_id}"))->assertSessionHas('error');
        $this->assertNotNull($second->fresh());
    }

    public function test_branch_limited_members_cannot_create_delete_or_move_primary(): void
    {
        $second = $this->addBranch($this->tenant, 'Second');
        $manager = $this->limitToBranches($this->addMember($this->tenant, 'manager'), [$this->main, $second]);

        $this->actingAs($manager->user)->post($this->tenantUrl($this->tenant, 'branches'), ['name' => 'New', 'slug' => 'new'])->assertForbidden();
        $this->actingAs($manager->user)->post($this->tenantUrl($this->tenant, "branches/{$second->public_id}/primary"))->assertForbidden();
        // Branches with staff aside, deletion is reserved to all-branch members.
        $this->actingAs($manager->user)->delete($this->tenantUrl($this->tenant, "branches/{$second->public_id}"))->assertForbidden();
        $this->assertNotNull($second->fresh());
    }

    public function test_roles_without_branch_permissions_are_refused(): void
    {
        $waiter = $this->addMember($this->tenant, 'waiter');

        $this->actingAs($waiter->user)->get($this->tenantUrl($this->tenant, 'branches'))->assertForbidden();
        $this->actingAs($waiter->user)->get($this->tenantUrl($this->tenant, "branches/{$this->main->public_id}/edit"))->assertForbidden();
    }
}
