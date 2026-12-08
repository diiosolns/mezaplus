<?php

namespace App\Services\Platform;

use App\Enums\Billing\BillingCycle;
use App\Support\Analytics\MetricCatalog as M;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Platform dashboard figures (ADR-0021 §14). No customer data: only counts per restaurant
 * status and plan, money from subscriptions and confirmed payments, and platform-wide usage
 * from analytics_daily.
 *
 * "Contracted monthly value" is the monthly price of the subscriptions that are active or in
 * grace (what restaurants have agreed to pay, not money received). "Confirmed payments" are
 * payments confirmed this calendar month (Africa/Dar_es_Salaam). The two are always shown
 * separately and never called revenue.
 */
class PlatformMetricsService
{
    /** @return array<string, int> status => restaurants */
    public function tenantsByStatus(): array
    {
        return DB::table('tenants')->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
    }

    /** @return list<array{plan: string, status: string, count: int}> */
    public function subscriptions(): array
    {
        return DB::table('tenant_subscriptions')->join('subscription_plans', 'subscription_plans.id', '=', 'tenant_subscriptions.plan_id')
            ->selectRaw('subscription_plans.name AS plan, tenant_subscriptions.status AS status, COUNT(*) AS n')
            ->groupBy('subscription_plans.name', 'tenant_subscriptions.status')->orderBy('subscription_plans.name')->get()
            ->map(fn ($r): array => ['plan' => (string) $r->plan, 'status' => (string) $r->status, 'count' => (int) $r->n])->all();
    }

    /** Sum of monthly prices of active and grace subscriptions (trials excluded), TZS. */
    public function contractedMonthlyValue(): string
    {
        $cents = 0;
        foreach (DB::table('tenant_subscriptions')->whereIn('status', ['active', 'grace'])->where('is_trial', false)->get(['price', 'billing_cycle']) as $row) {
            $months = BillingCycle::tryFrom((string) $row->billing_cycle)?->months() ?? 1;
            $cents += intdiv(Money::toCents((string) $row->price), max(1, $months));
        }

        return Money::fromCents($cents);
    }

    /** @return array{amount: string, count: int} */
    public function confirmedPaymentsThisMonth(?CarbonImmutable $now = null): array
    {
        $local = ($now ?? CarbonImmutable::now())->setTimezone((string) config('mezaplus.display_timezone', 'Africa/Dar_es_Salaam'));
        $from = $local->startOfMonth()->utc();
        $to = $local->startOfMonth()->addMonth()->utc();
        $rows = DB::table('payments')->where('status', 'confirmed')->where('confirmed_at', '>=', $from)->where('confirmed_at', '<', $to)->pluck('amount');
        $cents = 0;
        foreach ($rows as $amount) {
            $cents += Money::toCents((string) $amount);
        }

        return ['amount' => Money::fromCents($cents), 'count' => $rows->count()];
    }

    /**
     * Platform-wide usage over the last $days days from the restaurant totals (branch_key 0).
     *
     * @return array<string, int>
     */
    public function usage(int $days = 30): array
    {
        $from = CarbonImmutable::now()->subDays($days - 1)->format('Y-m-d');
        $codes = [M::SCANS, M::PORTAL_VISITS, M::MENU_VIEWS, M::COUPONS_REDEEMED, M::VISITS_RECORDED, M::FEEDBACK_COUNT, M::CUSTOMERS_NEW];
        $rows = DB::table('analytics_daily')->where('branch_key', 0)->where('dimension_key', '')->whereIn('metric_code', $codes)
            ->where('metric_date', '>=', $from)->selectRaw('metric_code, SUM(metric_value) AS v')->groupBy('metric_code')->pluck('v', 'metric_code');

        return collect($codes)->mapWithKeys(fn (string $c): array => [$c => (int) round((float) ($rows[$c] ?? 0))])->all();
    }

    /** @return array{active: int, with_scans: int} restaurants active / with at least one scan in the period */
    public function activity(int $days = 30): array
    {
        $from = CarbonImmutable::now()->subDays($days - 1)->format('Y-m-d');

        return [
            'active' => (int) DB::table('tenants')->where('status', 'active')->count(),
            'with_scans' => (int) DB::table('analytics_daily')->where('branch_key', 0)->where('dimension_key', '')->where('metric_code', M::SCANS)
                ->where('metric_date', '>=', $from)->distinct()->count('tenant_id'),
        ];
    }

    /**
     * Usage per day for the platform analytics page.
     *
     * @return array<string, array<string, int>> date => code => value
     */
    public function dailyUsage(int $days = 30): array
    {
        $start = CarbonImmutable::now()->subDays($days - 1)->startOfDay();
        $codes = [M::SCANS, M::PORTAL_VISITS, M::COUPONS_REDEEMED, M::VISITS_RECORDED];
        $out = [];
        for ($d = $start; $d->lte(CarbonImmutable::now()); $d = $d->addDay()) {
            $out[$d->format('Y-m-d')] = array_fill_keys($codes, 0);
        }
        foreach (DB::table('analytics_daily')->where('branch_key', 0)->where('dimension_key', '')->whereIn('metric_code', $codes)
            ->where('metric_date', '>=', $start->format('Y-m-d'))->selectRaw('metric_date, metric_code, SUM(metric_value) AS v')
            ->groupBy('metric_date', 'metric_code')->get() as $row) {
            $date = substr((string) $row->metric_date, 0, 10);
            if (isset($out[$date])) {
                $out[$date][$row->metric_code] = (int) round((float) $row->v);
            }
        }

        return $out;
    }
}
