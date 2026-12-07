<?php

namespace Tests\Feature\Access;

use App\Models\Access\Role;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\EmployeeProfile;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Notifications\Tenancy\AddedToRestaurantNotification;
use App\Services\Access\TenantAccessService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Employee lifecycle (SRS §03): add (existing or new account), update access and details,
 * deactivate (access revoked on the next request), reactivate, suspended accounts.
 */
class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $r = $this->registerTenant(['slug' => 'staff-test']);
        $this->tenant = $r->tenant;
        $this->owner = $r->owner;
    }

    private function roleId(string $code): string
    {
        return Role::query()->forTenant($this->tenant->id)->where('code', $code)->firstOrFail()->public_id;
    }

    private function add(array $input)
    {
        return $this->actingAs($this->owner)->post($this->tenantUrl($this->tenant, 'employees'), $input + [
            'method' => 'add', 'roles' => [$this->roleId('cashier')], 'branch_scope' => 'all',
        ]);
    }

    public function test_adding_a_new_email_creates_an_account_and_sends_a_set_password_link(): void
    {
        $this->add(['email' => 'Neema@Example.com', 'name' => 'Neema', 'job_title' => 'Cashier', 'employee_number' => 'E-001', 'phone' => '+255 700 000 001'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'neema@example.com')->firstOrFail();
        Notification::assertSentTo($user, ResetPassword::class);
        $membership = TenantMembership::acrossTenants()->where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($membership->isActive());
        $this->assertSame('E-001', EmployeeProfile::acrossTenants()->where('membership_id', $membership->id)->value('employee_number'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'employee.added', 'tenant_id' => $this->tenant->id]);
    }

    public function test_adding_an_existing_account_joins_it_and_notifies(): void
    {
        $existing = User::factory()->create(['email' => 'juma@example.com']);
        $before = $existing->password;

        $this->add(['email' => 'juma@example.com'])->assertRedirect()->assertSessionHasNoErrors();

        Notification::assertSentTo($existing, AddedToRestaurantNotification::class);
        $this->assertSame($before, $existing->refresh()->password);
        $this->actingAs($existing)->get($this->tenantUrl($this->tenant, 'dashboard'))->assertOk();
    }

    public function test_new_account_needs_a_name_and_duplicates_are_refused(): void
    {
        $this->add(['email' => 'noname@example.com'])->assertSessionHasErrors('name');
        $member = $this->addMember($this->tenant, 'waiter');
        $this->add(['email' => $member->user->email])->assertSessionHasErrors('email');
    }

    public function test_employee_numbers_are_unique_within_the_restaurant_only(): void
    {
        $this->add(['email' => 'a@example.com', 'name' => 'Amani', 'employee_number' => 'E-7'])->assertSessionHasNoErrors();
        $this->add(['email' => 'b@example.com', 'name' => 'Bahati', 'employee_number' => 'E-7'])->assertSessionHasErrors('employee_number');

        $other = $this->registerTenant(['slug' => 'other-place']);
        $otherRole = Role::query()->forTenant($other->tenant->id)->where('code', 'cashier')->value('public_id');
        $this->actingAs($other->owner)->post($this->tenantUrl($other->tenant, 'employees'), [
            'method' => 'add', 'email' => 'c@example.com', 'name' => 'Chausiku', 'employee_number' => 'E-7',
            'roles' => [$otherRole], 'branch_scope' => 'all',
        ])->assertSessionHasNoErrors();
    }

    public function test_owner_updates_access_and_details(): void
    {
        $member = $this->addMember($this->tenant, 'waiter');
        $branch = $this->addBranch($this->tenant, 'Second');

        $this->actingAs($this->owner)->put($this->tenantUrl($this->tenant, "employees/{$member->public_id}/access"), [
            'roles' => [$this->roleId('cashier'), $this->roleId('analyst')],
            'branch_scope' => 'selected', 'branches' => [$branch->public_id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $member->refresh();
        $this->assertSame('selected', $member->branch_scope->value);
        $this->inTenant($this->tenant, function () use ($member, $branch) {
            $this->assertEqualsCanonicalizing(['cashier', 'analyst'], $member->roles()->pluck('code')->all());
            $this->assertSame([$branch->id], $member->branches()->pluck('branches.id')->all());
        });

        $this->actingAs($this->owner)->put($this->tenantUrl($this->tenant, "employees/{$member->public_id}/details"), [
            'job_title' => 'Head cashier', 'phone' => '+255 711 111 111', 'employee_number' => 'C-1',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Head cashier', EmployeeProfile::acrossTenants()->where('membership_id', $member->id)->value('job_title'));

        $this->assertDatabaseHas('activity_logs', ['action' => 'employee.access_updated', 'tenant_id' => $this->tenant->id]);
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, "employees/{$member->public_id}"))->assertOk()->assertSee('Head cashier');
    }

    public function test_deactivation_revokes_access_on_the_next_request(): void
    {
        $member = $this->addMember($this->tenant, 'manager');
        $this->actingAs($member->user)->get($this->tenantUrl($this->tenant, 'employees'))->assertOk();

        $this->actingAs($this->owner)->patch($this->tenantUrl($this->tenant, "employees/{$member->public_id}/status"), [
            'status' => 'inactive', 'reason' => 'Left the company',
        ])->assertSessionHas('status');

        $member->refresh();
        $this->assertFalse($member->isActive());
        $this->assertNotNull($member->deactivated_at);
        $this->assertSame($this->owner->id, $member->deactivated_by);
        $this->assertDatabaseHas('activity_logs', ['action' => 'employee.deactivated', 'tenant_id' => $this->tenant->id]);

        // Workspace no longer resolves for them (no enumeration of the restaurant).
        $this->actingAs($member->user)->get($this->tenantUrl($this->tenant, 'dashboard'))->assertNotFound();
        $this->actingAs($member->user)->get($this->tenantUrl($this->tenant, 'employees'))->assertNotFound();

        // Reactivation restores access.
        $this->actingAs($this->owner)->patch($this->tenantUrl($this->tenant, "employees/{$member->public_id}/status"), ['status' => 'active'])->assertSessionHas('status');
        $this->assertNull($member->refresh()->deactivated_at);
        $this->actingAs($member->user)->get($this->tenantUrl($this->tenant, 'employees'))->assertOk();
    }

    public function test_suspended_account_loses_access_everywhere(): void
    {
        $member = $this->addMember($this->tenant, 'manager');
        $member->user->forceFill(['status' => 'suspended'])->save();

        $this->actingAs($member->user)->get($this->tenantUrl($this->tenant, 'dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertFalse(app(TenantAccessService::class)->can($member->user->refresh(), 'dashboard.view', $this->tenant));
    }

    public function test_employee_list_search_and_filters(): void
    {
        $a = $this->addMember($this->tenant, 'waiter', User::factory()->create(['name' => 'Zawadi Mushi']));
        $b = $this->addMember($this->tenant, 'cashier', User::factory()->create(['name' => 'Baraka Said']), 'inactive');

        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'employees?q=Zawadi'))->assertOk()
            ->assertSee('Zawadi Mushi')->assertDontSee('Baraka Said');
        $this->actingAs($this->owner)->get($this->tenantUrl($this->tenant, 'employees?status=inactive'))->assertOk()
            ->assertSee('Baraka Said')->assertDontSee('Zawadi Mushi');
    }

    public function test_branch_limited_manager_sees_only_overlapping_employees(): void
    {
        $main = $this->inTenant($this->tenant, fn () => Branch::query()->where('is_primary', true)->firstOrFail());
        $second = $this->addBranch($this->tenant, 'Second');
        $manager = $this->limitToBranches($this->addMember($this->tenant, 'manager'), [$main]);
        $this->limitToBranches($this->addMember($this->tenant, 'waiter', User::factory()->create(['name' => 'Main Waiter'])), [$main]);
        $this->limitToBranches($this->addMember($this->tenant, 'waiter', User::factory()->create(['name' => 'Second Waiter'])), [$second]);

        $this->actingAs($manager->user)->get($this->tenantUrl($this->tenant, 'employees'))->assertOk()
            ->assertSee('Main Waiter')->assertDontSee('Second Waiter');
    }
}
