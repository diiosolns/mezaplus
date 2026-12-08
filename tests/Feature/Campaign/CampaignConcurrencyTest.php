<?php

namespace Tests\Feature\Campaign;

use App\Exceptions\Campaign\CouponRejected;
use App\Models\Campaign\CampaignLimit;
use App\Models\Campaign\Coupon;
use App\Models\Campaign\CouponRedemption;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Real MySQL/MariaDB with committed data and a second connection (ADR-0018 §5, §9): a claim
 * or redemption holds the campaign and limits rows, so two phones claiming the last voucher,
 * or two tills redeeming the same code at the same moment, are serialised; whoever comes second
 * sees the result of the first. Unique keys are the last line of defence.
 */
class CampaignConcurrencyTest extends TestCase
{
    use BuildsCampaigns, DatabaseTruncation;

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

    public function test_concurrent_claims_cannot_exceed_the_quota(): void
    {
        $live = $this->livePortal('claim-race');
        $r = $live['r'];
        $campaign = $this->published($r, ['max_claims' => '2']);
        $this->claim($r, $campaign);

        // Another phone is claiming the last voucher and holds the campaign lock.
        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('campaigns')->where('id', $campaign->id)->lockForUpdate()->first();
        $this->expectLockWait(fn () => $this->claim($r, $campaign));

        $other->table('campaign_limits')->where('campaign_id', $campaign->id)->update(['claimed_count' => 2]);
        $other->commit();

        try {
            $this->claim($r, $campaign);
            $this->fail('went over the quota');
        } catch (CouponRejected $e) {
            $this->assertSame('quota', $e->reason);
        }
        $this->assertSame(1, Coupon::acrossTenants()->where('campaign_id', $campaign->id)->count());
        $this->assertSame(2, CampaignLimit::acrossTenants()->where('campaign_id', $campaign->id)->value('claimed_count'));
    }

    public function test_two_tills_cannot_redeem_the_same_voucher(): void
    {
        $live = $this->livePortal('redeem-race');
        $r = $live['r'];
        $campaign = $this->published($r);
        $voucher = $this->claim($r, $campaign);

        // The other till is redeeming this voucher and holds the locks in the same order.
        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('campaigns')->where('id', $campaign->id)->lockForUpdate()->first();
        $other->table('campaign_limits')->where('campaign_id', $campaign->id)->lockForUpdate()->first();
        $other->table('coupons')->where('id', $voucher->coupon->id)->lockForUpdate()->first();
        $this->expectLockWait(fn () => $this->redeem($r, $voucher->code));

        $other->table('coupon_redemptions')->insert([
            'tenant_id' => $r->tenant->id, 'public_id' => (string) Str::ulid(), 'campaign_id' => $campaign->id, 'coupon_id' => $voucher->coupon->id,
            'branch_id' => $r->branch->id, 'redeemed_by' => $r->owner->id, 'idempotency_key' => (string) Str::uuid(), 'receipt_reference' => 'OTHER-1',
            'receipt_key' => 'OTHER1', 'purchase_amount' => '20000.00', 'eligible_amount' => '20000.00', 'discount_amount' => '4000.00',
            'qualifying_items' => '[]', 'redeemed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $other->table('coupons')->where('id', $voucher->coupon->id)->update(['status' => 'redeemed', 'redeemed_at' => now()]);
        $other->table('campaign_limits')->where('campaign_id', $campaign->id)->increment('redeemed_count');
        $other->commit();

        try {
            $this->redeem($r, $voucher->code);
            $this->fail('redeemed twice');
        } catch (CouponRejected $e) {
            $this->assertSame('redeemed', $e->reason);
        }
        $this->assertSame(1, CouponRedemption::acrossTenants()->where('coupon_id', $voucher->coupon->id)->count());
        $this->assertSame(1, CampaignLimit::acrossTenants()->where('campaign_id', $campaign->id)->value('redeemed_count'));

        // Even code that skipped the locks could not record a second redemption.
        try {
            DB::table('coupon_redemptions')->insert([
                'tenant_id' => $r->tenant->id, 'public_id' => (string) Str::ulid(), 'campaign_id' => $campaign->id, 'coupon_id' => $voucher->coupon->id,
                'branch_id' => $r->branch->id, 'redeemed_by' => $r->owner->id, 'idempotency_key' => (string) Str::uuid(), 'receipt_reference' => 'X',
                'receipt_key' => 'X', 'purchase_amount' => '1.00', 'eligible_amount' => '1.00', 'discount_amount' => '0.20',
                'qualifying_items' => '[]', 'redeemed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->fail('second redemption row accepted');
        } catch (QueryException $e) {
            $this->assertSame(1062, (int) ($e->errorInfo[1] ?? 0));
        }
    }

    public function test_the_same_request_sent_twice_at_once_redeems_once(): void
    {
        $live = $this->livePortal('replay-race');
        $r = $live['r'];
        $campaign = $this->published($r);
        $first = $this->claim($r, $campaign);
        $key = (string) Str::uuid();

        $done = $this->redeem($r, $first->code, ['idempotency_key' => $key, 'receipt' => 'R-1']);
        $this->assertFalse($done->replayed);
        $again = $this->redeem($r, $first->code, ['idempotency_key' => $key, 'receipt' => 'R-1']);
        $this->assertTrue($again->replayed);
        $this->assertSame($done->redemption->id, $again->redemption->id);

        // The key cannot be reused for another voucher.
        $second = $this->claim($r, $campaign);
        try {
            $this->redeem($r, $second->code, ['idempotency_key' => $key, 'receipt' => 'R-2']);
            $this->fail('key reused');
        } catch (CouponRejected $e) {
            $this->assertSame('idempotency', $e->reason);
        }
        $this->assertSame(1, CouponRedemption::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
    }
}
