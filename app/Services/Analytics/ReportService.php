<?php

namespace App\Services\Analytics;

use App\DTOs\Analytics\ReportFilters;
use App\Exceptions\Analytics\ReportRejected;
use App\Models\Tenancy\Tenant;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Services\Billing\FeatureAccessService;
use App\Support\Analytics\MetricCatalog as M;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reads the daily figures for the restaurant reports (SRS §11.2, ADR-0021 §1–6, §20).
 *
 * - Filters are resolved against the member: staff limited to some branches only ever see
 *   those branches (restaurant-wide totals need all-branch scope); without Advanced analytics
 *   the range is the last 90 days.
 * - Totals for the whole restaurant read the branch_key 0 rows; for a set of branches they
 *   add the branch rows. A distinct count summed over branches is flagged as such.
 * - Unique visitors and repeat customers over a range are counted from the raw data
 *   (visitor ids are kept 90 days), never by adding daily values.
 * - Every query names tenant_id explicitly.
 */
class ReportService
{
    public const BASIC_DAYS = 90;

    public const MAX_DAYS = 366;

    public function __construct(
        private readonly TenantAccessService $access,
        private readonly FeatureAccessService $features,
    ) {}

    public function advanced(Tenant $tenant): bool
    {
        return $this->features->enabled($tenant, 'analytics.advanced');
    }

    /**
     * @param  array{from?: mixed, to?: mixed, branches?: mixed, campaign?: mixed}  $input
     */
    public function filters(Tenant $tenant, User $user, array $input): ReportFilters
    {
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();
        $parse = function (mixed $value, CarbonImmutable $default) use ($tenant): CarbonImmutable {
            if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
                return $default;
            }
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $tenant->timezone);

