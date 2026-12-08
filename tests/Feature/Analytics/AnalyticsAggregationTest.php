<?php

namespace Tests\Feature\Analytics;

use App\Jobs\Analytics\AggregateAnalyticsJob;
use App\Jobs\Analytics\GenerateDailyAnalyticsJob;
use App\Models\Customer\CustomerVisit;
use App\Models\Restaurant\RestaurantTable;
use App\Services\Analytics\AnalyticsService;
use App\Services\Campaign\CouponRedemptionService;
use App\Services\Customer\CustomerVisitService;
use App\Services\Feedback\FeedbackService;
use App\Support\Analytics\MetricCatalog as M;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ADR-0021 §1–4: the daily figures are recomputed from the source tables for the restaurant's
 * local day, match those tables exactly, and a rerun writes the same rows.
 */
class AnalyticsAggregationTest extends TestCase
{
    use BuildsAnalytics, RefreshDatabase;

    private const DAY = '2026-12-01';

    protected function setUp(): void
    {
        parent::setUp();
        // 10:00 in Dar es Salaam (UTC+3).
        $this->travelTo(CarbonImmutable::parse(self::DAY.' 07:00:00', 'UTC'));
    }

    public function test_figures_reconcile_with_the_source_tables_without_double_counting(): void
    {
        ['r' => $r] = $this->loyaltyRestaurant('an-reconcile');
        $second = $this->addBranch($r->tenant, 'Mlimani');
        $qr = $this->tableCode(['r' => $r, 'table' => $this->inTenant($r->tenant, fn () => RestaurantTable::query()->first())]);
        [$v1, $v2, $v3] = [$this->visitor($r), $this->visitor($r), $this->visitor($r)];

        // Three scans from two browsers, portal sessions and views.
        $this->scanAt($r, $qr->id, now(), $v1);
        $this->scanAt($r, $qr->id, now(), $v1);
        $this->scanAt($r, $qr->id, now(), $v2);
        $this->eventAt($r, 'visit', now(), $v1, $r->branch);
        $this->eventAt($r, 'visit', now(), $v2, $r->branch);
        $this->eventAt($r, 'menu_view', now(), $v3, null, 'menu', 1);
        $this->eventAt($r, 'category_view', now(), $v3, null, 'category', 7);

        // Verified visits: two for Asha (one reversed), one for Baraka at the second branch.
        $asha = $this->verifiedCustomer($r, 'asha@example.com');
        $baraka = $this->verifiedCustomer($r, 'baraka@example.com');
        $this->earn($r, $asha, '12000.50');
        $reversed = $this->earn($r, $asha, '30000');
        $this->earn($r, $baraka, '8000', $second);
        $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->reverse($reversed, 'Wrong customer', $r->owner));
        app()->forgetScopedInstances();

        // Anonymous vouchers: one redeemed (20% of 20,000), one redeemed then reversed.
        $campaign = $this->published($r);
        $kept = $this->claim($r, $campaign);
        $undone = $this->claim($r, $campaign);
        $this->redeem($r, $kept->code);
        $redemption = $this->redeem($r, $undone->code)->redemption;
        $this->inTenant($r->tenant, fn () => app(CouponRedemptionService::class)->reverse($redemption, 'Entered twice', $r->owner));
        app()->forgetScopedInstances();

        // Feedback: one shown, one hidden as spam.
        $this->inTenant($r->tenant, function () use ($r): void {
            $service = app(FeedbackService::class);
            $service->submit($r->tenant, $r->branch, null, $this->visitor($r), null, 4, 'Good', false, 'en');
            $spam = $service->submit($r->tenant, $r->branch, null, $this->visitor($r), null, 1, 'buy now', false, 'en');
            $service->hide($r->tenant, $spam, $r->owner, 'spam');
        });
        app()->forgetScopedInstances();

        $this->aggregate($r, self::DAY);

        $t = $r->tenant->id;
        $this->assertSame('3', $this->figure($r, self::DAY, M::SCANS));
        $this->assertSame((string) DB::table('qr_scan_events')->where('tenant_id', $t)->count(), $this->figure($r, self::DAY, M::SCANS));
        $this->assertSame('3', $this->figure($r, self::DAY, M::SCANS, 'qr:'.$qr->id));
        $this->assertSame('2', $this->figure($r, self::DAY, M::PORTAL_VISITS));
        $this->assertSame('1', $this->figure($r, self::DAY, M::MENU_VIEWS));
        $this->assertSame('1', $this->figure($r, self::DAY, M::CATEGORY_VIEWS, 'category:7'));
        $this->assertSame((string) DB::table('engagement_events')->where('tenant_id', $t)->distinct()->count('visitor_id'), $this->figure($r, self::DAY, M::UNIQUE_VISITORS));

