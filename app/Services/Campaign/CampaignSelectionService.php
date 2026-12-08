<?php

namespace App\Services\Campaign;

use App\Enums\Campaign\CampaignStatus;
use App\Models\Campaign\Campaign;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Billing\FeatureAccessService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * SRS §10 CampaignSelectionService::availableOffers(context) (ADR-0018 §1, §13).
 *
 * The offers a customer may see: published, inside their dates, of an enabled type and
 * audience, offered at the branch (or any branch when none is chosen), plan allowing
 * campaigns. Ordered by priority, then the soonest end. Offers outside their happy-hour
 * window are still listed (with their times) so customers can come back; whether one can be
 * claimed right now is decided by CampaignEligibilityService.
 *
 * The ids of running campaigns are cached per restaurant for a minute and the cache is cleared
 * by CampaignPublished (RefreshCampaignCache). Quotas are always read live.
 */
class CampaignSelectionService
{
    public function __construct(private readonly FeatureAccessService $features) {}

    /** @return Collection<int, Campaign> */
    public function availableOffers(Tenant $tenant, ?Branch $branch, CarbonInterface $at): Collection
    {
        if (! $this->features->enabled($tenant, 'campaigns.enabled') || ! $this->features->enabled($tenant, 'coupons.enabled')) {
            return collect();
        }

        $ids = Cache::remember(self::cacheKey($tenant->id), 60, fn (): array => Campaign::query()
            ->whereIn('status', [CampaignStatus::Scheduled->value, CampaignStatus::Active->value])
            ->pluck('id')->map(fn ($id): int => (int) $id)->all());
        if ($ids === []) {
            return collect();
        }

        $query = Campaign::query()->whereIn('id', $ids)->with(['reward.rewardItem', 'rules', 'schedules', 'limits', 'banner']);
        if ($branch !== null) {
            $query->whereIn('id', DB::table('campaign_branches')->where('branch_id', $branch->id)->select('campaign_id'));
        }

        return $query->get()
            ->filter(fn (Campaign $c): bool => $c->isRunningAt($at) && $c->offer_type->isEnabled() && $c->audience->isEnabled())
            ->sortBy([['priority', 'desc'], fn (Campaign $a, Campaign $b): int => ($a->ends_at?->timestamp ?? PHP_INT_MAX) <=> ($b->ends_at?->timestamp ?? PHP_INT_MAX)])
            ->values();
    }

    /** A running, visible campaign by public id (detail page), or null. */
    public function find(Tenant $tenant, string $publicId, CarbonInterface $at): ?Campaign
    {
        if (preg_match('/^[0-9A-Z]{26}$/', $publicId) !== 1) {
            return null;
        }

        return $this->availableOffers($tenant, null, $at)->first(fn (Campaign $c): bool => $c->public_id === $publicId);
    }

    public static function forget(int $tenantId): void
    {
        Cache::forget(self::cacheKey($tenantId));
    }

    private static function cacheKey(int $tenantId): string
    {
        return 'campaigns:running:'.$tenantId;
    }
}
