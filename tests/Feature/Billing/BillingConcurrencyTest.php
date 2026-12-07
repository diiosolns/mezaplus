<?php

namespace Tests\Feature\Billing;

use App\Exceptions\Billing\InvoiceNotPayable;
use App\Exceptions\Billing\QuotaExceeded;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Services\Billing\FeatureAccessService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\SubscriptionService;
use App\Services\Tenancy\BranchService;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

/**
 * Real InnoDB row locks with committed data and a second connection: quota reservations
 * serialise on the restaurant row (no two requests can both take the last place), and
 * payments serialise on the subscription row (lock order subscription → invoice).
 */
class BillingConcurrencyTest extends TestCase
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

    public function test_reserve_requires_a_transaction(): void
    {
        $r = $this->registerTenant(['slug' => 'quota-tx', 'plan' => 'starter']);

        $this->expectException(LogicException::class);
        app(FeatureAccessService::class)->reserve($r->tenant, 'branches.limit');
    }

    public function test_concurrent_branch_creation_cannot_exceed_the_limit(): void
    {
        $r = $this->registerTenant(['slug' => 'quota-race', 'plan' => 'business']); // 3 branches, 1 used
        $this->addBranch($r->tenant, 'Second');
        $service = app(BranchService::class);

        // Another request holds the quota lock and is creating the last allowed branch.
        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('tenants')->where('id', $r->tenant->id)->lockForUpdate()->first();

        $this->expectLockWait(fn () => $this->inTenant($r->tenant, fn () => $service->create(['name' => 'Third', 'slug' => 'third'], $r->owner)));

        $other->table('branches')->insert([
            'public_id' => (string) Str::ulid(), 'tenant_id' => $r->tenant->id, 'name' => 'Third (other)',
            'slug' => 'third-other', 'status' => 'active', 'is_primary' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $other->commit();

        // After the other request committed, ours sees the limit reached.
        $this->expectException(QuotaExceeded::class);
        $this->inTenant($r->tenant, fn () => $service->create(['name' => 'Fourth', 'slug' => 'fourth'], $r->owner));
    }

    public function test_payment_waits_for_the_subscription_lock_and_cannot_double_pay(): void
    {
        $r = $this->registerTenant(['slug' => 'pay-race']);
        $platform = $this->platformOwner();
        $invoice = app(SubscriptionService::class)->renew($r->tenant, $r->owner);
        $payments = app(PaymentService::class);

        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('tenant_subscriptions')->where('tenant_id', $r->tenant->id)->lockForUpdate()->first();

        $this->expectLockWait(fn () => $payments->record($invoice, ['amount' => '50000', 'method' => 'bank_transfer', 'reference' => 'RACE-1'], $platform));
        $other->rollBack();

        $payments->record($invoice, ['amount' => '50000', 'method' => 'bank_transfer', 'reference' => 'RACE-1'], $platform);
        try {
            $payments->record($invoice, ['amount' => '50000', 'method' => 'cash', 'reference' => 'RACE-2'], $platform);
            $this->fail('paid twice');
        } catch (InvoiceNotPayable) {
        }

        $this->assertSame(1, Payment::acrossTenants()->count());
        $this->assertSame('50000.00', (string) Invoice::acrossTenants()->findOrFail($invoice->id)->amount_paid);
    }

    public function test_database_rejects_a_duplicate_reference_even_without_the_service_check(): void
    {
        $r = $this->registerTenant(['slug' => 'pay-unique']);
        $invoice = app(SubscriptionService::class)->renew($r->tenant, $r->owner);
        $row = [
            'tenant_id' => $r->tenant->id, 'invoice_id' => $invoice->id, 'amount' => '1.00', 'currency' => 'TZS',
            'method' => 'cash', 'reference' => 'DUP', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('payments')->insert($row + ['public_id' => (string) Str::ulid()]);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('payments')->insert($row + ['public_id' => (string) Str::ulid()]);
    }
}