        // Verified visits and purchase value: reversed visit left out, each receipt once.
        $recorded = CustomerVisit::acrossTenants()->where('tenant_id', $t)->where('status', 'recorded');
        $this->assertSame((string) (clone $recorded)->count(), $this->figure($r, self::DAY, M::VISITS_RECORDED));
        $this->assertSame('2', $this->figure($r, self::DAY, M::VISITS_RECORDED));
        $this->assertSame('20000.50', $this->figure($r, self::DAY, M::PURCHASE_VALUE));
        $this->assertSame('12000.50', $this->figure($r, self::DAY, M::PURCHASE_VALUE, '', $r->branch));
        $this->assertSame('8000', $this->figure($r, self::DAY, M::PURCHASE_VALUE, '', $second));
        $this->assertSame('2', $this->figure($r, self::DAY, M::VISITS_CUSTOMERS));
        $this->assertSame('2', $this->figure($r, self::DAY, M::CUSTOMERS_NEW));

        // Vouchers: the anonymous 20,000 purchase is not "verified purchase value"; the
        // reversed redemption gives no discount.
        $this->assertSame('2', $this->figure($r, self::DAY, M::COUPONS_CLAIMED));
        $this->assertSame('1', $this->figure($r, self::DAY, M::COUPONS_REDEEMED));
        $this->assertSame('4000', $this->figure($r, self::DAY, M::DISCOUNT_VALUE));
        $this->assertSame('4000', $this->figure($r, self::DAY, M::DISCOUNT_VALUE, 'campaign:'.$campaign->id));
        $this->assertSame($this->plain(DB::table('coupon_redemptions')->where('tenant_id', $t)->whereNull('reversed_at')->sum('discount_amount')),
            $this->figure($r, self::DAY, M::DISCOUNT_VALUE));

        // Loyalty units match the ledger: 120 earned for Asha, 300 then reversed, none at the
        // second branch (not in the programme).
        $earned = (int) DB::table('loyalty_transactions')->where('tenant_id', $t)->whereIn('transaction_type', ['earn', 'bonus'])->sum('amount');
        $this->assertSame((string) $earned, $this->figure($r, self::DAY, M::LOYALTY_EARNED, 'points'));
        $this->assertSame('300', $this->figure($r, self::DAY, M::LOYALTY_REVERSED, 'points'));
        $this->assertSame((string) DB::table('loyalty_transactions')->where('tenant_id', $t)->sum('amount'), $this->figure($r, self::DAY, M::LOYALTY_OUTSTANDING, 'points'));

        // Feedback: hidden spam excluded.
        $this->assertSame('1', $this->figure($r, self::DAY, M::FEEDBACK_COUNT));
        $this->assertSame('4', $this->figure($r, self::DAY, M::FEEDBACK_RATING_SUM));

