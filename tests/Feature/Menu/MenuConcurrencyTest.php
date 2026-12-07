<?php

namespace Tests\Feature\Menu;

use App\Enums\Menu\MenuItemStatus;
use App\Exceptions\Billing\QuotaExceeded;
use App\Models\Menu\MenuItem;
use App\Services\Menu\MenuItemService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Real MySQL/MariaDB with committed data and a second connection: the item quota is
 * reserved under the tenant row lock, so two staff adding the last allowed item at the same
 * moment cannot go over the plan limit (ADR-0016).
 */
class MenuConcurrencyTest extends TestCase
{
    use BuildsMenus, DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.mysql_second' => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        if (DB::connection('mysql_second')->transactionLevel() > 0) {
            DB::connection('mysql_second')->rollBack();
        }
        DB::purge('mysql_second');
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    private function expectLockWait(\Closure $action): void
    {
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            $action();
            $this->fail('Expected to wait for the other request');
        } catch (QueryException $e) {
            $this->assertSame(1205, (int) ($e->errorInfo[1] ?? 0));
        }
    }

    public function test_concurrent_item_creation_cannot_exceed_the_limit(): void
    {
        $r = $this->readyRestaurant(['slug' => 'item-race']);
        $this->setItemLimit($r, 2);
        $this->item($r, 'First');

        // Another request holds the quota lock and is creating the last allowed item.
        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('tenants')->where('id', $r->tenant->id)->lockForUpdate()->first();
        $this->expectLockWait(fn () => $this->item($r, 'Second (ours)'));

        $other->table('menu_items')->insert([
            'tenant_id' => $r->tenant->id, 'public_id' => (string) Str::ulid(), 'name' => 'Second (other)', 'slug' => 'second-other',
            'base_price' => '1000.00', 'currency' => 'TZS', 'is_featured' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $other->commit();

        app()->forgetScopedInstances();
        try {
            $this->item($r, 'Third');
            $this->fail('went over the limit');
        } catch (QuotaExceeded) {
            $this->assertSame(2, MenuItem::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
        }
    }

    public function test_restoring_an_item_waits_for_the_quota_lock(): void
    {
        $r = $this->readyRestaurant(['slug' => 'restore-race']);
        $item = $this->item($r, 'Archived');
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->setStatus($item, MenuItemStatus::Archived, $r->owner));

        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('tenants')->where('id', $r->tenant->id)->lockForUpdate()->first();
        app()->forgetScopedInstances();
        $this->expectLockWait(fn () => $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->setStatus($item, MenuItemStatus::Active, $r->owner)));
        $other->rollBack();

        app()->forgetScopedInstances();
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->setStatus($item, MenuItemStatus::Active, $r->owner));
        $this->assertSame('active', MenuItem::acrossTenants()->findOrFail($item->id)->status->value);
    }
}
