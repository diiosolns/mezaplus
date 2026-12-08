<?php

namespace Tests\Feature\Customer;

use App\Enums\Customer\VerificationChannel;
use App\Exceptions\Campaign\CouponRejected;
use App\Exceptions\Customer\CustomerRejected;
use App\Models\Campaign\Coupon;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerVisit;
use App\Services\Campaign\CouponIssuanceService;
use App\Services\Customer\CustomerVerificationService;
use App\Services\Customer\CustomerVisitService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Real MySQL/MariaDB with committed data and a second connection (ADR-0019 §11, §13): two
 * phones of one customer claiming at once, two tills recording one receipt, and one code
 * confirmed twice at once are serialised by row locks; unique keys are the last defence.
 */
class CustomerConcurrencyTest extends TestCase
{
    use BuildsCustomers, DatabaseTruncation;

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
        } finally {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }
    }

    private function claimFor($r, $campaign, Customer $customer)
    {
        return $this->inTenant($r->tenant, fn () => app(CouponIssuanceService::class)->claim($campaign, $r->branch, null, $customer->fresh()));
    }

    public function test_two_phones_of_one_customer_cannot_pass_the_per_customer_limit(): void
    {
        $r = $this->livePortal('cc-limit')['r'];
        $campaign = $this->published($r, ['audience' => 'verified', 'per_customer_limit' => '1']);
        $customer = $this->verifiedCustomer($r, 'race@example.com');

        // The other phone is claiming for the same customer and holds the campaign lock.
        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('campaigns')->where('id', $campaign->id)->lockForUpdate()->first();
        $other->table('campaign_limits')->where('campaign_id', $campaign->id)->lockForUpdate()->first();
        $other->table('customers')->where('id', $customer->id)->lockForUpdate()->first();
        $this->expectLockWait(fn () => $this->claimFor($r, $campaign, $customer));

        $other->table('coupons')->insert([
            'tenant_id' => $r->tenant->id, 'campaign_id' => $campaign->id, 'customer_id' => $customer->id, 'branch_id' => $r->branch->id,
            'public_id' => (string) Str::ulid(), 'code_hash' => hash('sha256', 'other'), 'code_suffix' => 'ZZ', 'code_ciphertext' => 'x',
            'access_token_hash' => hash('sha256', 'other-token'), 'status' => 'claimed', 'claimed_at' => now(), 'expires_at' => now()->addDay(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $other->table('campaign_limits')->where('campaign_id', $campaign->id)->increment('claimed_count');
        $other->commit();

        try {
            $this->claimFor($r, $campaign, $customer);
            $this->fail('went over the per-customer limit');
        } catch (CouponRejected $e) {
            $this->assertSame('customer_limit', $e->reason);
        }
        $this->assertSame(1, Coupon::acrossTenants()->where('customer_id', $customer->id)->count());
    }

    public function test_two_tills_cannot_record_the_same_receipt(): void
    {
        $r = $this->livePortal('cc-receipt')['r'];
        $first = $this->verifiedCustomer($r, 'one@example.com');
        $second = $this->verifiedCustomer($r, 'two@example.com');

        // The other till is recording receipt T-1 for the first customer (not yet committed).
        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('customer_visits')->insert([
            'tenant_id' => $r->tenant->id, 'public_id' => (string) Str::ulid(), 'customer_id' => $first->id, 'branch_id' => $r->branch->id,
            'verified_by' => $r->owner->id, 'receipt_reference' => 'T-1', 'receipt_key' => 'T1', 'purchase_amount' => '1000.00', 'source' => 'staff',
            'idempotency_key' => (string) Str::uuid(), 'status' => 'recorded', 'visited_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $record = fn () => $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->record($second->fresh(), $r->branch,
            ['receipt' => 't 1', 'amount' => '1000', 'idempotency_key' => (string) Str::uuid()], $r->owner));
        $this->expectLockWait($record);
        $other->commit();

        try {
            $record();
            $this->fail('receipt counted twice');
        } catch (CustomerRejected $e) {
            $this->assertSame('duplicate_receipt', $e->reason);
        }
        $this->assertSame(1, CustomerVisit::acrossTenants()->count());
    }

    public function test_one_code_confirmed_twice_at_once_signs_in_once(): void
    {
        $r = $this->livePortal('cc-code')['r'];
        $this->enableEmail();
        $service = app(CustomerVerificationService::class);
        $issued = $this->inTenant($r->tenant, fn () => $service->request($r->tenant, VerificationChannel::Email, 'twice@example.com', 'en'));
        $code = $this->lastCode('twice@example.com');
        $confirm = fn () => $this->inTenant($r->tenant, fn () => app(CustomerVerificationService::class)->confirm(
            $r->tenant, $issued->challenge->public_id, $issued->binding, $code, ['privacy' => true]));

        // The other request is confirming the same code and holds the challenge.
        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('customer_verification_challenges')->where('id', $issued->challenge->id)->lockForUpdate()->first();
        $this->expectLockWait($confirm);
        $other->table('customer_verification_challenges')->where('id', $issued->challenge->id)->update(['verified_at' => now()]);
        $other->commit();

        try {
            $confirm();
            $this->fail('a used code worked again');
        } catch (CustomerRejected $e) {
            $this->assertSame('invalid_code', $e->reason);
        }
        $this->assertSame(0, Customer::acrossTenants()->count());
    }
}