        // Additive figures: branch rows add up to the restaurant row (rows without a branch
        // are only in the restaurant row).
        foreach ([M::VISITS_RECORDED, M::PURCHASE_VALUE, M::COUPONS_REDEEMED, M::SCANS] as $code) {
            $sum = DB::table('analytics_daily')->where('tenant_id', $t)->where('metric_date', self::DAY)->where('metric_code', $code)
                ->where('dimension_key', '')->whereNotNull('branch_id')->sum('metric_value');
            $this->assertEquals((float) $this->figure($r, self::DAY, $code), (float) $sum, $code);
        }
    }

    public function test_a_scan_or_portal_session_is_never_a_visit(): void
    {
        $live = $this->livePortal('an-scans');
        $r = $live['r'];
        $qr = $this->tableCode($live);
        $visitor = $this->visitor($r);
        foreach (range(1, 5) as $i) {
            $this->scanAt($r, $qr->id, now(), $visitor);
            $this->eventAt($r, 'visit', now(), $visitor, $r->branch);
        }

        $this->aggregate($r, self::DAY);

        $this->assertSame('5', $this->figure($r, self::DAY, M::SCANS));
        $this->assertSame('5', $this->figure($r, self::DAY, M::PORTAL_VISITS));
        $this->assertSame('1', $this->figure($r, self::DAY, M::UNIQUE_VISITORS));
        $this->assertSame('0', $this->figure($r, self::DAY, M::VISITS_RECORDED));
        $this->assertSame('0', $this->figure($r, self::DAY, M::VISITS_CUSTOMERS));
        $this->assertSame('0', $this->figure($r, self::DAY, M::PURCHASE_VALUE));
    }

    /**
     * A branch with several QR codes, items or categories gets one branch figure that is
     * the sum of those per-code/per-item figures (regression: it used to write one branch
     * row per code, which the unique key refused).
     */
    public function test_a_branch_figure_adds_up_several_codes_and_items(): void
    {
        $live = $this->livePortal('an-multi');
        $r = $live['r'];
        $tableCode = $this->tableCode($live);
        $branchCode = $this->qr($r, ['type' => 'branch', 'branch' => $r->branch->public_id]);
        $this->scanAt($r, $tableCode->id, now());
        $this->scanAt($r, $tableCode->id, now());
        $this->scanAt($r, $branchCode->id, now());
        foreach ([3, 3, 4] as $item) {
            $this->eventAt($r, 'item_view', now(), null, $r->branch, 'item', $item);
        }
        $this->eventAt($r, 'category_view', now(), null, $r->branch, 'menu_category', 1);
        $this->eventAt($r, 'category_view', now(), null, $r->branch, 'menu_category', 2);

        $this->aggregate($r, self::DAY);
        $this->assertSame($this->storedRows($r, self::DAY), (function () use ($r): array {
            $this->aggregate($r, self::DAY);

            return $this->storedRows($r, self::DAY);
        })());

        $this->assertSame('3', $this->figure($r, self::DAY, M::SCANS, '', $r->branch));
        $this->assertSame('3', $this->figure($r, self::DAY, M::SCANS));
        $this->assertSame('2', $this->figure($r, self::DAY, M::SCANS, 'qr:'.$tableCode->id, $r->branch));
        $this->assertSame('1', $this->figure($r, self::DAY, M::SCANS, 'qr:'.$branchCode->id, $r->branch));
        $this->assertSame('3', $this->figure($r, self::DAY, M::ITEM_VIEWS, '', $r->branch));
        $this->assertSame('2', $this->figure($r, self::DAY, M::ITEM_VIEWS, 'item:3'));
        $this->assertSame('2', $this->figure($r, self::DAY, M::CATEGORY_VIEWS, '', $r->branch));
    }

    public function test_days_follow_the_restaurant_time_zone(): void
    {
        $live = $this->livePortal('an-zone');
        $r = $live['r'];
        $qr = $this->tableCode($live);

        // 23:59 and 00:30 local time on either side of midnight in Dar es Salaam (UTC+3).
        $this->scanAt($r, $qr->id, '2026-12-01 20:59:00'); // 23:59 on the 1st
        $this->scanAt($r, $qr->id, '2026-12-01 21:30:00'); // 00:30 on the 2nd
        $this->scanAt($r, $qr->id, '2026-11-30 21:00:00'); // 00:00 on the 1st

        $this->aggregate($r, '2026-12-01');
        $this->aggregate($r, '2026-12-02');

        $this->assertSame('2', $this->figure($r, '2026-12-01', M::SCANS));
        $this->assertSame('1', $this->figure($r, '2026-12-02', M::SCANS));
        $this->assertSame(['2026-12-01', '2026-11-30'], AnalyticsService::recentDates($r->tenant, 2));
        $this->assertSame(['2026-12-02', '2026-12-01'], AnalyticsService::recentDates($r->tenant, 2, CarbonImmutable::parse('2026-12-01 21:30:00', 'UTC')));
    }

    public function test_reruns_are_idempotent_and_pick_up_new_source_rows(): void
    {
        $live = $this->livePortal('an-rerun');
        $r = $live['r'];
        $qr = $this->tableCode($live);
        $this->scanAt($r, $qr->id, now(), $this->visitor($r));
        $this->eventAt($r, 'item_view', now(), null, $r->branch, 'item', 3);

        $first = $this->aggregate($r, self::DAY);
        $rows = $this->storedRows($r, self::DAY);
        $second = $this->aggregate($r, self::DAY);

        $this->assertSame($first, $second);
        $this->assertSame($rows, $this->storedRows($r, self::DAY));
        $this->assertSame($first, DB::table('analytics_daily')->where('tenant_id', $r->tenant->id)->where('metric_date', self::DAY)->count());

        $this->scanAt($r, $qr->id, now());
        $this->aggregate($r, self::DAY);
        $this->assertSame('2', $this->figure($r, self::DAY, M::SCANS));
        $this->assertSame(1, DB::table('analytics_daily')->where('tenant_id', $r->tenant->id)->where('metric_date', self::DAY)
            ->where('metric_code', M::SCANS)->where('dimension_key', '')->whereNull('branch_id')->count());

        // Everything removed at the source: the day is emptied, not left stale.
        DB::table('qr_scan_events')->where('tenant_id', $r->tenant->id)->delete();
        DB::table('engagement_events')->where('tenant_id', $r->tenant->id)->delete();
        $this->assertSame(0, $this->aggregate($r, self::DAY));
        $this->assertSame([], $this->storedRows($r, self::DAY));
    }

    public function test_each_restaurant_only_gets_its_own_figures(): void
    {
        $a = $this->livePortal('an-iso-a');
        $b = $this->livePortal('an-iso-b');
        $this->scanAt($a['r'], $this->tableCode($a)->id, now());
        $codeB = $this->tableCode($b);
        $this->scanAt($b['r'], $codeB->id, now());
        $this->scanAt($b['r'], $codeB->id, now());

        $this->aggregate($a['r'], self::DAY);

        $this->assertSame('1', $this->figure($a['r'], self::DAY, M::SCANS));
        $this->assertSame([], $this->storedRows($b['r'], self::DAY));

        $this->aggregate($b['r'], self::DAY);
        $this->assertSame('2', $this->figure($b['r'], self::DAY, M::SCANS));
        $this->assertSame('1', $this->figure($a['r'], self::DAY, M::SCANS));
    }

    public function test_the_daily_job_recomputes_an_older_day_corrected_later(): void
    {
        ['r' => $r] = $this->loyaltyRestaurant('an-late');
        $customer = $this->verifiedCustomer($r, 'late@example.com');
        $visit = $this->earn($r, $customer, '15000');
        $this->aggregate($r, self::DAY);
        $this->assertSame('1', $this->figure($r, self::DAY, M::VISITS_RECORDED));

        // Five days later (outside the three-day window) the visit is reversed.
        $this->travelTo(CarbonImmutable::parse('2026-12-06 07:00:00', 'UTC'));
        $this->inTenant($r->tenant, fn () => app(CustomerVisitService::class)->reverse($visit->fresh(), 'Wrong receipt', $r->owner));
        app()->forgetScopedInstances();

        $this->assertSame([self::DAY], app(AnalyticsService::class)->datesChangedSince($r->tenant, CarbonImmutable::now()->subHours(26)));
        $result = app()->call([new GenerateDailyAnalyticsJob, 'handle']);

        $this->assertGreaterThanOrEqual(4, $result['days']);
        $this->assertSame('0', $this->figure($r, self::DAY, M::VISITS_RECORDED));
        $this->assertSame('0', $this->figure($r, self::DAY, M::PURCHASE_VALUE));
    }

    public function test_the_hourly_job_covers_today_and_yesterday_and_records_its_heartbeat(): void
    {
        $live = $this->livePortal('an-hourly');
        $r = $live['r'];
        $qr = $this->tableCode($live);
        $this->scanAt($r, $qr->id, now());
        $this->scanAt($r, $qr->id, now()->subDay());

        dispatch(new AggregateAnalyticsJob);

        $this->assertSame('1', $this->figure($r, self::DAY, M::SCANS));
        $this->assertSame('1', $this->figure($r, '2026-11-30', M::SCANS));
        $run = DB::table('scheduled_task_runs')->where('task', 'analytics:hourly')->first();
        $this->assertNotNull($run);
        $this->assertSame('success', $run->last_status);
        $this->assertNotNull($run->last_success_at);
    }

    public function test_the_rebuild_command_recomputes_a_range_and_rejects_bad_input(): void
    {
        $live = $this->livePortal('an-rebuild');
        $r = $live['r'];
        $qr = $this->tableCode($live);
        $this->scanAt($r, $qr->id, '2026-11-28 08:00:00');
        $this->scanAt($r, $qr->id, now());

        $this->artisan('analytics:rebuild', ['from' => '2026-11-28', 'to' => self::DAY, '--tenant' => 'an-rebuild'])->assertSuccessful();
        $this->assertSame('1', $this->figure($r, '2026-11-28', M::SCANS));
        $this->assertSame('1', $this->figure($r, self::DAY, M::SCANS));

        $this->artisan('analytics:rebuild', ['from' => '2026-12-01', 'to' => '2026-11-01'])->assertFailed();
        $this->artisan('analytics:rebuild', ['from' => 'yesterday', 'to' => '2026-11-01'])->assertFailed();
        $this->artisan('analytics:rebuild', ['from' => '2026-11-01', 'to' => '2026-11-02', '--tenant' => 'nobody'])->assertFailed();
    }
}
