<?php

namespace Tests\Feature\Restaurant;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Exceptions\Restaurant\DuplicateTableNumber;
use App\Models\Restaurant\RestaurantTable;
use App\Services\Restaurant\TableService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Real MySQL/MariaDB with committed data and a second connection: the unique index on
 * (tenant, branch, table number) decides races between two staff adding the same table,
 * and the loser gets the friendly duplicate error instead of a database error.
 */
class RestaurantConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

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

    private function insertFromSecondConnection(TenantRegistrationResult $r, string $number): void
    {
        DB::connection('mysql_second')->table('restaurant_tables')->insert([
            'tenant_id' => $r->tenant->id, 'branch_id' => $r->branch->id, 'public_id' => strtolower((string) Str::ulid()),
            'table_number' => $number, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_an_uncommitted_insert_of_the_same_number_makes_the_other_request_wait(): void
    {
        $r = $this->registerTenant(['slug' => 'race-wait']);
        DB::connection('mysql_second')->beginTransaction();
        $this->insertFromSecondConnection($r, 'T5');

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            $this->inTenant($r->tenant, fn () => app(TableService::class)->create($r->branch, ['table_number' => 't5'], $r->owner));
            $this->fail('The insert should have waited on the unique index');
        } catch (QueryException $e) {
            $this->assertSame(1205, (int) ($e->errorInfo[1] ?? 0));
        }

        DB::connection('mysql_second')->rollBack();
        $table = $this->inTenant($r->tenant, fn () => app(TableService::class)->create($r->branch, ['table_number' => 't5'], $r->owner));
        $this->assertSame('t5', $table->table_number, 'free again once the other transaction rolled back');
    }

    public function test_the_loser_of_a_race_gets_the_duplicate_error(): void
    {
        $r = $this->registerTenant(['slug' => 'race-lose']);

        // Another request commits "T7" after this one checked the number was free.
        $raced = false;
        RestaurantTable::creating(function () use ($r, &$raced): void {
            if (! $raced) {
                $raced = true;
                $this->insertFromSecondConnection($r, 'T7');
            }
        });

        try {
            $this->inTenant($r->tenant, fn () => app(TableService::class)->create($r->branch, ['table_number' => 't7'], $r->owner));
            $this->fail('The duplicate should have been refused');
        } catch (DuplicateTableNumber $e) {
            $this->assertSame('table_number', $e->field);
        }

        $this->assertTrue($raced);
        $this->assertSame(['T7'], RestaurantTable::acrossTenants()->where('branch_id', $r->branch->id)->pluck('table_number')->all());
        $this->assertSame(0, DB::table('activity_logs')->where('action', 'table.created')->count(), 'nothing recorded for the refused insert');
    }
}
