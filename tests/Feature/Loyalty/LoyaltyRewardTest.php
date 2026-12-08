<?php

namespace Tests\Feature\Loyalty;

use App\Enums\Loyalty\RewardStatus;
use App\Jobs\Loyalty\ExpireRewardClaimsJob;
use App\Models\Loyalty\LoyaltyPointLot;
use App\Models\Loyalty\LoyaltyRewardRedemption;
use App\Models\Loyalty\LoyaltyTransaction;
use App\Services\Loyalty\LoyaltyExpiryService;
use App\Services\Loyalty\LoyaltyProgramService;
use App\Services\Loyalty\LoyaltyRewardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 10 rewards (ADR-0020 §10–13, §15): claims deduct at once and issue a secure voucher;
 * staff redeem it once; void, expiry and redemption reversal give the units back.
 */
class LoyaltyRewardTest extends TestCase
{
    use BuildsLoyalty, RefreshDatabase;

    public function test_a_claim_deducts_and_issues_a_single_use_voucher(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('reward-claim');
        $customer = $this->verifiedCustomer($r, 'claim@example.com');
        $this->earn($r, $customer, '60000');
        $reward = $this->reward($r, $program);
        $key = (string) Str::uuid();

        $result = $this->claimReward($r, $customer, $reward, $key);
        $this->assertFalse($result->replayed);
        $this->assertTrue($this->claimReward($r, $customer, $reward, $key)->replayed, 'a double tap claims once');
        $this->assertSame(100, $this->balance($r, $customer));

        $claim = $result->claim;
        $code = $this->inTenant($r->tenant, fn () => $claim->fresh()->plainCode());
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{10}$/', $code);
        $row = (array) DB::table('loyalty_reward_claims')->first();
        $this->assertStringNotContainsString($code, json_encode($row), 'the code is stored hashed and encrypted only');
        $this->assertSame(now()->addDays(30)->toDateString(), $claim->expires_at->toDateString());

        // Staff redeem it once, with a receipt; a second use is refused, a retry is idempotent.
        $context = ['receipt' => 'R-500', 'amount' => '20000', 'idempotency_key' => (string) Str::uuid()];
        $redemption = $this->redeemReward($r, strtolower(substr($code, 0, 5).' '.substr($code, 5)), $context);
        $this->assertSame($redemption->id, $this->redeemReward($r, $code, $context)->id);
        $this->loyaltyRejected('redeemed', fn () => $this->redeemReward($r, $code));
        $this->assertSame('redeemed', $claim->fresh()->status->value);
        $this->assertSame(1, LoyaltyRewardRedemption::acrossTenants()->count());
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'loyalty.reward_redeemed')->count());

        $this->loyaltyRejected('receipt', fn () => $this->redeemReward($r, $code, ['receipt' => '']));
        $this->loyaltyRejected('not_found', fn () => $this->redeemReward($r, 'AAAAAAAAAA'));
        $this->assertSame([], $this->reconcile($r, $customer));
    }

    public function test_claims_check_balance_stock_limit_status_and_membership(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('reward-rules');
        $customer = $this->verifiedCustomer($r, 'rules@example.com');
        $stranger = $this->verifiedCustomer($r, 'stranger@example.com');
        $this->earn($r, $customer, '200000');
        $reward = $this->reward($r, $program, ['required_units' => '100', 'stock_limit' => '2', 'per_customer_limit' => '1']);
        $other = $this->reward($r, $program, ['name' => 'Big prize', 'required_units' => '5000']);

        $this->loyaltyRejected('not_member', fn () => $this->claimReward($r, $stranger, $reward));
        $this->loyaltyRejected('insufficient', fn () => $this->claimReward($r, $customer, $other));
        $this->claimReward($r, $customer, $reward);
        $this->loyaltyRejected('limit', fn () => $this->claimReward($r, $customer, $reward));

        $second = $this->verifiedCustomer($r, 'second@example.com');
        $third = $this->verifiedCustomer($r, 'third@example.com');
        $this->earn($r, $second, '20000');
        $this->earn($r, $third, '20000');
        $this->claimReward($r, $second, $reward);
        $this->loyaltyRejected('stock', fn () => $this->claimReward($r, $third, $reward));
        $this->assertSame(2, $reward->fresh()->claimed_count);

        $this->inTenant($r->tenant, fn () => app(LoyaltyProgramService::class)->setRewardStatus($other->fresh(), RewardStatus::Inactive, $r->owner));
        app()->forgetScopedInstances();
        $this->loyaltyRejected('unavailable', fn () => $this->claimReward($r, $customer, $other));
        $this->assertSame(1900, $this->balance($r, $customer));
    }

    public function test_paused_allows_claims_restricted_stops_claims_but_honours_issued_vouchers(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('reward-restricted');
        $customer = $this->verifiedCustomer($r, 'restricted@example.com');
        $this->earn($r, $customer, '50000');
        $reward = $this->reward($r, $program, ['required_units' => '100']);

        $this->inTenant($r->tenant, fn () => app(LoyaltyProgramService::class)->pause($program, $r->owner));
        app()->forgetScopedInstances();
        $claim = $this->claimReward($r, $customer, $reward)->claim;
        $code = $this->inTenant($r->tenant, fn () => $claim->fresh()->plainCode());

        $this->restrict($r);
        $this->loyaltyRejected('unavailable', fn () => $this->claimReward($r, $customer, $reward));
        $this->redeemReward($r, $code);
        $this->assertSame('redeemed', $claim->fresh()->status->value);
        $this->assertSame(400, $this->balance($r, $customer), 'balances are kept');
    }

    public function test_redemption_only_at_programme_branches_within_staff_scope(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('reward-branch');
        $outside = $this->addBranch($r->tenant, 'Airport');
        $customer = $this->verifiedCustomer($r, 'branch@example.com');
        $this->earn($r, $customer, '50000');
        $claim = $this->claimReward($r, $customer, $this->reward($r, $program, ['required_units' => '100']))->claim;
        $code = $this->inTenant($r->tenant, fn () => $claim->fresh()->plainCode());

        $this->loyaltyRejected('branch', fn () => $this->redeemReward($r, $code, branch: $outside));
        $waiter = $this->addMember($r->tenant, 'waiter')->user;
        $this->loyaltyRejected('forbidden', fn () => $this->redeemReward($r, $code, user: $waiter));
        $limited = $this->limitToBranches($this->addMember($r->tenant, 'cashier'), [$outside]);
        $this->loyaltyRejected('forbidden', fn () => $this->redeemReward($r, $code, user: $limited->user));
        $cashier = $this->addMember($r->tenant, 'cashier')->user;
        $this->redeemReward($r, $code, user: $cashier);
        $this->assertSame('redeemed', $claim->fresh()->status->value);
    }

    public function test_void_expiry_and_redemption_reversal_refund_to_the_original_lots(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('reward-refund', ['expiry_days' => '60']);
        $customer = $this->verifiedCustomer($r, 'refund@example.com');
        $this->earn($r, $customer, '50000');
        $reward = $this->reward($r, $program, ['required_units' => '200', 'validity_days' => '5']);

        // Void (loyalty.adjust, reason): units back to the same lot.
        $claim = $this->claimReward($r, $customer, $reward)->claim;
        $this->assertSame(300, $this->balance($r, $customer));
        $this->loyaltyRejected('forbidden', fn () => $this->inTenant($r->tenant, fn () => app(LoyaltyRewardService::class)->void($claim, 'Customer changed mind', $this->addMember($r->tenant, 'cashier')->user)));
        $this->inTenant($r->tenant, fn () => app(LoyaltyRewardService::class)->void($claim, 'Customer changed mind', $r->owner));
        app()->forgetScopedInstances();
        $this->assertSame(['void', 500], [$claim->fresh()->status->value, $this->balance($r, $customer)]);
        $this->assertSame(500, LoyaltyPointLot::acrossTenants()->sole()->remaining_points);
        $this->assertSame(0, $reward->fresh()->claimed_count);

        // Expiry job: the unused voucher expires and the units come back, once.
        $claim = $this->claimReward($r, $customer, $reward)->claim;
        $this->travel(6)->days();
        (new ExpireRewardClaimsJob)->handle(app(LoyaltyExpiryService::class));
        (new ExpireRewardClaimsJob)->handle(app(LoyaltyExpiryService::class));
        app()->forgetScopedInstances();
        $this->assertSame(['expired', 500], [$claim->fresh()->status->value, $this->balance($r, $customer)]);
        $this->assertSame(2, LoyaltyTransaction::acrossTenants()->where('transaction_type', 'refund')->count());

        // Redemption reversal within 7 days refunds; later it is refused.
        $claim = $this->claimReward($r, $customer, $reward)->claim;
        $code = $this->inTenant($r->tenant, fn () => $claim->fresh()->plainCode());
        $redemption = $this->redeemReward($r, $code);
        $this->inTenant($r->tenant, fn () => app(LoyaltyRewardService::class)->reverseRedemption($redemption, 'Wrong reward given', $r->owner));
        app()->forgetScopedInstances();
        $this->assertSame(['void', 500], [$claim->fresh()->status->value, $this->balance($r, $customer)]);
        $this->assertNotNull($redemption->fresh()->reversed_at);
        $this->loyaltyRejected('status', fn () => $this->inTenant($r->tenant, fn () => app(LoyaltyRewardService::class)->reverseRedemption($redemption->fresh(), 'Again please', $r->owner)));

        $claim = $this->claimReward($r, $customer, $reward)->claim;
        $redemption = $this->redeemReward($r, $this->inTenant($r->tenant, fn () => $claim->fresh()->plainCode()));
        $this->travel(8)->days();
        $this->loyaltyRejected('too_late', fn () => $this->inTenant($r->tenant, fn () => app(LoyaltyRewardService::class)->reverseRedemption($redemption, 'Too late now', $r->owner)));
        $this->assertSame([], $this->reconcile($r, $customer));
    }

    public function test_a_refund_of_units_whose_lot_expired_meanwhile_gets_a_new_30_day_lot(): void
    {
        ['r' => $r, 'program' => $program] = $this->loyaltyRestaurant('reward-refund-expired', ['expiry_days' => '10']);
        $customer = $this->verifiedCustomer($r, 'late@example.com');
        $this->earn($r, $customer, '50000');
        $reward = $this->reward($r, $program, ['required_units' => '200', 'validity_days' => '30']);
        $claim = $this->claimReward($r, $customer, $reward)->claim;

        $this->travel(11)->days();
        $this->inTenant($r->tenant, fn () => app(LoyaltyExpiryService::class)->expireLots());
        $this->assertSame(0, $this->balance($r, $customer), 'the unused 300 expired');

        $this->inTenant($r->tenant, fn () => app(LoyaltyRewardService::class)->void($claim, 'Kitchen closed early', $r->owner));
        app()->forgetScopedInstances();
        $this->assertSame(200, $this->balance($r, $customer));
        $lot = LoyaltyPointLot::acrossTenants()->latest('id')->first();
        $this->assertSame([200, now()->addDays(30)->toDateString()], [$lot->remaining_points, $lot->expires_at->toDateString()]);
        $this->assertSame([], $this->reconcile($r, $customer));
    }
}
