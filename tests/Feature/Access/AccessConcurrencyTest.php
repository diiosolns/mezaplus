<?php

namespace Tests\Feature\Access;

use App\DTOs\Access\EmployeeAccessData;
use App\DTOs\Access\EmployeeData;
use App\Enums\Access\BranchScope;
use App\Exceptions\Access\InvitationUnavailable;
use App\Models\Access\Role;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Services\Access\EmployeeService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Row locks on real InnoDB (committed data and a second connection): invitation
 * acceptance locks the invitation row (single use under concurrency) and ownership transfer
 * locks the tenant row (one owner under concurrency).
 */
class AccessConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['database.connections.mysql_second' => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        DB::connection('mysql_second')->rollBack();
        DB::purge('mysql_second');
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    private function expectLockWait(\Closure $callback): void
    {
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            $callback();
            $this->fail('The operation should have waited for the row lock');
        } catch (QueryException $e) {
            $this->assertContains((int) ($e->errorInfo[1] ?? 0), [1205], 'Expected a lock wait timeout');
        }
    }

    public function test_invitation_acceptance_waits_for_a_concurrent_acceptance_and_is_single_use(): void
    {
        $r = $this->registerTenant(['slug' => 'invite-lock']);
        $service = app(EmployeeService::class);
        $waiter = Role::query()->forTenant($r->tenant->id)->where('code', 'waiter')->value('id');
        $result = $this->inTenant($r->tenant, fn () => $service->invite(
            new EmployeeData('asha@example.com', 'Asha', null, null, null, new EmployeeAccessData([$waiter], BranchScope::All, [])),
            $r->owner,
        ));
        $user = User::factory()->create(['email' => 'asha@example.com']);

        // Another request is accepting the same invitation right now.
        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('employee_invitations')->where('id', $result->invitation->id)->lockForUpdate()->first();

        $this->expectLockWait(fn () => $service->accept($result->plainToken, $user));
        $this->assertSame(0, TenantMembership::acrossTenants()->where('user_id', $user->id)->count());

        // That request completes the acceptance; ours then sees it used.
        $other->table('employee_invitations')->where('id', $result->invitation->id)->update(['accepted_at' => now()]);
        $other->commit();

        $this->expectException(InvitationUnavailable::class);
        $service->accept($result->plainToken, $user);
    }

    public function test_ownership_transfer_waits_for_the_tenant_row_lock(): void
    {
        $r = $this->registerTenant(['slug' => 'owner-lock']);
        $target = $this->addMember($r->tenant, 'manager');
        $service = app(EmployeeService::class);

        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('tenants')->where('id', $r->tenant->id)->lockForUpdate()->first();

        $this->expectLockWait(fn () => $this->inTenant($r->tenant, fn () => $service->transferOwnership($target, $r->owner, 'password-for-tests-1')));
        $this->assertTrue((bool) TenantMembership::acrossTenants()->find($r->membership->id)->is_owner);
        $this->assertFalse((bool) TenantMembership::acrossTenants()->find($target->id)->is_owner);

        $other->commit();
        $this->inTenant($r->tenant, fn () => $service->transferOwnership($target, $r->owner, 'password-for-tests-1'));

        $this->assertSame([$target->id], TenantMembership::acrossTenants()->where('tenant_id', $r->tenant->id)->where('is_owner', true)->pluck('id')->all());

        // A second transfer by the former owner (e.g. a stale form in another tab) fails.
        $this->expectException(AuthorizationException::class);
        $this->inTenant($r->tenant, fn () => $service->transferOwnership($target, $r->owner, 'password-for-tests-1'));
    }
}
