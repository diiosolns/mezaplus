<?php

namespace App\Services\Analytics;

use App\Models\Tenancy\Tenant;
use App\Support\Analytics\MetricCatalog as M;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SRS §10 AnalyticsService::aggregateDaily(tenant, date) (ADR-0021 §1–4).
 *
 * A "day" is the restaurant's local calendar day, converted to a UTC range for the source
 * queries. The whole restaurant day is recomputed from the source tables and written in one
 * transaction (delete, then insert), under a lock per restaurant and day, so a rerun gives
 * exactly the same rows and two runs at once cannot interleave. Only non-zero values are
 * stored. Every query names tenant_id explicitly (jobs run without a request).
 *
 * No double counting: verified purchase value comes only from customer_visits (a voucher
 * redemption by a verified customer creates one visit with the same receipt); discounts only
 * from coupon_redemptions. Reversed visits and redemptions are excluded; hidden feedback too.
 */
class AnalyticsService
{
    /** @var list<array{branch_id: int|null, code: string, dim: string, value: string}> */
    private array $rows = [];

    /**
     * Recomputes one local day. Returns the number of rows written.
     */
    public function aggregateDaily(Tenant $tenant, string $date): int
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $tenant->timezone);
        if ($day === false || $day->format('Y-m-d') !== $date) {
            throw new \InvalidArgumentException("Invalid date {$date}");
        }
        $from = $day->startOfDay()->utc();
        $to = $day->addDay()->startOfDay()->utc();

        return Cache::lock("analytics:{$tenant->id}:{$date}", 300)->block(30, function () use ($tenant, $date, $from, $to): int {
            $this->rows = [];
            $this->collect($tenant->id, $from, $to);
            $rows = $this->rows;
            $now = now();

            DB::transaction(function () use ($tenant, $date, $rows, $now): void {
                DB::table('analytics_daily')->where('tenant_id', $tenant->id)->where('metric_date', $date)->delete();
                foreach (array_chunk($rows, 500) as $chunk) {
                    DB::table('analytics_daily')->insert(array_map(fn (array $r): array => [
                        'tenant_id' => $tenant->id,
                        'branch_id' => $r['branch_id'],
                        'metric_date' => $date,
                        'metric_code' => $r['code'],
                        'dimension_key' => $r['dim'],
                        'metric_value' => $r['value'],
                        'computed_at' => $now,
                    ], $chunk));
                }
            });

            return count($rows);
        });
    }

    /**
     * Today and yesterday in the restaurant's time zone (the hourly job).
     *
     * @return list<string>
     */
    public static function recentDates(Tenant $tenant, int $days, ?CarbonImmutable $now = null): array
    {
        $today = ($now ?? CarbonImmutable::now())->setTimezone($tenant->timezone)->startOfDay();

        return array_map(fn (int $i): string => $today->subDays($i)->format('Y-m-d'), range(0, max(0, $days - 1)));
    }

    /**
     * Local days whose figures changed after the fact (a reversal or hidden feedback since
     * $since): the daily job recomputes them even when they are older than its window.
     *
     * @return list<string>
     */
    public function datesChangedSince(Tenant $tenant, CarbonImmutable $since): array
    {
        $sources = [
            ['coupon_redemptions', 'reversed_at', 'redeemed_at'],
            ['customer_visits', 'reversed_at', 'visited_at'],
            ['loyalty_reward_redemptions', 'reversed_at', 'redeemed_at'],
            ['customer_feedback', 'hidden_at', 'submitted_at'],
            ['customer_feedback', 'comment_erased_at', 'submitted_at'],
        ];
        $dates = [];
        foreach ($sources as [$table, $changed, $original]) {
            DB::table($table)->where('tenant_id', $tenant->id)->where($changed, '>=', $since)
                ->orderBy('id')->pluck($original)->each(function ($at) use ($tenant, &$dates): void {
                    $dates[CarbonImmutable::parse($at, 'UTC')->setTimezone($tenant->timezone)->format('Y-m-d')] = true;
                });
        }
        ksort($dates);

        return array_keys($dates);
    }

    private function collect(int $tenantId, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $range = fn (Builder $q, string $column): Builder => $q->where($column, '>=', $from)->where($column, '<', $to);
        $t = fn (string $table): Builder => DB::table($table)->where("{$table}.tenant_id", $tenantId);

        // QR scans, per code.
        $this->counts(M::SCANS, $range($t('qr_scan_events'), 'scanned_at'), 'branch_id', 'qr_code_id', 'qr');

        // Engagement events.
        $events = fn (string $type): Builder => $range($t('engagement_events'), 'occurred_at')->where('event_type', $type);
        $this->counts(M::PORTAL_VISITS, $events('visit'), 'branch_id');
        $this->counts(M::MENU_VIEWS, $events('menu_view'), 'branch_id', 'subject_id', 'menu');
        $this->counts(M::CATEGORY_VIEWS, $events('category_view'), 'branch_id', 'subject_id', 'category');
        $this->counts(M::ITEM_VIEWS, $events('item_view'), 'branch_id', 'subject_id', 'item');
        $this->counts(M::OFFER_IMPRESSIONS, $events('offer_impression'), 'branch_id', 'subject_id', 'campaign');
        $this->counts(M::OFFER_VIEWS, $events('offer_view'), 'branch_id', 'subject_id', 'campaign');
        $this->distinct(M::UNIQUE_VISITORS, fn () => $range($t('engagement_events'), 'occurred_at')->whereNotNull('visitor_id'), 'visitor_id');

        // Vouchers.
        $this->counts(M::COUPONS_CLAIMED, $range($t('coupons'), 'claimed_at'), 'branch_id', 'campaign_id', 'campaign');
        $redeemed = fn () => $range($t('coupon_redemptions'), 'redeemed_at')->whereNull('reversed_at');
        $this->counts(M::COUPONS_REDEEMED, $redeemed(), 'branch_id', 'campaign_id', 'campaign');
        $this->sums(M::DISCOUNT_VALUE, $redeemed(), 'discount_amount', 'branch_id', 'campaign_id', 'campaign');
        $this->counts(M::COUPONS_EXPIRED, $range($t('coupons'), 'expires_at')->where('status', 'expired'), 'branch_id', 'campaign_id', 'campaign');

        // Customers and verified visits.
        $this->counts(M::CUSTOMERS_NEW, $range($t('customers'), 'registered_at'), null);
        $visits = fn () => $range($t('customer_visits'), 'visited_at')->where('status', 'recorded');
        $this->counts(M::VISITS_RECORDED, $visits(), 'branch_id');
        $this->sums(M::PURCHASE_VALUE, $visits(), 'purchase_amount', 'branch_id');
        $this->distinct(M::VISITS_CUSTOMERS, $visits, 'customer_id', 'branch_id');

        // Loyalty units (by unit type).
        $tx = fn (array $types) => $range($t('loyalty_transactions'), 'occurred_at')->whereIn('transaction_type', $types);
        $this->unitSums(M::LOYALTY_EARNED, $tx(['earn', 'bonus']), 1);
        $this->unitSums(M::LOYALTY_CLAIMED, $tx(['claim']), -1);
        $this->unitSums(M::LOYALTY_REFUNDED, $tx(['refund']), 1);
        $this->unitSums(M::LOYALTY_EXPIRED, $tx(['expire']), -1);
        $this->unitSums(M::LOYALTY_ADJUSTED_IN, $tx(['adjust'])->where('amount', '>', 0), 1);
        $this->unitSums(M::LOYALTY_ADJUSTED_OUT, $tx(['adjust'])->where('amount', '<', 0), -1);
        $this->unitSums(M::LOYALTY_REVERSED, $tx(['reverse']), -1);
        $this->unitSums(M::LOYALTY_FORFEITED, $tx(['forfeit']), -1);
        $outstanding = $t('loyalty_transactions')->where('occurred_at', '<', $to)
            ->selectRaw('unit_type AS dim, SUM(amount) AS v')->groupBy('unit_type')->get();
        foreach ($outstanding as $row) {
            $this->add(null, M::LOYALTY_OUTSTANDING, (string) $row->dim, (string) $row->v);
        }

        // Rewards.
        $claims = fn () => DB::table('loyalty_reward_claims')->where('loyalty_reward_claims.tenant_id', $tenantId);
        $this->counts(M::REWARDS_CLAIMED, $range($claims(), 'claimed_at'), null, 'reward_id', 'reward');
        $this->counts(M::REWARDS_EXPIRED, $range($claims(), 'expires_at')->where('status', 'expired'), null, 'reward_id', 'reward');
        $this->counts(M::REWARDS_VOIDED, $range($claims(), 'voided_at'), null, 'reward_id', 'reward');
        $redemptions = $range($t('loyalty_reward_redemptions'), 'loyalty_reward_redemptions.redeemed_at')
            ->whereNull('loyalty_reward_redemptions.reversed_at')
            ->join('loyalty_reward_claims', 'loyalty_reward_claims.id', '=', 'loyalty_reward_redemptions.claim_id');
        $this->counts(M::REWARDS_REDEEMED, $redemptions, 'loyalty_reward_redemptions.branch_id', 'loyalty_reward_claims.reward_id', 'reward');

        // Feedback (hidden spam excluded).
        $feedback = fn () => $range($t('customer_feedback'), 'submitted_at')->where('status', '<>', 'hidden');
        $this->counts(M::FEEDBACK_COUNT, $feedback(), 'branch_id');
        $this->sums(M::FEEDBACK_RATING_SUM, $feedback(), 'rating', 'branch_id');
    }

    /**
     * COUNT(*) per branch (and per dimension); the restaurant total is the sum of all groups,
     * including rows without a branch.
     */
    private function counts(string $code, Builder $query, ?string $branchColumn, ?string $dimColumn = null, ?string $dimPrefix = null): void
    {
        $this->grouped($code, $query, 'COUNT(*)', $branchColumn, $dimColumn, $dimPrefix);
    }

    private function sums(string $code, Builder $query, string $column, ?string $branchColumn, ?string $dimColumn = null, ?string $dimPrefix = null): void
    {
        $this->grouped($code, $query, "SUM({$column})", $branchColumn, $dimColumn, $dimPrefix);
    }

    private function grouped(string $code, Builder $query, string $aggregate, ?string $branchColumn, ?string $dimColumn, ?string $dimPrefix): void
    {
        $select = [($branchColumn ?? 'NULL').' AS b'];
        $groups = $branchColumn !== null ? [$branchColumn] : [];
        if ($dimColumn !== null) {
            $select[] = "{$dimColumn} AS d";
            $groups[] = $dimColumn;
        }
        $select[] = "{$aggregate} AS v";
        $q = $query->selectRaw(implode(', ', $select));
        if ($groups !== []) {
            $q->groupBy($groups);
        }

        // A branch has one row per dimension value (e.g. one per QR code), so its overall
        // figure ('' dimension) is the sum of those rows, as is the whole-restaurant figure.
        $branches = [];
        $totals = [];
        foreach ($q->get() as $row) {
            $dims = [''];
            if ($dimColumn !== null && $row->d !== null) {
                $dims[] = $dimPrefix.':'.$row->d;
            }
            $cents = Money::toCents((string) $row->v);
            foreach ($dims as $dim) {
                if ($row->b !== null) {
                    $branches[(int) $row->b][$dim] = ($branches[(int) $row->b][$dim] ?? 0) + $cents;
                }
                $totals[$dim] = ($totals[$dim] ?? 0) + $cents;
            }
        }
        foreach ($branches as $branchId => $values) {
            foreach ($values as $dim => $cents) {
                $this->add($branchId, $code, (string) $dim, Money::fromCents($cents));
            }
        }
        foreach ($totals as $dim => $cents) {
            $this->add(null, $code, (string) $dim, Money::fromCents($cents));
        }
    }

    /** COUNT(DISTINCT x): computed per branch and separately for the whole restaurant. */
    private function distinct(string $code, \Closure $query, string $column, ?string $branchColumn = 'branch_id'): void
    {
        if ($branchColumn !== null) {
            foreach ($query()->whereNotNull($branchColumn)->selectRaw("{$branchColumn} AS b, COUNT(DISTINCT {$column}) AS v")->groupBy($branchColumn)->get() as $row) {
                $this->add((int) $row->b, $code, '', (string) $row->v);
            }
        }
        $this->add(null, $code, '', (string) $query()->distinct()->count($column));
    }

    /** Loyalty units per unit type (dimension `points`/`stamps`), signed so values are positive. */
    private function unitSums(string $code, Builder $query, int $sign): void
    {
        $totals = [];
        foreach ($query->selectRaw('branch_id AS b, unit_type AS u, SUM(amount) AS v')->groupBy('branch_id', 'unit_type')->get() as $row) {
            $value = (string) ($sign * (int) $row->v);
            if ($row->b !== null) {
                $this->add((int) $row->b, $code, (string) $row->u, $value);
            }
            $totals[$row->u] = ($totals[$row->u] ?? 0) + (int) $value;
        }
        foreach ($totals as $unit => $value) {
            $this->add(null, $code, (string) $unit, (string) $value);
        }
    }

    private function add(?int $branchId, string $code, string $dim, string $value): void
    {
        $cents = Money::toCents($value);
        if ($cents === 0) {
            return;
        }
        if (strlen($dim) > 40) {
            Log::warning('analytics.dimension_too_long', ['code' => $code]);

            return;
        }
        $this->rows[] = ['branch_id' => $branchId, 'code' => $code, 'dim' => $dim, 'value' => Money::fromCents($cents)];
    }
}
