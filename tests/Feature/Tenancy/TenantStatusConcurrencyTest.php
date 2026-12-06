<?php

namespace Tests\Feature\Tenancy;

use App\Enums\Tenancy\TenantStatus;
use App\Exceptions\Tenancy\InvalidTenantTransition;
use App\Models\Tenancy\Tenant;
use App\Services\Tenancy\TenantStatusService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Locking on real MySQL/MariaDB InnoDB: committed data and a second connection, so the
 * row lock taken by TenantStatusService is observable (RefreshDatabase's wrapping
 * transaction would hide it).
 */
class TenantStatusConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.mysql_second' => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        DB::connection('mysql_second')->rollBack();
        DB::purge('mysql_second');

        // This class commits real rows; leave the database empty for the RefreshDatabase
        // classes that may run after it (random order).
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    public function test_status_change_waits_for_a_concurrent_lock_on_the_tenant_row(): void
    {
        $platform = $this->platformOwner();
        $tenant = $this->registerTenant(['slug' => 'locked'], status: TenantStatus::Pending)->tenant;

        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('tenants')->where('id', $tenant->id)->lockForUpdate()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            app(TenantStatusService::class)->transition($tenant, TenantStatus::Active, $platform);
            $this->fail('The transition should have waited for the row lock');
        } catch (QueryException $e) {
            $this->assertContains((int) ($e->errorInfo[1] ?? 0), [1205], 'Expected a lock wait timeout');
        }

        $this->assertSame(TenantStatus::Pending, Tenant::query()->find($tenant->id)->status);
        $this->assertSame(0, DB::table('activity_logs')->where('action', 'tenant.status_changed')->count());

        // Once the other transaction finishes, the change goes through.
        $other->commit();
        app(TenantStatusService::class)->transition($tenant, TenantStatus::Active, $platform);
        $this->assertSame(TenantStatus::Active, Tenant::query()->find($tenant->id)->status);
    }

    public function test_transition_is_validated_against_the_locked_current_row_not_a_stale_model(): void
    {
        $platform = $this->platformOwner();
        $stale = $this->registerTenant(['slug' => 'stale'], status: TenantStatus::Pending)->tenant;

        // Another administrator archived it meanwhile (committed on another connection).
        DB::connection('mysql_second')->table('tenants')->where('id', $stale->id)->update(['status' => 'archived']);

        $this->assertSame(TenantStatus::Pending, $stale->status); // our copy is stale

        $this->expectException(InvalidTenantTransition::class);

        try {
            app(TenantStatusService::class)->transition($stale, TenantStatus::Active, $platform);
        } finally {
            $this->assertSame('archived', DB::table('tenants')->where('id', $stale->id)->value('status'));
        }
    }

    public function test_duplicate_membership_is_prevented_by_the_unique_index(): void
    {
        $r = $this->registerTenant(['slug' => 'members']);

        $this->expectException(QueryException::class);

        DB::table('tenant_memberships')->insert([
            'tenant_id' => $r->tenant->id, 'user_id' => $r->owner->id, 'is_owner' => false,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
