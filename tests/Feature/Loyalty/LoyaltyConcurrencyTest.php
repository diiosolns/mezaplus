<?php

namespace Tests\Feature\Loyalty;

use App\Models\Loyalty\LoyaltyRewardClaim;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Services\Loyalty\LoyaltyExpiryService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Real MySQL/MariaDB with committed data and a second connection (ADR-0020 §7, §10, lock
 * order): a claim waits while another request holds the customer, account or lots; a reward
 * voucher being redeemed at another till cannot be used twice; expiry waits for a claim in
 * progress. The CHECK constraints are the last defence against a negative balance.
 */
class LoyaltyConcurrencyTest extends TestCase
{
    use BuildsLoyalty, DatabaseTruncation;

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
            app()->forgetScopedInstances();
        }
    }

    public function test_two_claims_at_once_cannot_overdraw_the_balance(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('lc-claims');
        $customer = $this->verifiedCustomer($r, 'race@example.com');
        $this->earn($r, $customer, '50000');
        $reward = $this->reward($r, $program, ['required_units' => '300']);
        $account = $this->account($r, $customer);

        // Another phone of the same member is claiming: it holds the customer, account and lots.
        $other = DB::connection('mysql_second');
        foreach (['customers' => ['id', $customer->id], 'loyalty_accounts' => ['id', $account->id], 'loyalty_point_lots' => ['account_id', $account->id]] as $table => [$column, $id]) {
            $other->beginTransaction();
            $other->table($table)->where($column, $id)->lockForUpdate()->get();
            $this->expectLockWait(fn () => $this->claimReward($r, $customer, $reward));
            $other->rollBack();
        }
        $this->assertSame(0, LoyaltyRewardClaim::acrossTenants()->count());

        // Serialised, the first claim wins and the second sees the new balance.
        $this->claimReward($r, $customer, $reward);
        $this->loyaltyRejected('insufficient', fn () => $this->claimReward($r, $customer, $reward));
        $this->assertSame(200, $this->balance($r, $customer));
        $this->assertSame([], $this->reconcile($r, $customer));

        // Even a write that skips the services cannot make a balance or lot negative.
        foreach (["UPDATE loyalty_accounts SET points_balance = -1 WHERE id = {$account->id}",
            "UPDATE loyalty_point_lots SET remaining_points = -1 WHERE account_id = {$account->id}"] as $sql) {
            try {
                DB::statement($sql);
                $this->fail('negative accepted: '.$sql);
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_a_reward_voucher_is_used_once_even_at_two_tills(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('lc-redeem');
        $customer = $this->verifiedCustomer($r, 'till@example.com');
        $this->earn($r, $customer, '50000');
        $claim = $this->claimReward($r, $customer, $this->reward($r, $program, ['required_units' => '100']))->claim;
        $code = $this->inTenant($r->tenant, fn () => $claim->fresh()->plainCode());

        // Till 2 is redeeming the same voucher and holds its row: till 1 waits.
        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('loyalty_reward_claims')->where('id', $claim->id)->lockForUpdate()->first();
        $this->expectLockWait(fn () => $this->redeemReward($r, $code));

        // Till 2 finishes first: till 1 is then told the reward was used.
        $other->table('loyalty_reward_claims')->where('id', $claim->id)->update(['status' => 'redeemed', 'redeemed_at' => now()]);
        $other->commit();
        $this->loyaltyRejected('redeemed', fn () => $this->redeemReward($r, $code));
        $this->assertSame(0, DB::table('loyalty_reward_redemptions')->count());

        // One redemption row per voucher, whatever the code does.
        $this->expectException(QueryException::class);
        foreach ([1, 2] as $i) {
            DB::table('loyalty_reward_redemptions')->insert(['tenant_id' => $r->tenant->id, 'public_id' => strtoupper(str_pad((string) $i, 26, '0')), 'claim_id' => $claim->id,
                'branch_id' => $r->branch->id, 'receipt_reference' => 'R'.$i, 'receipt_key' => 'r'.$i, 'idempotency_key' => 'key-'.$i.'-0000000000000', 'redeemed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_expiry_waits_for_a_claim_in_progress_and_never_expires_spent_units(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('lc-expiry', ['expiry_days' => '10']);
        $customer = $this->verifiedCustomer($r, 'exp@example.com');
        $this->earn($r, $customer, '50000');
        $account = $this->account($r, $customer);
        $this->travel(11)->days();

        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('loyalty_accounts')->where('id', $account->id)->lockForUpdate()->first();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $result = app(LoyaltyExpiryService::class)->expireLots();   // logs and skips the busy account
        DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        $this->assertSame(0, $result['lots']);
        $other->rollBack();

        app()->forgetScopedInstances();
        $this->assertSame(1, app(LoyaltyExpiryService::class)->expireLots()['lots']);
        $this->assertSame(0, app(LoyaltyExpiryService::class)->expireLots()['lots'], 'nothing left to expire');
        $this->assertSame(-500, (int) LoyaltyTransaction::acrossTenants()->where('transaction_type', 'expire')->sum('amount'));
        $this->assertSame([], $this->reconcile($r, $customer));
    }
}
