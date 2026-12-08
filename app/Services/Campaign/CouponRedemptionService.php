<?php

namespace App\Services\Campaign;

use App\DTOs\Campaign\CouponCheck;
use App\DTOs\Campaign\RedemptionResult;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Campaign\CouponStatus;
use App\Enums\Campaign\RewardType;
use App\Enums\Campaign\RuleType;
use App\Enums\Menu\MenuItemStatus;
use App\Events\Campaign\CouponRedeemed;
use App\Exceptions\Campaign\CouponRejected;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignLimit;
use App\Models\Campaign\Coupon;
use App\Models\Campaign\CouponRedemption;
use App\Models\Campaign\CouponRedemptionReversal;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Services\Audit\AuditService;
use App\Services\Billing\FeatureAccessService;
use App\Services\Billing\SubscriptionService;
use App\Services\Customer\CustomerVisitService;
use App\Services\Menu\MenuPricingService;
use App\Support\Money;
use App\Support\Receipt;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * SRS §10 CouponRedemptionService::validate(code, context) and redeem(code, context)
 * (ADR-0018 §9–11, §13–14).
 *
 * - validate() is read-only (waiters may do it): it says whether the voucher can be used at
 *   this branch now and what the cashier must check.
 * - redeem() is the verified use, by a cashier, manager or owner, with the receipt reference,
 *   the purchase amount and the qualifying items ticked. The discount is computed here.
 *   Locks: campaign → campaign_limits → coupon → the receipt's redemptions (→ customer → the
 *   receipt's visits). One redemption per coupon (unique coupon_id) and per idempotency key: a
 *   repeated request returns the first result, a replayed key with another voucher is refused.
 *   A verified customer's voucher records a verified visit once per receipt (ADR-0019 §11).
 * - reverse() (managers and owners, within 7 days, with a reason) voids the voucher for good.
 * - Branch scope: the member must hold the permission at the branch, and the campaign must be
 *   offered there. Vouchers already issued stay usable while the subscription is restricted
 *   (ADR-0014, billing.restricted.redeem_issued_vouchers).
 */
