<?php

namespace App\Services\Billing;

use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Campaign\CampaignStatus;
use App\Enums\Menu\MenuItemStatus;
use App\Enums\Qr\QrCodeStatus;
use App\Enums\Tenancy\BranchStatus;
use App\Enums\Tenancy\MembershipStatus;
use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Billing\SubscriptionRestricted;
use App\Models\Billing\PlanFeature;
use App\Models\Campaign\Campaign;
use App\Models\Menu\MenuItem;
use App\Models\Qr\QrCode;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\EmployeeInvitation;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * SRS §10 FeatureAccessService: plan features and limits (SRS §11.3, ADR-0014).
 *
 * enabled()/limit() read the effective plan of the restaurant's subscription; a restricted
 * (or missing) subscription enables nothing. reserve() is the single quota gate for every
 * module: called inside the caller's transaction, it locks the restaurant row (tenants FOR
 * UPDATE) so concurrent additions serialise, counts current usage and refuses when the plan
 * limit would be exceeded. Modules register their usage counter once (Phase 06 menu items,
 * Phase 07 QR codes, Phase 08 campaigns); branches and employees are built in.
 *
 * Usage over a lowered limit is never deleted: only new additions are refused.
 */
class FeatureAccessService
{
    /** @var array<string, Closure(Tenant): int> */
    private array $counters = [];

    /** @var array<int, array<string, array{enabled: bool, limit: ?int}>> */
    private array $cache = [];

    public function __construct(private readonly SubscriptionService $subscriptions)
    {
        $this->registerCounter('branches.limit', fn (Tenant $t): int => Branch::acrossTenants()
            ->where('tenant_id', $t->id)->where('status', BranchStatus::Active->value)->count());

        $this->registerCounter('employees.limit', fn (Tenant $t): int => TenantMembership::acrossTenants()
            ->where('tenant_id', $t->id)->where('is_owner', false)->where('status', MembershipStatus::Active->value)->count()
            + EmployeeInvitation::acrossTenants()->where('tenant_id', $t->id)->whereNotNull('pending_email')->count());

        // Menu items that are not archived (Phase 06, ADR-0016); variants and options are free.
        $this->registerCounter('menu_items.limit', fn (Tenant $t): int => MenuItem::acrossTenants()
            ->where('tenant_id', $t->id)->where('status', '!=', MenuItemStatus::Archived->value)->count());

        // Active QR codes (Phase 07, ADR-0017); deactivated codes free a place.
        $this->registerCounter('qr_codes.limit', fn (Tenant $t): int => QrCode::acrossTenants()
            ->where('tenant_id', $t->id)->where('status', QrCodeStatus::Active->value)->count());

        // Scheduled, active and paused campaigns (Phase 08, ADR-0018 §4); ended ones free a place.
        $this->registerCounter('campaigns.limit', fn (Tenant $t): int => Campaign::acrossTenants()
            ->where('tenant_id', $t->id)->whereIn('status', CampaignStatus::countedValues())->count());
    }

    /** @param  Closure(Tenant): int  $counter  current usage of a *.limit feature */
    public function registerCounter(string $code, Closure $counter): void
    {
        $this->counters[$code] = $counter;
    }

    public function hasCounter(string $code): bool
    {
        return isset($this->counters[$code]);
    }

    public function enabled(Tenant $tenant, string $code): bool
    {
        return $this->features($tenant)[$code]['enabled'] ?? false;
    }

    /** Null means unlimited; 0 means the feature is not available. */
    public function limit(Tenant $tenant, string $code): ?int
    {
        $feature = $this->features($tenant)[$code] ?? null;

        if ($feature === null || ! $feature['enabled']) {
            return 0;
        }

        return $feature['limit'];
    }

    public function usage(Tenant $tenant, string $code): int
    {
        $counter = $this->counters[$code] ?? throw new LogicException("No usage counter registered for [{$code}].");

        return $counter($tenant);
    }

    /** Null means unlimited. */
    public function remaining(Tenant $tenant, string $code): ?int
    {
        $limit = $this->limit($tenant, $code);

        return $limit === null ? null : max(0, $limit - $this->usage($tenant, $code));
    }

    /**
     * Every registered limit with usage, for the subscription page and downgrade warnings.
     *
     * @return array<string, array{limit: ?int, usage: int, over: bool}>
     */
    public function summary(Tenant $tenant, ?array $limits = null): array
    {
        $limits ??= array_map(fn (array $f): ?int => $f['enabled'] ? $f['limit'] : 0, $this->features($tenant));
        $rows = [];

        foreach ($this->counters as $code => $counter) {
            if (! array_key_exists($code, $limits)) {
                continue;
            }
            $usage = $counter($tenant);
            $limit = $limits[$code];
            $rows[$code] = ['limit' => $limit, 'usage' => $usage, 'over' => $limit !== null && $usage > $limit];
        }

        return $rows;
    }

    /**
     * Quota gate. Must run inside the caller's transaction (the lock lasts until commit).
     *
     * @throws SubscriptionRestricted when the subscription no longer allows changes
     * @throws QuotaExceeded when usage + $amount would pass the plan limit
     */
    public function reserve(Tenant $tenant, string $code, int $amount = 1): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('FeatureAccessService::reserve() must run inside a transaction.');
        }

        Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
        $this->forget($tenant);

        if ($this->subscriptions->statusOf($tenant) === SubscriptionStatus::Restricted) {
            throw new SubscriptionRestricted;
        }

        $limit = $this->limit($tenant, $code);
        if ($limit === null) {
            return;
        }

        if ($this->usage($tenant, $code) + $amount > $limit) {
            throw new QuotaExceeded($code, $limit);
        }
    }

    public function forget(Tenant|int|null $tenant = null): void
    {
        if ($tenant === null) {
            $this->cache = [];

            return;
        }

        unset($this->cache[$tenant instanceof Tenant ? $tenant->id : $tenant]);
    }

    /** @return array<string, array{enabled: bool, limit: ?int}> */
    private function features(Tenant $tenant): array
    {
        if (isset($this->cache[$tenant->id])) {
            return $this->cache[$tenant->id];
        }

        $subscription = $this->subscriptions->current($tenant);
        if ($subscription === null || $this->subscriptions->effectiveStatus($subscription) === SubscriptionStatus::Restricted) {
            return $this->cache[$tenant->id] = [];
        }

        return $this->cache[$tenant->id] = $this->planFeatures($this->subscriptions->effectivePlan($subscription)->id);
    }

    /**
     * The *.limit values of a plan (disabled = 0, null = unlimited).
     *
     * @return array<string, ?int>
     */
    public function limitsOf(int $planId): array
    {
        return array_map(fn (array $f): ?int => $f['enabled'] ? $f['limit'] : 0, $this->planFeatures($planId));
    }

    /** @return array<string, array{enabled: bool, limit: ?int}> */
    public function planFeatures(int $planId): array
    {
        return PlanFeature::query()->with('feature')->where('plan_id', $planId)->get()
            ->mapWithKeys(fn (PlanFeature $pf): array => [$pf->feature->code => [
                'enabled' => (bool) $pf->is_enabled,
                'limit' => $pf->usage_limit === null ? null : (int) $pf->usage_limit,
            ]])->all();
    }
}
