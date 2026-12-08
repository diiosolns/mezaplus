<?php

namespace App\Services\Campaign;

use App\DTOs\Campaign\Eligibility;
use App\Enums\Tenancy\BranchStatus;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignLimit;
use App\Models\Campaign\CampaignSchedule;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Billing\FeatureAccessService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * SRS §10 CampaignEligibilityService::evaluate(campaign, context) (ADR-0018 §2, §5, §12, §14).
 *
 * Only fixed checks in PHP, never stored code: plan features, offer type and audience allowed
 * today, published and inside its dates (claims only: paused and ended campaigns keep honouring
 * vouchers already claimed), the branch, the weekday/hour windows in the restaurant's timezone,
 * and the claim quota. Purchase conditions (minimum spend, eligible items) are checked by
 * CouponRedemptionService with the receipt in hand.
 */
class CampaignEligibilityService
{
    public const CLAIM = 'claim';

    public const REDEEM = 'redeem';

    public function __construct(private readonly FeatureAccessService $features) {}

    public function evaluate(Campaign $campaign, Tenant $tenant, ?Branch $branch, CarbonInterface $at, string $purpose = self::CLAIM, ?CampaignLimit $limits = null): Eligibility
    {
        if ($purpose === self::CLAIM) {
            if (! $this->features->enabled($tenant, 'campaigns.enabled') || ! $this->features->enabled($tenant, 'coupons.enabled')) {
                return Eligibility::no('feature', __('Offers are not available at the moment.'));
            }
            if (! $campaign->offer_type->isEnabled() || ! $campaign->audience->isEnabled()) {
                return Eligibility::no('identity_required', __('This offer is only for verified customers.'));
            }
            if (! $campaign->isRunningAt($at)) {
                return Eligibility::no('not_running', __('This offer is not available now.'));
            }
        }

        if ($branch !== null) {
            if ($branch->status !== BranchStatus::Active) {
                return Eligibility::no('branch', __('This branch is not active.'));
            }
            if (! $this->offeredAt($campaign, $branch)) {
                return Eligibility::no('branch', __('This offer is not valid at this branch.'));
            }
        } elseif ($purpose === self::REDEEM) {
            return Eligibility::no('branch', __('Choose the branch.'));
        }

        if (! $this->withinSchedule($campaign, $tenant, $at)) {
            return Eligibility::no('schedule', __('This offer is only valid on its days and hours.'));
        }

        if ($purpose === self::CLAIM) {
            $limits ??= CampaignLimit::query()->where('campaign_id', $campaign->id)->first();
            if ($limits === null || ($limits->max_claims !== null && $limits->claimed_count >= $limits->max_claims)) {
                return Eligibility::no('quota', __('All vouchers for this offer have been claimed.'));
            }
        }

        return Eligibility::yes();
    }

    public function offeredAt(Campaign $campaign, Branch $branch): bool
    {
        return DB::table('campaign_branches')->where('campaign_id', $campaign->id)->where('branch_id', $branch->id)->exists();
    }

    /** Inside one of the campaign's day/time windows (local time); always true without windows. */
    public function withinSchedule(Campaign $campaign, Tenant $tenant, CarbonInterface $at): bool
    {
        $windows = $campaign->relationLoaded('schedules') ? $campaign->schedules : $campaign->schedules()->get();
        if ($windows->isEmpty()) {
            return true;
        }

        $local = $at->copy()->setTimezone($tenant->timezone);
        $day = $local->dayOfWeekIso;
        $time = $local->format('H:i:s');

        return $windows->contains(fn (CampaignSchedule $w): bool => $w->day_of_week === $day
            && $time >= self::seconds($w->starts_at) && $time < self::seconds($w->ends_at));
    }

    private static function seconds(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
