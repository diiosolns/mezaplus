<?php

namespace Tests\Feature\Campaign;

use App\Enums\Campaign\CouponStatus;
use App\Events\Campaign\CouponRedeemed;
use App\Exceptions\Campaign\CouponRejected;
use App\Jobs\Campaign\ExpireCouponsJob;
use App\Models\Audit\ActivityLog;
use App\Models\Campaign\CampaignLimit;
use App\Models\Campaign\Coupon;
use App\Models\Campaign\CouponRedemption;
use App\Models\Menu\MenuItem;
use App\Models\Qr\EngagementEvent;
use App\Services\Campaign\CampaignService;
use App\Services\Campaign\CouponRedemptionService;
use App\Services\Menu\MenuBranchOverrideService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Phase 08 validation, redemption and reversal (SRS §05, §10; ADR-0018 §9–14). */
class CouponRedemptionTest extends TestCase
{
    use BuildsCampaigns, RefreshDatabase;

    private function rejected(string $reason, \Closure $action): CouponRejected
    {
        try {
            $action();
        } catch (CouponRejected $e) {
            $this->assertSame($reason, $e->reason, $e->getMessage());

            return $e;
        }
        $this->fail("Expected a rejection ($reason)");
    }

    private function coupon(int $id): Coupon
    {
        return Coupon::acrossTenants()->findOrFail($id);
    }

    public function test_valid_claim_to_redemption_with_percentage_and_cap(): void
    {
        $live = $this->livePortal('redeem-basic');
        $r = $live['r'];
        $campaign = $this->published($r, ['max_discount_amount' => '3000']);
        $voucher = $this->claim($r, $campaign);
        $this->assertSame(CouponStatus::Claimed, $this->coupon($voucher->coupon->id)->status, 'a claim is provisional');

        $cashier = $this->addMember($r->tenant, 'cashier')->user;
        $check = $this->inTenant($r->tenant, fn () => app(CouponRedemptionService::class)->validate(strtolower(substr($voucher->code, 0, 5).' '.substr($voucher->code, 5)), $r->branch, $cashier));
        $this->assertTrue($check->usable);
        $this->assertSame(CouponStatus::Claimed, $this->coupon($voucher->coupon->id)->status, 'validate changes nothing');

        Event::fake([CouponRedeemed::class]);
        $result = $this->redeem($r, $voucher->code, ['amount' => '12,000.50', 'receipt' => 'A-100'], $cashier);
        $this->assertFalse($result->replayed);
        $this->assertSame(['12000.50', '12000.50', '2400.10'], [(string) $result->redemption->purchase_amount, (string) $result->redemption->eligible_amount, (string) $result->redemption->discount_amount]);
        Event::assertDispatched(CouponRedeemed::class);

        $coupon = $this->coupon($voucher->coupon->id);
        $this->assertSame(CouponStatus::Redeemed, $coupon->status);
        $this->assertNotNull($coupon->redeemed_at);
        $this->assertSame([1, 1], [CampaignLimit::acrossTenants()->where('campaign_id', $campaign->id)->value('claimed_count'), CampaignLimit::acrossTenants()->where('campaign_id', $campaign->id)->value('redeemed_count')]);

        // The cap applies on a big bill.
        $second = $this->claim($r, $campaign);
        $this->assertSame('3000.00', (string) $this->redeem($r, $second->code, ['amount' => '50000'], $cashier)->redemption->discount_amount);

        $log = ActivityLog::query()->where('action', 'coupon.redeemed')->where('tenant_id', $r->tenant->id)->firstOrFail();
        $this->assertSame($voucher->coupon->code_suffix, $log->metadata['suffix']);
        $this->assertStringNotContainsString($voucher->code, json_encode($log->metadata));
    }

    public function test_engagement_event_is_recorded_after_commit(): void
    {
        $live = $this->livePortal('redeem-engage');
        $r = $live['r'];
        $voucher = $this->claim($r, $this->published($r));
        $this->redeem($r, $voucher->code);

        $this->assertSame(1, EngagementEvent::acrossTenants()->where('tenant_id', $r->tenant->id)->where('event_type', 'coupon_claim')->count());
        $this->assertSame(1, EngagementEvent::acrossTenants()->where('tenant_id', $r->tenant->id)->where('event_type', 'coupon_redeem')->where('subject_id', $voucher->coupon->id)->count());
    }