            return $date === false || $date->format('Y-m-d') !== $value ? $default : $date;
        };
        $to = $parse($input['to'] ?? null, $today);
        $from = $parse($input['from'] ?? null, $to->subDays(29));
        if ($to->gt($today)) {
            $to = $today;
        }
        if ($from->gt($to)) {
            throw new ReportRejected('dates', __('The start date must be on or before the end date.'));
        }
        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            throw new ReportRejected('dates', __('Choose at most :days days.', ['days' => self::MAX_DAYS]));
        }
        if (! $this->advanced($tenant) && $from->lt($today->subDays(self::BASIC_DAYS - 1))) {
            throw new ReportRejected('plan', __('Your plan shows the last :days days. Advanced analytics shows older periods.', ['days' => self::BASIC_DAYS]));
        }

        $membership = $this->access->membershipFor($user, $tenant);
        if ($membership === null) {
            throw new ReportRejected('forbidden', __('You do not have access to this restaurant.'));
        }
        $allowed = $this->access->branchIds($membership); // null = all branches
        $restaurantBranches = DB::table('branches')->where('tenant_id', $tenant->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $requested = $this->branchIds($tenant, $input['branches'] ?? null);

        if ($requested === null) {
            $branchIds = $allowed === null ? null : array_values($allowed);
        } else {
            $permitted = $allowed ?? $restaurantBranches;
            if (array_diff($requested, $permitted) !== []) {
                throw new ReportRejected('branch', __('You can only see reports for your branches.'));
            }
            $branchIds = $requested;
        }

        $campaignId = null;
        if (is_string($input['campaign'] ?? null) && $input['campaign'] !== '') {
            $campaignId = DB::table('campaigns')->where('tenant_id', $tenant->id)->where('public_id', $input['campaign'])->value('id');
            if ($campaignId === null) {
                throw new ReportRejected('campaign', __('Unknown offer.'));
            }
            $campaignId = (int) $campaignId;
        }

        return new ReportFilters($from->format('Y-m-d'), $to->format('Y-m-d'), $branchIds, $campaignId);
    }

    /**
     * Totals per metric over the period (dimension '' unless given).
     *
     * @param  list<string>  $codes
     * @return array<string, string>
     */
    public function totals(Tenant $tenant, ReportFilters $f, array $codes, string $dimension = ''): array
    {
        $rows = $this->scoped($tenant, $f)->whereIn('metric_code', $codes)->where('dimension_key', $dimension)
            ->selectRaw('metric_code, SUM(metric_value) AS v')->groupBy('metric_code')->pluck('v', 'metric_code');

        return collect($codes)->mapWithKeys(fn (string $c): array => [$c => Money::fromCents(Money::toCents((string) ($rows[$c] ?? '0')))])->all();
    }

    /**
     * Daily values for the chart and the CSV (every day in the range, zeros included).
     *
     * @param  list<string>  $codes
     * @return array<string, array<string, string>> date => code => value
     */
    public function series(Tenant $tenant, ReportFilters $f, array $codes): array
    {
        $rows = $this->scoped($tenant, $f)->whereIn('metric_code', $codes)->where('dimension_key', '')
            ->selectRaw('metric_date, metric_code, SUM(metric_value) AS v')->groupBy('metric_date', 'metric_code')->get();
        $series = [];
        for ($d = CarbonImmutable::parse($f->from); $d->lte(CarbonImmutable::parse($f->to)); $d = $d->addDay()) {
            $series[$d->format('Y-m-d')] = array_fill_keys($codes, '0.00');
        }
        foreach ($rows as $row) {
            $date = CarbonImmutable::parse($row->metric_date)->format('Y-m-d');
            if (isset($series[$date])) {
                $series[$date][$row->metric_code] = Money::fromCents(Money::toCents((string) $row->v));
            }
        }

        return $series;
    }

    /**
     * Values per dimension (e.g. per campaign, QR code, item), largest first.
     *
     * @return array<string, string> dimension id => value
     */
    public function breakdown(Tenant $tenant, ReportFilters $f, string $code, string $prefix, int $limit = 50): array
    {
        return $this->scoped($tenant, $f)->where('metric_code', $code)->where('dimension_key', 'like', $prefix.':%')
            ->selectRaw('dimension_key, SUM(metric_value) AS v')->groupBy('dimension_key')->orderByDesc('v')->limit($limit)
            ->pluck('v', 'dimension_key')
            ->mapWithKeys(fn ($v, $k): array => [substr((string) $k, strlen($prefix) + 1) => Money::fromCents(Money::toCents((string) $v))])->all();
    }

    /**
     * Branch comparison (Advanced analytics): totals per branch the member may see.
     *
     * @param  list<string>  $codes
     * @return array<int, array<string, string>> branch id => code => value
     */
    public function byBranch(Tenant $tenant, ReportFilters $f, array $codes): array
    {
        $q = DB::table('analytics_daily')->where('tenant_id', $tenant->id)->whereNotNull('branch_id')
            ->whereBetween('metric_date', [$f->from, $f->to])->whereIn('metric_code', $codes)->where('dimension_key', '');
        if ($f->branchIds !== null) {
            $q->whereIn('branch_id', $f->branchIds ?: [0]);
        }
        $out = [];
        foreach ($q->selectRaw('branch_id, metric_code, SUM(metric_value) AS v')->groupBy('branch_id', 'metric_code')->get() as $row) {
            $out[(int) $row->branch_id][$row->metric_code] = Money::fromCents(Money::toCents((string) $row->v));
        }

        return $out;
    }

    /**
     * Loyalty summary: earned, spent, refunded, redeemed (spent − refunded), expired and the
     * outstanding units at the end of the period, per unit type.
     *
     * @return array<string, array<string, int|null>> unit => figure => value (outstanding NULL for branch-limited scope)
     */
    public function loyalty(Tenant $tenant, ReportFilters $f): array
    {
        $codes = [M::LOYALTY_EARNED, M::LOYALTY_CLAIMED, M::LOYALTY_REFUNDED, M::LOYALTY_EXPIRED, M::LOYALTY_ADJUSTED_IN,
            M::LOYALTY_ADJUSTED_OUT, M::LOYALTY_REVERSED, M::LOYALTY_FORFEITED];
        $out = [];
        foreach (['points', 'stamps'] as $unit) {
            $t = $this->totals($tenant, $f, $codes, $unit);
            $int = fn (string $c): int => intdiv(Money::toCents($t[$c]), 100);
            // Outstanding units are a restaurant-wide snapshot: shown only to all-branch staff.
            $outstanding = ! $f->wholeRestaurant() ? null : DB::table('analytics_daily')->where('tenant_id', $tenant->id)->where('branch_key', 0)
                ->where('metric_code', M::LOYALTY_OUTSTANDING)->where('dimension_key', $unit)->where('metric_date', '<=', $f->to)
                ->orderByDesc('metric_date')->value('metric_value');
            $row = [
                'earned' => $int(M::LOYALTY_EARNED),
                'spent' => $int(M::LOYALTY_CLAIMED),
                'refunded' => $int(M::LOYALTY_REFUNDED),
                'redeemed' => $int(M::LOYALTY_CLAIMED) - $int(M::LOYALTY_REFUNDED),
                'expired' => $int(M::LOYALTY_EXPIRED),
                'adjusted' => $int(M::LOYALTY_ADJUSTED_IN) - $int(M::LOYALTY_ADJUSTED_OUT),
                'reversed' => $int(M::LOYALTY_REVERSED),
                'forfeited' => $int(M::LOYALTY_FORFEITED),
                'outstanding' => $outstanding === null ? null : (int) $outstanding,
            ];
            if (array_filter($row) !== []) {
                $out[$unit] = $row;
            }
        }

        return $out;
    }

    /**
     * Unique visitors over the whole range, counted from the raw events. NULL when the range
     * starts more than 90 days ago (visitor ids are no longer kept): the caller then shows
     * "visitor-days", the sum of the daily values.
     */
    public function uniqueVisitors(Tenant $tenant, ReportFilters $f): ?int
    {
        [$from, $to] = $this->utcRange($tenant, $f);
        if ($from->lt(CarbonImmutable::now()->subDays((int) config('qr.visitor_days', 90)))) {
            return null;
        }
        $q = DB::table('engagement_events')->where('tenant_id', $tenant->id)->whereNotNull('visitor_id')
            ->where('occurred_at', '>=', $from)->where('occurred_at', '<', $to);
        if ($f->branchIds !== null) {
            $q->whereIn('branch_id', $f->branchIds ?: [0]);
        }

        return (int) $q->distinct()->count('visitor_id');
    }

    /**
     * Repeat verified customers in the period (ADR-0021 §2): customers with at least two
     * recorded (not reversed) visits, out of all customers with a visit.
     *
     * @return array{customers: int, repeat: int, visits: int}
     */
    public function repeatCustomers(Tenant $tenant, ReportFilters $f): array
    {
        [$from, $to] = $this->utcRange($tenant, $f);
        $q = DB::table('customer_visits')->where('tenant_id', $tenant->id)->where('status', 'recorded')
            ->where('visited_at', '>=', $from)->where('visited_at', '<', $to);
        if ($f->branchIds !== null) {
            $q->whereIn('branch_id', $f->branchIds ?: [0]);
        }
        $per = $q->selectRaw('customer_id, COUNT(*) AS n')->groupBy('customer_id')->pluck('n');

        return [
            'customers' => $per->count(),
            'repeat' => $per->filter(fn ($n): bool => (int) $n >= 2)->count(),
            'visits' => (int) $per->sum(),
        ];
    }

    /**
     * Staff activity (Advanced analytics, ADR-0021 §20): per staff member, what they recorded
     * in the period at the branches the viewer may see.
     *
     * @return list<array{user_id: int, name: string, visits: int, vouchers: int, rewards: int, adjustments: int, actions: int}>
     */
    public function staffActivity(Tenant $tenant, ReportFilters $f): array
    {
        [$from, $to] = $this->utcRange($tenant, $f);
        $branchScoped = function (Builder $q, string $branchColumn) use ($f): Builder {
            return $f->branchIds === null ? $q : $q->whereIn($branchColumn, $f->branchIds ?: [0]);
        };
        $counts = [];
        $collect = function (string $key, Builder $q, string $userColumn) use (&$counts): void {
            foreach ($q->whereNotNull($userColumn)->selectRaw("{$userColumn} AS u, COUNT(*) AS n")->groupBy($userColumn)->get() as $row) {
                $counts[(int) $row->u][$key] = (int) $row->n;
            }
        };
        $collect('visits', $branchScoped(DB::table('customer_visits')->where('tenant_id', $tenant->id)->where('status', 'recorded')
            ->where('visited_at', '>=', $from)->where('visited_at', '<', $to), 'branch_id'), 'verified_by');
        $collect('vouchers', $branchScoped(DB::table('coupon_redemptions')->where('tenant_id', $tenant->id)->whereNull('reversed_at')
            ->where('redeemed_at', '>=', $from)->where('redeemed_at', '<', $to), 'branch_id'), 'redeemed_by');
        $collect('rewards', $branchScoped(DB::table('loyalty_reward_redemptions')->where('tenant_id', $tenant->id)->whereNull('reversed_at')
            ->where('redeemed_at', '>=', $from)->where('redeemed_at', '<', $to), 'branch_id'), 'redeemed_by');
        if ($f->branchIds === null) {
            $collect('adjustments', DB::table('loyalty_transactions')->where('tenant_id', $tenant->id)->where('transaction_type', 'adjust')
                ->where('occurred_at', '>=', $from)->where('occurred_at', '<', $to), 'created_by');
            $collect('actions', DB::table('activity_logs')->where('tenant_id', $tenant->id)->where('actor_type', 'user')
                ->where('occurred_at', '>=', $from)->where('occurred_at', '<', $to), 'actor_id');
        }
        if ($counts === []) {
            return [];
        }
        $members = DB::table('tenant_memberships')->where('tenant_id', $tenant->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $names = DB::table('users')->whereIn('id', array_keys($counts))->pluck('name', 'id');
        $out = [];
        foreach ($counts as $userId => $c) {
            if (! in_array($userId, $members, true)) {
                continue; // platform staff and former members without a membership are not listed
            }
            $out[] = ['user_id' => $userId, 'name' => (string) ($names[$userId] ?? '—'), 'visits' => $c['visits'] ?? 0,
                'vouchers' => $c['vouchers'] ?? 0, 'rewards' => $c['rewards'] ?? 0, 'adjustments' => $c['adjustments'] ?? 0, 'actions' => $c['actions'] ?? 0];
        }
        usort($out, fn (array $a, array $b): int => ($b['visits'] + $b['vouchers'] + $b['rewards']) <=> ($a['visits'] + $a['vouchers'] + $a['rewards']) ?: strcmp($a['name'], $b['name']));

        return $out;
    }

    /** When the figures were last computed (the newest computed_at in the period). */
    public function updatedAt(Tenant $tenant, ReportFilters $f): ?CarbonImmutable
    {
        $at = DB::table('analytics_daily')->where('tenant_id', $tenant->id)->whereBetween('metric_date', [$f->from, $f->to])->max('computed_at');

        return $at === null ? null : CarbonImmutable::parse($at, 'UTC');
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function utcRange(Tenant $tenant, ReportFilters $f): array
    {
        return [
            CarbonImmutable::createFromFormat('!Y-m-d', $f->from, $tenant->timezone)->utc(),
            CarbonImmutable::createFromFormat('!Y-m-d', $f->to, $tenant->timezone)->addDay()->utc(),
        ];
    }

    private function scoped(Tenant $tenant, ReportFilters $f): Builder
    {
        $q = DB::table('analytics_daily')->where('tenant_id', $tenant->id)->whereBetween('metric_date', [$f->from, $f->to]);

        return $f->branchIds === null ? $q->where('branch_key', 0) : $q->whereIn('branch_id', $f->branchIds ?: [0]);
    }

    /** @return list<int>|null */
    private function branchIds(Tenant $tenant, mixed $input): ?array
    {
        if ($input === null || $input === '' || $input === []) {
            return null;
        }
        $publicIds = array_values(array_filter((array) $input, 'is_string'));
        $ids = DB::table('branches')->where('tenant_id', $tenant->id)->whereIn('public_id', $publicIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($ids) !== count(array_unique($publicIds))) {
            throw new ReportRejected('branch', __('Unknown branch.'));
        }
        sort($ids);

        return $ids;
    }
}
