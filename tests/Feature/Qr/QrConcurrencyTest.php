<?php

namespace Tests\Feature\Qr;

use App\Exceptions\Billing\QuotaExceeded;
use App\Models\Qr\QrCode;
use App\Services\Qr\QRCodeService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Real MySQL/MariaDB with committed data and a second connection: QR codes are reserved
 * under the restaurant row lock, so two staff creating or reactivating the last allowed code
 * at the same moment cannot exceed the plan limit (ADR-0017 decision 5).
 */
class QrConcurrencyTest extends TestCase
{
    use BuildsPortal, DatabaseTruncation;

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

    public function test_concurrent_creation_cannot_exceed_the_limit(): void
    {
        $live = $this->livePortal('qr-race');
        $r = $live['r'];
        $this->setQrLimit($r, 2);
        $this->tableCode($live);

        // Another request holds the quota lock and is creating the last allowed code.
        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('tenants')->where('id', $r->tenant->id)->lockForUpdate()->first();
        $this->expectLockWait(fn () => $this->qr($r, ['type' => 'restaurant', 'name' => 'Ours']));

        $other->table('qr_codes')->insert([
            'tenant_id' => $r->tenant->id, 'public_id' => (string) Str::ulid(), 'public_token' => QRCodeService::token(),
            'type' => 'restaurant', 'name' => 'Theirs', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $other->commit();

        app()->forgetScopedInstances();
        try {
            $this->qr($r, ['type' => 'restaurant', 'name' => 'Third']);
            $this->fail('went over the limit');
        } catch (QuotaExceeded) {
            $this->assertSame(2, QrCode::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
        }
    }

    public function test_reactivation_waits_for_the_quota_lock(): void
    {
        $live = $this->livePortal('qr-reactivate-race');
        $r = $live['r'];
        $code = $this->tableCode($live);
        $this->inTenant($r->tenant, fn () => app(QRCodeService::class)->deactivate($code, $r->owner));

        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('tenants')->where('id', $r->tenant->id)->lockForUpdate()->first();
        app()->forgetScopedInstances();
        $this->expectLockWait(fn () => $this->inTenant($r->tenant, fn () => app(QRCodeService::class)->activate($code, $r->owner)));
        $other->rollBack();

        app()->forgetScopedInstances();
        $this->inTenant($r->tenant, fn () => app(QRCodeService::class)->activate($code, $r->owner));
        $this->assertSame('active', QrCode::acrossTenants()->findOrFail($code->id)->status->value);
    }
}