    public function test_duplicate_and_replayed_redemptions_are_rejected(): void
    {
        $live = $this->livePortal('redeem-replay');
        $r = $live['r'];
        $campaign = $this->published($r);
        $voucher = $this->claim($r, $campaign);
        $key = (string) Str::uuid();

        $first = $this->redeem($r, $voucher->code, ['idempotency_key' => $key, 'receipt' => 'B-1']);
        $again = $this->redeem($r, $voucher->code, ['idempotency_key' => $key, 'receipt' => 'B-1']);
        $this->assertTrue($again->replayed);
        $this->assertSame($first->redemption->id, $again->redemption->id);

        // Same voucher, new request: already used.
        $this->rejected('redeemed', fn () => $this->redeem($r, $voucher->code));

        // The same key replayed with another voucher is refused.
        $other = $this->claim($r, $campaign);
        $this->rejected('idempotency', fn () => $this->redeem($r, $other->code, ['idempotency_key' => $key]));
        $this->rejected('idempotency', fn () => $this->redeem($r, $other->code, ['idempotency_key' => 'short']));

        $this->assertSame(1, CouponRedemption::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
        $this->assertSame(1, CampaignLimit::acrossTenants()->where('campaign_id', $campaign->id)->value('redeemed_count'));
    }

    public function test_expired_vouchers_are_refused_and_the_job_marks_them(): void
    {
        $live = $this->livePortal('redeem-expiry');
        $r = $live['r'];
        $voucher = $this->claim($r, $this->published($r, ['voucher_validity_minutes' => '60']));
        $this->assertTrue($this->coupon($voucher->coupon->id)->expires_at->between(now()->addMinutes(59), now()->addMinutes(61)));

        $this->travel(61)->minutes();
        // Synchronous check before the job runs.
        $this->rejected('expired', fn () => $this->redeem($r, $voucher->code));
        $check = $this->inTenant($r->tenant, fn () => app(CouponRedemptionService::class)->validate($voucher->code, $r->branch, $r->owner));
        $this->assertFalse($check->usable);
        $this->assertSame(CouponStatus::Expired, $check->status);

        $this->assertSame(1, (new ExpireCouponsJob)->handle());
        $this->assertSame(CouponStatus::Expired, $this->coupon($voucher->coupon->id)->status);
        $this->assertSame(0, (new ExpireCouponsJob)->handle());
    }

    public function test_voucher_expiry_never_passes_the_campaign_end(): void
    {
        $live = $this->livePortal('redeem-end');
        $r = $live['r'];
        $ends = now()->setTimezone($r->tenant->timezone)->addHours(2)->startOfMinute();
        $voucher = $this->claim($r, $this->published($r, ['ends_at' => $ends->format('Y-m-d\TH:i'), 'voucher_validity_minutes' => '10080']));
        $this->assertTrue($this->coupon($voucher->coupon->id)->expires_at->eq($ends));
    }

    public function test_branch_and_employee_restrictions(): void
    {
        $live = $this->livePortal('redeem-branch');
        $r = $live['r'];
        $second = $this->addBranch($r->tenant, 'Upanga');
        $campaign = $this->published($r);
        $voucher = $this->claim($r, $campaign);

        // The offer does not run at the second branch.
        $this->rejected('branch', fn () => $this->redeem($r, $voucher->code, [], null, $second));

        // Waiters check but never redeem.
        $waiter = $this->addMember($r->tenant, 'waiter')->user;
        $this->assertTrue($this->inTenant($r->tenant, fn () => app(CouponRedemptionService::class)->validate($voucher->code, $r->branch, $waiter))->usable);
        $this->rejected('forbidden', fn () => $this->redeem($r, $voucher->code, [], $waiter));

        // A cashier limited to the second branch cannot act at the primary one.
        $cashier = $this->addMember($r->tenant, 'cashier');
        $this->limitToBranches($cashier, [$second]);
        app()->forgetScopedInstances();
        $this->rejected('forbidden', fn () => $this->redeem($r, $voucher->code, [], $cashier->user));
        $this->rejected('forbidden', fn () => $this->inTenant($r->tenant, fn () => app(CouponRedemptionService::class)->validate($voucher->code, $r->branch, $cashier->user)));

        // A member of another restaurant gets nothing: the code is not found there.
        $other = $this->livePortal('redeem-branch-other');
        $this->rejected('not_found', fn () => $this->redeem($other['r'], $voucher->code));

        $this->assertSame(CouponStatus::Claimed, $this->coupon($voucher->coupon->id)->status);
    }

    public function test_waiter_cannot_redeem_over_http_and_json_endpoints_work_for_cashiers(): void
    {
        $live = $this->livePortal('redeem-http');
        $r = $live['r'];
        $voucher = $this->claim($r, $this->published($r));
        $waiter = $this->addMember($r->tenant, 'waiter')->user;
        $cashier = $this->addMember($r->tenant, 'cashier')->user;
        app()->forgetScopedInstances();

        $this->actingAs($waiter)->postJson($this->tenantUrl($r->tenant, '/coupons/validate'), ['code' => $voucher->code, 'branch' => $r->branch->public_id])
            ->assertOk()->assertJsonPath('usable', true)->assertJsonMissingPath('voucher.code');
        $this->actingAs($waiter)->postJson($this->tenantUrl($r->tenant, '/coupons/redeem'), ['code' => $voucher->code, 'branch' => $r->branch->public_id, 'receipt' => 'X', 'amount' => '1000'])
            ->assertForbidden();

        app()->forgetScopedInstances();
        $key = (string) Str::uuid();
        $payload = ['code' => $voucher->code, 'branch' => $r->branch->public_id, 'receipt' => 'C-7', 'amount' => '10000'];
        $this->actingAs($cashier)->withHeader('Idempotency-Key', $key)->postJson($this->tenantUrl($r->tenant, '/coupons/redeem'), $payload)
            ->assertCreated()->assertJsonPath('discount_amount', '2000.00')->assertJsonPath('amount_due', '8000.00');
        app()->forgetScopedInstances();
        $this->actingAs($cashier)->withHeader('Idempotency-Key', $key)->postJson($this->tenantUrl($r->tenant, '/coupons/redeem'), $payload)
            ->assertOk()->assertJsonPath('replayed', true);
        app()->forgetScopedInstances();
        $this->actingAs($cashier)->withHeader('Idempotency-Key', (string) Str::uuid())->postJson($this->tenantUrl($r->tenant, '/coupons/redeem'), $payload)
            ->assertStatus(409)->assertJsonPath('reason', 'redeemed');
        app()->forgetScopedInstances();
        $this->actingAs($cashier)->postJson($this->tenantUrl($r->tenant, '/coupons/validate'), ['code' => 'ZZZZZ-ZZZZZ', 'branch' => $r->branch->public_id])
            ->assertNotFound()->assertJsonPath('reason', 'not_found');
    }

    public function test_minimum_spend_and_eligible_items_are_verified(): void
    {
        $live = $this->livePortal('redeem-items');
        $r = $live['r'];
        $pilau = $this->itemId($r, 'Pilau');
        $chai = $this->itemId($r, 'Chai');
        $campaign = $this->published($r, ['items' => [$pilau], 'min_spend' => '10000', 'min_eligible_quantity' => '2', 'discount_value' => '10']);

        $v = $this->claim($r, $campaign);
        $this->rejected('min_spend', fn () => $this->redeem($r, $v->code, ['amount' => '9999.99', 'items' => [$pilau => 1]]));
        $this->rejected('items', fn () => $this->redeem($r, $v->code, ['amount' => '20000']));
        $this->rejected('items', fn () => $this->redeem($r, $v->code, ['amount' => '20000', 'items' => [$chai => 2]]));
        $this->rejected('min_quantity', fn () => $this->redeem($r, $v->code, ['amount' => '20000', 'items' => [$pilau => 1]]));
        $this->rejected('amount', fn () => $this->redeem($r, $v->code, ['amount' => '15000', 'items' => [$pilau => 2]]));

        // Eligible amount = the ticked items at the branch price, not the whole bill.
        $this->inTenant($r->tenant, fn () => app(MenuBranchOverrideService::class)->setItem(MenuItem::query()->where('public_id', $pilau)->firstOrFail(), $r->branch, '9000.00', true, $r->owner));
        app()->forgetScopedInstances();
        $result = $this->redeem($r, $v->code, ['amount' => '25000', 'items' => [$pilau => 2]]);
        $this->assertSame(['18000.00', '1800.00'], [(string) $result->redemption->eligible_amount, (string) $result->redemption->discount_amount]);
        $this->assertSame([['item' => $pilau, 'name' => 'Pilau', 'unit_price' => '9000.00', 'quantity' => 2]], $result->redemption->qualifying_items);
    }

    public function test_fixed_free_item_and_bogo_discounts(): void
    {
        $live = $this->livePortal('redeem-types');
        $r = $live['r'];
        $pilau = $this->itemId($r, 'Pilau');
        $chai = $this->itemId($r, 'Chai');

        $fixed = $this->published($r, ['name' => 'Fixed', 'reward_type' => 'fixed', 'discount_value' => '5000', 'is_stackable' => true]);
        $this->assertSame('3000.00', (string) $this->redeem($r, $this->claim($r, $fixed)->code, ['amount' => '3000'])->redemption->discount_amount, 'never more than the purchase');

        $free = $this->published($r, ['name' => 'Free chai', 'reward_type' => 'free_item', 'reward_item' => $chai, 'discount_value' => '']);
        $freeVoucher = $this->claim($r, $free);
        $this->rejected('items', fn () => $this->redeem($r, $freeVoucher->code, ['amount' => '9500', 'items' => [$pilau => 1]]));
        $this->rejected('items', fn () => $this->redeem($r, $freeVoucher->code, ['amount' => '9500']));
        $this->assertSame('1500.00', (string) $this->redeem($r, $freeVoucher->code, ['amount' => '9500', 'items' => [$chai => 1]])->redemption->discount_amount);

        $bogo = $this->published($r, ['name' => 'BOGO', 'reward_type' => 'bogo', 'discount_value' => '', 'items' => [$pilau, $chai]]);
        $bogoVoucher = $this->claim($r, $bogo);
        $this->rejected('items', fn () => $this->redeem($r, $bogoVoucher->code, ['amount' => '9500', 'items' => [$pilau => 1]]));
        $this->assertSame('1500.00', (string) $this->redeem($r, $bogoVoucher->code, ['amount' => '9500', 'items' => [$pilau => 1, $chai => 1]])->redemption->discount_amount, 'the cheapest eligible item');
    }

    public function test_stacking_one_exclusive_voucher_per_receipt(): void
    {
        $live = $this->livePortal('redeem-stack');
        $r = $live['r'];
        $exclusive = $this->published($r, ['name' => 'Exclusive']);
        $stackable = $this->published($r, ['name' => 'Stackable', 'is_stackable' => true, 'reward_type' => 'fixed', 'discount_value' => '500']);

        $this->redeem($r, $this->claim($r, $stackable)->code, ['receipt' => 'S-1']);
        $this->redeem($r, $this->claim($r, $stackable)->code, ['receipt' => 's 1'], null);
        $this->rejected('stacking', fn () => $this->redeem($r, $this->claim($r, $exclusive)->code, ['receipt' => 'S-1']));

        $this->redeem($r, $this->claim($r, $exclusive)->code, ['receipt' => 'S-2']);
        $this->rejected('stacking', fn () => $this->redeem($r, $this->claim($r, $stackable)->code, ['receipt' => 'S-2']));
        $this->rejected('stacking', fn () => $this->redeem($r, $this->claim($r, $exclusive)->code, ['receipt' => 's2']));
    }

    public function test_paused_and_ended_campaigns_still_honour_claimed_vouchers(): void
    {
        $live = $this->livePortal('redeem-paused');
        $r = $live['r'];
        $campaign = $this->published($r);
        $a = $this->claim($r, $campaign);
        $b = $this->claim($r, $campaign);

        $this->inTenant($r->tenant, fn () => app(CampaignService::class)->pause($campaign, $r->owner));
        app()->forgetScopedInstances();
        $this->rejected('not_running', fn () => $this->claim($r, $campaign));
        $this->redeem($r, $a->code);

        $this->inTenant($r->tenant, fn () => app(CampaignService::class)->end($campaign->fresh(), $r->owner));
        app()->forgetScopedInstances();
        $this->rejected('not_running', fn () => $this->claim($r, $campaign));
        $this->redeem($r, $b->code);
    }

    public function test_redemption_limit_is_enforced(): void
    {
        $live = $this->livePortal('redeem-limit');
        $r = $live['r'];
        $campaign = $this->published($r, ['max_redemptions' => '1']);
        $a = $this->claim($r, $campaign);
        $b = $this->claim($r, $campaign);
        $this->redeem($r, $a->code);
        $this->rejected('quota', fn () => $this->redeem($r, $b->code));
    }

    public function test_reversal_is_audited_voids_the_voucher_and_is_time_limited(): void
    {
        $live = $this->livePortal('redeem-reverse');
        $r = $live['r'];
        $campaign = $this->published($r);
        $cashier = $this->addMember($r->tenant, 'cashier')->user;
        $manager = $this->addMember($r->tenant, 'manager')->user;
        $voucher = $this->claim($r, $campaign);
        $redemption = $this->redeem($r, $voucher->code, [], $cashier)->redemption;

        $reverse = fn ($user, string $reason = 'Wrong bill entered') => $this->inTenant($r->tenant, fn () => app(CouponRedemptionService::class)->reverse($redemption, $reason, $user));
        $this->rejected('forbidden', fn () => $reverse($cashier));
        $this->rejected('reason', fn () => $reverse($manager, 'no'));

        $reverse($manager);
        app()->forgetScopedInstances();
        $this->assertSame(CouponStatus::Void, $this->coupon($voucher->coupon->id)->status);
        $this->assertSame(0, CampaignLimit::acrossTenants()->where('campaign_id', $campaign->id)->value('redeemed_count'));
        $this->assertSame('Wrong bill entered', $this->inTenant($r->tenant, fn () => CouponRedemption::query()->findOrFail($redemption->id)->reversal->reason));
        $this->assertTrue(ActivityLog::query()->where('action', 'coupon.redemption_reversed')->where('actor_id', $manager->id)->exists());
        $this->rejected('reversed', fn () => $reverse($manager));
        $this->rejected('void', fn () => $this->redeem($r, $voucher->code)); // a reversed voucher cannot be reused

        $late = $this->redeem($r, $this->claim($r, $campaign)->code)->redemption;
        $this->travel(8)->days();
        $this->rejected('too_late', fn () => $this->inTenant($r->tenant, fn () => app(CouponRedemptionService::class)->reverse($late, 'Too late now', $manager)));

        // Over HTTP the reversal needs coupons.reverse.
        $this->travelBack();
        $third = $this->redeem($r, $this->claim($r, $campaign)->code)->redemption;
        app()->forgetScopedInstances();
        $this->actingAs($cashier)->post($this->tenantUrl($r->tenant, '/coupons/redemptions/'.$third->public_id.'/reverse'), ['reason' => 'Customer changed mind'])->assertForbidden();
        app()->forgetScopedInstances();
        $this->actingAs($manager)->post($this->tenantUrl($r->tenant, '/coupons/redemptions/'.$third->public_id.'/reverse'), ['reason' => 'Customer changed mind'])->assertRedirect()->assertSessionHas('status');
    }

    public function test_restricted_subscription_still_redeems_issued_vouchers(): void
    {
        $live = $this->livePortal('redeem-restricted');
        $r = $live['r'];
        $campaign = $this->published($r);
        $voucher = $this->claim($r, $campaign);
        $this->restrict($r);

        $this->rejected('feature', fn () => $this->claim($r, $campaign));
        $this->redeem($r, $voucher->code);

        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, '/coupons'))->assertOk()->assertSee($voucher->coupon->code_suffix);
        app()->forgetScopedInstances();
        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, '/campaigns'))->assertRedirect();

        config(['billing.restricted.redeem_issued_vouchers' => false]);
        $other = Coupon::acrossTenants()->where('tenant_id', $r->tenant->id)->count();
        $this->assertSame(1, $other);
        $this->rejected('feature', fn () => $this->inTenant($r->tenant, fn () => app(CouponRedemptionService::class)->validate($voucher->code, $r->branch, $r->owner)));
    }

    public function test_happy_hour_vouchers_only_work_inside_their_window(): void
    {
        $live = $this->livePortal('redeem-hours');
        $r = $live['r'];
        $local = now()->setTimezone($r->tenant->timezone);
        $start = $local->copy()->subHour()->format('H:i');
        $end = $local->copy()->addHour()->format('H:i');
        if ($end <= $start) {
            $this->markTestSkipped('The window would cross midnight at this time of day.');
        }
        $campaign = $this->published($r, ['offer_type' => 'happy_hour', 'schedules' => [['day' => $local->dayOfWeekIso, 'starts_at' => $start, 'ends_at' => $end]]]);
        $voucher = $this->claim($r, $campaign);

        $this->travel(2)->hours();
        $this->rejected('schedule', fn () => $this->redeem($r, $voucher->code));
        $this->rejected('schedule', fn () => $this->claim($r, $campaign));
    }
}