class CouponRedemptionService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
        private readonly AuditService $audit,
        private readonly FeatureAccessService $features,
        private readonly SubscriptionService $subscriptions,
        private readonly CampaignEligibilityService $eligibility,
        private readonly MenuPricingService $pricing,
        private readonly CustomerVisitService $visits,
    ) {}

    /** Whether vouchers can be checked and redeemed at all for this restaurant now. */
    public function available(Tenant $tenant): bool
    {
        if ($this->features->enabled($tenant, 'coupons.enabled')) {
            return true;
        }

        return $this->subscriptions->statusOf($tenant) === SubscriptionStatus::Restricted
            && (bool) config('billing.restricted.redeem_issued_vouchers', true);
    }

    /** @throws CouponRejected */
    public function validate(string $code, Branch $branch, User $actor): CouponCheck
    {
        $tenant = $this->context->tenantOrFail('validate voucher');
        $this->authorize($actor, 'coupons.validate', $branch, $tenant);

        $coupon = $this->find($tenant, $code);
        $campaign = Campaign::query()->with(['reward.rewardItem', 'rules', 'schedules'])->findOrFail($coupon->campaign_id);

        return $this->check($tenant, $coupon, $campaign, $branch);
    }

    /**
     * @param  array<string, mixed>  $purchase  {receipt, amount, items: array<public_id, quantity>, idempotency_key}
     *
     * @throws CouponRejected
     */
    public function redeem(string $code, Branch $branch, array $purchase, User $actor): RedemptionResult
    {
        $tenant = $this->context->tenantOrFail('redeem voucher');
        $this->authorize($actor, 'coupons.redeem', $branch, $tenant);

        $key = (string) ($purchase['idempotency_key'] ?? '');
        if (preg_match('/^[A-Za-z0-9\-]{16,64}$/', $key) !== 1) {
            throw new CouponRejected('idempotency', __('The request is missing its identifier. Reload the page and try again.'));
        }
        [$receipt, $receiptKey] = self::receipt($purchase['receipt'] ?? null);
        $amount = CampaignInput::amount($purchase['amount'] ?? null, 'amount', true);
        if (Money::compare((string) $amount, '0.00') <= 0) {
            throw new CouponRejected('amount', __('Enter the purchase amount.'), 'amount');
        }
        $ticked = self::ticked($purchase['items'] ?? []);

        $coupon = $this->find($tenant, $code);
        if (($replay = $this->replay($key, $coupon)) !== null) {
            return $replay;
        }

        try {
            return DB::transaction(function () use ($tenant, $branch, $actor, $key, $receipt, $receiptKey, $amount, $ticked, $coupon): RedemptionResult {
                $campaign = Campaign::query()->whereKey($coupon->campaign_id)->lockForUpdate()->firstOrFail();
                $limits = CampaignLimit::query()->where('campaign_id', $campaign->id)->lockForUpdate()->firstOrFail();
                $locked = Coupon::query()->whereKey($coupon->id)->lockForUpdate()->firstOrFail();

                if (($replay = $this->replay($key, $locked)) !== null) {
                    return $replay;
                }

                $campaign->load(['reward.rewardItem', 'rules', 'schedules']);
                $check = $this->check($tenant, $locked, $campaign, $branch);
                if (! $check->usable) {
                    throw new CouponRejected((string) $check->reason, (string) $check->message);
                }
                if ($limits->max_redemptions !== null && $limits->redeemed_count >= $limits->max_redemptions) {
                    throw new CouponRejected('quota', __('This offer has reached its redemption limit.'));
                }

                [$lines, $eligible] = $this->lines($check, $campaign, $ticked, (string) $amount);
                $this->assertRules($check, (string) $amount, $lines);
                $discount = DiscountCalculator::discount($campaign->reward, (string) $amount, $eligible, $lines);
                $this->assertStacking($branch, $receiptKey, $campaign);

                $now = now();
                $redemption = new CouponRedemption;
                $redemption->forceFill([
                    'coupon_id' => $locked->id,
                    'campaign_id' => $campaign->id,
                    'branch_id' => $branch->id,
                    'customer_id' => $locked->customer_id,
                    'redeemed_by' => $actor->id,
                    'purchase_amount' => $amount,
                    'eligible_amount' => $eligible,
                    'discount_amount' => $discount,
                    'receipt_reference' => $receipt,
                    'receipt_key' => $receiptKey,
                    'qualifying_items' => array_map(fn (array $l): array => ['item' => $l['public_id'], 'name' => $l['name'], 'unit_price' => $l['unit_price'], 'quantity' => $l['quantity']], $lines) ?: null,
                    'idempotency_key' => $key,
                    'redeemed_at' => $now,
                ])->save();

                $locked->forceFill(['status' => CouponStatus::Redeemed, 'redeemed_at' => $now])->save();
                $limits->forceFill(['redeemed_count' => $limits->redeemed_count + 1])->save();

                // A verified customer's redemption is a verified visit (ADR-0019 §11), once per receipt.
                $this->visits->recordForRedemption($redemption, $actor);

                $this->audit->record('coupon.redeemed', $redemption, [
                    'voucher' => $locked->public_id, 'suffix' => $locked->code_suffix, 'campaign' => $campaign->public_id,
                    'branch' => $branch->public_id, 'receipt' => $receipt, 'purchase' => $amount, 'discount' => $discount,
                ], actor: $actor);
                CouponRedeemed::dispatch($tenant->id, $locked->id, $redemption->id, $campaign->id, $branch->id, $locked->visitor_id, $locked->customer_id);

                return new RedemptionResult($redemption, false);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            // Another request used this key or this voucher at the same moment.
            if (($replay = $this->replay($key, $coupon)) !== null) {
                return $replay;
            }

            throw new CouponRejected('redeemed', __('This voucher has already been used.'));
        }
    }

    /** @throws CouponRejected */
    public function reverse(CouponRedemption $redemption, string $reason, User $actor): CouponRedemption
    {
        $tenant = $this->context->tenantOrFail('reverse redemption');
        $branch = Branch::query()->findOrFail($redemption->branch_id);
        $this->authorize($actor, 'coupons.reverse', $branch, $tenant);

        $reason = trim(preg_replace('/\s+/u', ' ', $reason) ?? '');
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new CouponRejected('reason', __('Give a reason of 5 to 255 characters.'), 'reason');
        }

        return DB::transaction(function () use ($redemption, $reason, $actor): CouponRedemption {
            Campaign::query()->whereKey($redemption->campaign_id)->lockForUpdate()->firstOrFail();
            $limits = CampaignLimit::query()->where('campaign_id', $redemption->campaign_id)->lockForUpdate()->firstOrFail();
            $coupon = Coupon::query()->whereKey($redemption->coupon_id)->lockForUpdate()->firstOrFail();
            $locked = CouponRedemption::query()->whereKey($redemption->id)->lockForUpdate()->firstOrFail();

            if ($locked->reversed_at !== null) {
                throw new CouponRejected('reversed', __('This redemption has already been reversed.'));
            }
            if ($locked->redeemed_at->lt(now()->subDays((int) config('campaigns.reversal_days', 7)))) {
                throw new CouponRejected('too_late', __('Redemptions can only be reversed within :days days.', ['days' => (int) config('campaigns.reversal_days', 7)]));
            }

            $now = now();
            $locked->forceFill(['reversed_at' => $now])->save();
            $coupon->forceFill(['status' => CouponStatus::Void, 'voided_at' => $now])->save();
            $limits->forceFill(['redeemed_count' => max(0, $limits->redeemed_count - 1)])->save();

            $reversal = new CouponRedemptionReversal;
            $reversal->forceFill(['redemption_id' => $locked->id, 'reason' => $reason, 'reversed_by' => $actor->id, 'reversed_at' => $now])->save();

            $this->audit->record('coupon.redemption_reversed', $locked, [
                'voucher' => $coupon->public_id, 'suffix' => $coupon->code_suffix, 'receipt' => $locked->receipt_reference,
                'discount' => (string) $locked->discount_amount, 'reason' => $reason,
            ], actor: $actor);

            return $locked;
        });
    }

    /**
     * Items whose purchase qualifies (empty when the offer covers the whole purchase), with
     * their price at the branch. A free item offer lists its free item.
     *
     * @return list<array{public_id: string, name: string, unit_price: string}>
     */
    public function eligibleItems(Campaign $campaign, Branch $branch): array
    {
        $ids = DB::table('campaign_menu_items')->where('campaign_id', $campaign->id)->pluck('menu_item_id')->all();
        $categories = DB::table('campaign_categories')->where('campaign_id', $campaign->id)->pluck('category_id')->all();
        if ($categories !== []) {
            $children = MenuCategory::query()->whereIn('parent_id', $categories)->pluck('id')->all();
            $ids = array_merge($ids, DB::table('menu_item_categories')->whereIn('category_id', array_merge($categories, $children))->pluck('menu_item_id')->all());
        }
        $reward = $campaign->reward;
        if ($reward?->reward_type === RewardType::FreeItem) {
            $ids = [$reward->reward_item_id];
        }
        if ($ids === []) {
            return [];
        }

        $items = [];
        foreach (MenuItem::query()->with('branchOverrides')->whereIn('id', array_unique($ids))->where('status', MenuItemStatus::Active->value)->orderBy('name')->get() as $item) {
            $price = $this->pricing->resolve($item, $branch);
            $items[] = ['public_id' => $item->public_id, 'name' => $item->name, 'unit_price' => $price->amount];
        }

        return $items;
    }

    private function check(Tenant $tenant, Coupon $coupon, Campaign $campaign, Branch $branch): CouponCheck
    {
        $now = now();
        $status = $coupon->effectiveStatus($now);
        $reason = null;
        $message = null;

        if ($status === CouponStatus::Redeemed) {
            [$reason, $message] = ['redeemed', __('This voucher has already been used.')];
        } elseif ($status === CouponStatus::Expired) {
            [$reason, $message] = ['expired', __('This voucher has expired.')];
        } elseif ($status === CouponStatus::Void) {
            [$reason, $message] = ['void', __('This voucher has been cancelled.')];
        } else {
            $eligibility = $this->eligibility->evaluate($campaign, $tenant, $branch, $now, CampaignEligibilityService::REDEEM);
            if (! $eligibility->eligible) {
                [$reason, $message] = [$eligibility->reason, $eligibility->message];
            }
        }

        $items = $this->eligibleItems($campaign, $branch);
        $minQuantity = $campaign->rule(RuleType::MinEligibleQuantity->value);

        return new CouponCheck(
            coupon: $coupon,
            campaign: $campaign,
            status: $status,
            usable: $reason === null,
            reason: $reason,
            message: $message,
            eligibleItems: $items,
            itemsRequired: $items !== [],
            minSpend: $campaign->rule(RuleType::MinSpend->value),
            minQuantity: $minQuantity === null ? null : (int) $minQuantity,
        );
    }

    /**
     * The ticked items, priced at the branch, and the eligible amount.
     *
     * @param  array<string, int>  $ticked
     * @return array{0: list<array{public_id: string, name: string, unit_price: string, quantity: int, reward: bool}>, 1: string}
     */
    private function lines(CouponCheck $check, Campaign $campaign, array $ticked, string $amount): array
    {
        if (! $check->itemsRequired) {
            if ($ticked !== []) {
                throw new CouponRejected('items', __('This offer is not limited to items: leave the items empty.'), 'items');
            }

            return [[], $amount];
        }

        $eligible = collect($check->eligibleItems)->keyBy('public_id');
        $lines = [];
        foreach ($ticked as $publicId => $quantity) {
            $item = $eligible->get($publicId);
            if ($item === null) {
                throw new CouponRejected('items', __('One of the ticked items is not part of this offer.'), 'items');
            }
            $lines[] = $item + ['quantity' => $quantity, 'reward' => $campaign->reward?->reward_type === RewardType::FreeItem];
        }
        if ($lines === []) {
            throw new CouponRejected('items', __('Tick the qualifying items on the receipt.'), 'items');
        }

        $total = Money::fromCents(array_sum(array_map(fn (array $l): int => Money::toCents($l['unit_price']) * $l['quantity'], $lines)));
        if (Money::compare($total, $amount) > 0) {
            throw new CouponRejected('amount', __('The ticked items cost more than the purchase amount. Check the receipt.'), 'amount');
        }

        return [$lines, $total];
    }

    /** @param  list<array{quantity: int}>  $lines */
    private function assertRules(CouponCheck $check, string $amount, array $lines): void
    {
        if ($check->minSpend !== null && Money::compare($amount, $check->minSpend) < 0) {
            throw new CouponRejected('min_spend', __('The purchase must be at least :amount.', ['amount' => Money::format($check->minSpend)]), 'amount');
        }
        if ($check->minQuantity !== null && array_sum(array_column($lines, 'quantity')) < $check->minQuantity) {
            throw new CouponRejected('min_quantity', __('At least :count eligible items must be bought.', ['count' => $check->minQuantity]), 'items');
        }
    }

    /**
     * One non-stackable voucher per receipt, and nothing else with it (ADR-0018 §10). The
     * receipt's redemptions are read FOR UPDATE: InnoDB locks that index range, so two
     * cashiers adding vouchers to the same receipt are serialised (a deadlock is retried).
     */
    private function assertStacking(Branch $branch, string $receiptKey, Campaign $campaign): void
    {
        $existing = CouponRedemption::query()->where('branch_id', $branch->id)->where('receipt_key', $receiptKey)
            ->whereNull('reversed_at')->lockForUpdate()->pluck('campaign_id');
        if ($existing->isEmpty()) {
            return;
        }

        $exclusive = Campaign::query()->whereIn('id', $existing)->where('is_stackable', false)->exists();
        if (! $campaign->is_stackable || $exclusive) {
            throw new CouponRejected('stacking', __('This receipt already has a voucher that cannot be combined with another.'), 'receipt');
        }
    }

    private function replay(string $key, Coupon $coupon): ?RedemptionResult
    {
        $previous = CouponRedemption::query()->where('idempotency_key', $key)->first();
        if ($previous === null) {
            return null;
        }
        if ($previous->coupon_id !== $coupon->id) {
            throw new CouponRejected('idempotency', __('This request was already used for another voucher. Reload the page and try again.'));
        }

        return new RedemptionResult($previous, true);
    }

    private function find(Tenant $tenant, string $code): Coupon
    {
        $normalized = VoucherCode::normalize($code);
        $coupon = $normalized === null ? null
            : Coupon::query()->where('code_hash', VoucherCode::hash($tenant->id, $normalized))->first();

        return $coupon ?? throw new CouponRejected('not_found', __('No voucher with this code. Check the code and try again.'), 'code');
    }

    private function authorize(User $actor, string $permission, Branch $branch, Tenant $tenant): void
    {
        if (! $this->available($tenant)) {
            throw new CouponRejected('feature', __('Vouchers are not available on your plan.'));
        }
        if (! $this->access->can($actor, $permission, $tenant, $branch)) {
            throw new CouponRejected('forbidden', __('You are not allowed to do this at this branch.'), 'branch');
        }
    }

    /** @return array{0: string, 1: string} the receipt as typed and its comparison key */
    private static function receipt(mixed $value): array
    {
        return Receipt::normalise($value)
            ?? throw new CouponRejected('receipt', __('Enter the receipt number (letters, digits, spaces and - / # . only).'), 'receipt');
    }

    /**
     * @param  mixed  $items  public id => quantity
     * @return array<string, int>
     */
    private static function ticked(mixed $items): array
    {
        $clean = [];
        foreach ((array) $items as $publicId => $quantity) {
            $quantity = (int) $quantity;
            if ($quantity <= 0) {
                continue;
            }
            if (preg_match('/^[0-9A-Z]{26}$/', (string) $publicId) !== 1 || $quantity > 99) {
                throw new CouponRejected('items', __('The ticked items are not valid.'), 'items');
            }
            $clean[(string) $publicId] = $quantity;
        }

        return $clean;
    }
}
