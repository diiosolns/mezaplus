<?php

namespace App\Services\Campaign;

use App\DTOs\Campaign\Eligibility;
use App\Enums\Campaign\CampaignAudience;
use App\Enums\Campaign\CouponStatus;
use App\Enums\Campaign\OfferType;
use App\Enums\Customer\ConsentType;
use App\Enums\Customer\CustomerVisitStatus;
use App\Enums\Loyalty\AccountStatus;
use App\Enums\Loyalty\ProgramStatus;
use App\Enums\Tenancy\BranchStatus;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignLimit;
use App\Models\Campaign\CampaignSchedule;
use App\Models\Campaign\Coupon;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerConsent;
use App\Models\Customer\CustomerVisit;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Loyalty\LoyaltyProgram;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Billing\FeatureAccessService;
use Carbon\CarbonImmutable;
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
 *
 * Identity (ADR-0019 §13–14), from the signed-in customer only, never from anything the browser
 * claims: verified-audience offers need an active verified customer; personal offers also need
 * marketing consent and their condition (welcome: registered in the last `welcome_days`;
 * returning: at least one recorded visit; birthday: within `birthday_window_days` of the saved
 * birthday in the restaurant's timezone, saved at least `birthday_min_age_days` before;
 * loyalty: an active member of the live loyalty programme, ADR-0020 §17); the
 * per-customer limit counts the customer's vouchers that were not cancelled (birthday: those of
 * the current birthday window). CouponIssuanceService evaluates this under the campaign, limits
 * and customer row locks, so concurrent claims cannot pass the limit.
 */
class CampaignEligibilityService
{
    public const CLAIM = 'claim';

    public const REDEEM = 'redeem';

    public function __construct(private readonly FeatureAccessService $features) {}

    public function evaluate(Campaign $campaign, Tenant $tenant, ?Branch $branch, CarbonInterface $at, string $purpose = self::CLAIM, ?CampaignLimit $limits = null, ?Customer $customer = null): Eligibility
    {
        if ($purpose === self::CLAIM) {
            if (! $this->features->enabled($tenant, 'campaigns.enabled') || ! $this->features->enabled($tenant, 'coupons.enabled')) {
                return Eligibility::no('feature', __('Offers are not available at the moment.'));
            }
            if (! $campaign->offer_type->isEnabled() || ! $campaign->audience->isEnabled()) {
                return Eligibility::no('not_available', __('This offer is not available now.'));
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

            if (($identity = $this->identity($campaign, $tenant, $customer, $at)) !== null) {
                return $identity;
            }
            if ($customer !== null && $limits->per_customer_limit !== null
                && $this->claimsBy($campaign, $tenant, $customer, $at) >= $limits->per_customer_limit) {
                return Eligibility::no('customer_limit', __('You have already claimed this offer.'));
            }
        }

        return Eligibility::yes();
    }

    /**
     * The identity part of a claim: null when the customer may have the offer, otherwise why not.
     * Also used to decide whether a personal offer is shown at all.
     */
    public function identity(Campaign $campaign, Tenant $tenant, ?Customer $customer, CarbonInterface $at): ?Eligibility
    {
        $verifiedOnly = $campaign->audience === CampaignAudience::Verified || $campaign->offer_type->isPersonal();
        if (! $verifiedOnly) {
            return null;
        }
        if ($customer === null || ! $customer->isActive() || $customer->tenant_id !== $tenant->id) {
            return Eligibility::no('identity_required', __('Sign in with your phone or email to claim this offer.'));
        }
        if (! $campaign->offer_type->isPersonal()) {
            return null;
        }

        $consent = CustomerConsent::query()->where('customer_id', $customer->id)
            ->where('consent_type', ConsentType::Marketing->value)->whereNull('revoked_at')->exists();
        if (! $consent) {
            return Eligibility::no('consent', __('This is a personal offer. Allow personal offers in your account to get it.'));
        }

        return match ($campaign->offer_type) {
            OfferType::Welcome => $customer->registered_at->gte($at->copy()->subDays((int) config('customers.offers.welcome_days', 30)))
                ? null : Eligibility::no('not_new', __('This welcome offer is for new customers.')),
            OfferType::Returning => CustomerVisit::query()->where('customer_id', $customer->id)->where('status', CustomerVisitStatus::Recorded->value)->exists()
                ? null : Eligibility::no('not_returning', __('This offer is for returning customers, after a visit recorded by the restaurant.')),
            OfferType::Birthday => $this->birthdayWindowStart($customer, $tenant, $at) !== null
                ? null : Eligibility::no('not_birthday', __('This offer is for customers around their birthday.')),
            // Members of the live loyalty programme (ADR-0020 §17).
            OfferType::Loyalty => LoyaltyAccount::query()->where('customer_id', $customer->id)->where('status', AccountStatus::Active->value)
                ->whereIn('program_id', LoyaltyProgram::query()->select('id')->whereIn('status', [ProgramStatus::Active->value, ProgramStatus::Paused->value]))->exists()
                ? null : Eligibility::no('not_member', __('This offer is for members of the loyalty programme.')),
            default => null,
        };
    }

    /** Vouchers of this offer the customer holds that count against the per-customer limit. */
    public function claimsBy(Campaign $campaign, Tenant $tenant, Customer $customer, CarbonInterface $at): int
    {
        $query = Coupon::query()->where('campaign_id', $campaign->id)->where('customer_id', $customer->id)
            ->where('status', '!=', CouponStatus::Void->value);
        if ($campaign->offer_type === OfferType::Birthday) {
            $start = $this->birthdayWindowStart($customer, $tenant, $at);
            $query->where('claimed_at', '>=', $start ?? $at);
        }

        return $query->count();
    }

    /**
     * The start (UTC) of the birthday window the moment falls in, or null when it falls in none
     * or the birthday was saved too recently. A 29 February birthday is the 28th in other years.
     */
    public function birthdayWindowStart(Customer $customer, Tenant $tenant, CarbonInterface $at): ?CarbonInterface
    {
        if (! $customer->hasBirthday() || $customer->birthday_set_at === null
            || $customer->birthday_set_at->gt($at->copy()->subDays((int) config('customers.offers.birthday_min_age_days', 30)))) {
            return null;
        }

        $window = (int) config('customers.offers.birthday_window_days', 7);
        $today = CarbonImmutable::instance($at)->setTimezone($tenant->timezone)->startOfDay();
        foreach ([$today->year - 1, $today->year, $today->year + 1] as $year) {
            $day = $customer->birth_month === 2 && $customer->birth_day === 29 && ! checkdate(2, 29, $year) ? 28 : $customer->birth_day;
            $birthday = CarbonImmutable::create($year, $customer->birth_month, $day, 0, 0, 0, $tenant->timezone);
            if (abs($today->diffInDays($birthday, false)) <= $window) {
                return $birthday->subDays($window)->utc();
            }
        }

        return null;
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
