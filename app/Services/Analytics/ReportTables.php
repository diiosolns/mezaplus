<?php

namespace App\Services\Analytics;

use App\DTOs\Analytics\ReportFilters;
use App\Exceptions\Analytics\ReportRejected;
use App\Models\Tenancy\Tenant;
use App\Support\Analytics\MetricCatalog as M;
use Illuminate\Support\Facades\DB;

/**
 * The report tables shown on the reports page and exported (ADR-0021 §7–8, §20, §22). Only
 * aggregate figures: no customer names, phone numbers or e-mail addresses ever appear.
 *
 * Reports: daily (one row per day), campaigns, items, qr (per code), branches (Advanced),
 * staff (Advanced), loyalty, subscription (invoices; needs subscription.view).
 */
class ReportTables
{
    public const REPORTS = ['daily', 'campaigns', 'items', 'qr', 'branches', 'staff', 'loyalty', 'subscription'];

    public const ADVANCED = ['branches', 'staff'];

    /** Metrics in the daily table and the branch comparison, in order. */
    public const DAILY_METRICS = [M::SCANS, M::UNIQUE_VISITORS, M::PORTAL_VISITS, M::MENU_VIEWS, M::CATEGORY_VIEWS, M::ITEM_VIEWS,
        M::OFFER_IMPRESSIONS, M::OFFER_VIEWS, M::COUPONS_CLAIMED, M::COUPONS_REDEEMED, M::COUPONS_EXPIRED, M::DISCOUNT_VALUE,
        M::CUSTOMERS_NEW, M::VISITS_RECORDED, M::VISITS_CUSTOMERS, M::PURCHASE_VALUE, M::FEEDBACK_COUNT];

    public function __construct(private readonly ReportService $reports) {}

    public static function label(string $report): string
    {
        return match ($report) {
            'daily' => __('Daily figures'),
            'campaigns' => __('Offers'),
            'items' => __('Menu items'),
            'qr' => __('QR codes'),
            'branches' => __('Branch comparison'),
            'staff' => __('Staff activity'),
            'loyalty' => __('Loyalty'),
            'subscription' => __('Subscription history'),
            default => $report,
        };
    }

    /**
     * @return array{headings: list<string>, rows: list<list<string|int|null>>}
     */
    public function build(Tenant $tenant, ReportFilters $f, string $report): array
    {
        if (! in_array($report, self::REPORTS, true)) {
            throw new ReportRejected('report', __('Unknown report.'));
        }
        if (in_array($report, self::ADVANCED, true) && ! $this->reports->advanced($tenant)) {
            throw new ReportRejected('plan', __('This report needs Advanced analytics.'));
        }

        return match ($report) {
            'daily' => $this->daily($tenant, $f),
            'campaigns' => $this->campaigns($tenant, $f),
            'items' => $this->breakdownTable($tenant, $f, M::ITEM_VIEWS, 'item', 'menu_items', __('Menu item'), __('Item views')),
            'qr' => $this->breakdownTable($tenant, $f, M::SCANS, 'qr', 'qr_codes', __('QR code'), __('Scans')),
            'branches' => $this->branches($tenant, $f),
            'staff' => $this->staff($tenant, $f),
            'loyalty' => $this->loyalty($tenant, $f),
            'subscription' => $this->subscription($tenant),
        };
    }

    /** Rows the report would have, without building it (decides between download and queue). */
    public function rowCount(Tenant $tenant, ReportFilters $f, string $report): int
    {
        return match ($report) {
            'daily' => $f->days(),
            'items', 'qr' => count($this->reports->breakdown($tenant, $f, $report === 'qr' ? M::SCANS : M::ITEM_VIEWS, $report, 1000000)),
            'campaigns' => count($this->campaignIds($tenant, $f)),
            default => count($this->build($tenant, $f, $report)['rows']),
        };
    }

    /** @return array{headings: list<string>, rows: list<list<string|int|null>>} */
    private function daily(Tenant $tenant, ReportFilters $f): array
    {
        $series = $this->reports->series($tenant, $f, self::DAILY_METRICS);
        $rows = [];
        foreach ($series as $date => $values) {
            $rows[] = array_merge([$date], array_map(fn (string $c): string => self::format($c, $values[$c]), self::DAILY_METRICS));
        }

        return ['headings' => array_merge([__('Date')], array_map(fn (string $c): string => __(M::get($c)['label']), self::DAILY_METRICS)), 'rows' => $rows];
    }

    /** @return list<int> */
    private function campaignIds(Tenant $tenant, ReportFilters $f): array
    {
        $ids = [];
        foreach ([M::COUPONS_CLAIMED, M::COUPONS_REDEEMED, M::COUPONS_EXPIRED, M::OFFER_IMPRESSIONS, M::OFFER_VIEWS] as $code) {
            foreach (array_keys($this->reports->breakdown($tenant, $f, $code, 'campaign', 1000000)) as $id) {
                $ids[(int) $id] = true;
            }
        }
        if ($f->campaignId !== null) {
            return isset($ids[$f->campaignId]) ? [$f->campaignId] : [];
        }

        return array_keys($ids);
    }

    /** @return array{headings: list<string>, rows: list<list<string|int|null>>} */
    private function campaigns(Tenant $tenant, ReportFilters $f): array
    {
        $codes = [M::OFFER_IMPRESSIONS, M::OFFER_VIEWS, M::COUPONS_CLAIMED, M::COUPONS_REDEEMED, M::COUPONS_EXPIRED, M::DISCOUNT_VALUE];
        $values = [];
        foreach ($codes as $code) {
            $values[$code] = $this->reports->breakdown($tenant, $f, $code, 'campaign', 1000000);
        }
        $ids = $this->campaignIds($tenant, $f);
        $names = DB::table('campaigns')->where('tenant_id', $tenant->id)->whereIn('id', $ids ?: [0])->pluck('name', 'id');
        $rows = [];
        foreach ($ids as $id) {
            $row = [(string) ($names[$id] ?? __('Deleted offer'))];
            foreach ($codes as $code) {
                $row[] = self::format($code, $values[$code][(string) $id] ?? '0');
            }
            $claimed = (int) ($values[M::COUPONS_CLAIMED][(string) $id] ?? 0);
            $redeemed = (int) ($values[M::COUPONS_REDEEMED][(string) $id] ?? 0);
            $row[] = $claimed > 0 ? self::percent($redeemed, $claimed) : '—';
            $rows[] = $row;
        }
        usort($rows, fn (array $a, array $b): int => (int) $b[3] <=> (int) $a[3] ?: strcmp($a[0], $b[0]));

        return ['headings' => array_merge([__('Offer')], array_map(fn (string $c): string => __(M::get($c)['label']), $codes), [__('Redeemed ÷ claimed')]), 'rows' => $rows];
    }

    /** @return array{headings: list<string>, rows: list<list<string|int|null>>} */
    private function breakdownTable(Tenant $tenant, ReportFilters $f, string $code, string $prefix, string $table, string $subject, string $valueLabel): array
    {
        $values = $this->reports->breakdown($tenant, $f, $code, $prefix, 1000000);
        $names = DB::table($table)->where('tenant_id', $tenant->id)->whereIn('id', array_map('intval', array_keys($values)) ?: [0])->pluck('name', 'id');
        $rows = [];
        foreach ($values as $id => $value) {
            $rows[] = [(string) ($names[(int) $id] ?? __('Deleted')), self::format($code, $value)];
        }

        return ['headings' => [$subject, $valueLabel], 'rows' => $rows];
    }

    /** @return array{headings: list<string>, rows: list<list<string|int|null>>} */
    private function branches(Tenant $tenant, ReportFilters $f): array
    {
        $codes = [M::SCANS, M::UNIQUE_VISITORS, M::MENU_VIEWS, M::COUPONS_REDEEMED, M::DISCOUNT_VALUE, M::VISITS_RECORDED, M::PURCHASE_VALUE, M::FEEDBACK_COUNT, M::FEEDBACK_RATING_SUM];
        $data = $this->reports->byBranch($tenant, $f, $codes);
        $branches = DB::table('branches')->where('tenant_id', $tenant->id)
            ->when($f->branchIds !== null, fn ($q) => $q->whereIn('id', $f->branchIds ?: [0]))->orderBy('name')->pluck('name', 'id');
        $rows = [];
        foreach ($branches as $id => $name) {
            $v = $data[(int) $id] ?? [];
            $row = [(string) $name];
            foreach (array_slice($codes, 0, 8) as $code) {
                $row[] = self::format($code, $v[$code] ?? '0');
            }
            $count = (int) ($v[M::FEEDBACK_COUNT] ?? 0);
            $row[] = $count > 0 ? number_format((float) ($v[M::FEEDBACK_RATING_SUM] ?? 0) / $count, 1) : '—';
            $rows[] = $row;
        }
        $headings = array_merge([__('Branch')], array_map(fn (string $c): string => __(M::get($c)['label']), array_slice($codes, 0, 8)), [__('Average rating')]);

        return ['headings' => $headings, 'rows' => $rows];
    }

    /** @return array{headings: list<string>, rows: list<list<string|int|null>>} */
    private function staff(Tenant $tenant, ReportFilters $f): array
    {
        $rows = array_map(fn (array $s): array => [$s['name'], $s['visits'], $s['vouchers'], $s['rewards'],
            $f->branchIds === null ? $s['adjustments'] : '—', $f->branchIds === null ? $s['actions'] : '—'], $this->reports->staffActivity($tenant, $f));

        return ['headings' => [__('Staff member'), __('Visits recorded'), __('Vouchers redeemed'), __('Rewards handed over'), __('Loyalty adjustments'), __('Audited actions')], 'rows' => $rows];
    }

    /** @return array{headings: list<string>, rows: list<list<string|int|null>>} */
    private function loyalty(Tenant $tenant, ReportFilters $f): array
    {
        $codes = [M::REWARDS_CLAIMED, M::REWARDS_REDEEMED, M::REWARDS_EXPIRED, M::REWARDS_VOIDED];
        $rows = [];
        foreach ($this->reports->loyalty($tenant, $f) as $unit => $figures) {
            $unitLabel = $unit === 'stamps' ? __('Stamps') : __('Points');
            foreach (['earned' => __('Earned'), 'redeemed' => __('Redeemed (spent minus refunded)'), 'expired' => __('Expired'),
                'adjusted' => __('Adjusted (net)'), 'reversed' => __('Reversed'), 'forfeited' => __('Forfeited'),
                'outstanding' => __('Outstanding at the end of the period')] as $key => $label) {
                $rows[] = [$unitLabel, $label, $figures[$key] ?? '—'];
            }
        }
        $rewards = $this->reports->totals($tenant, new ReportFilters($f->from, $f->to, null, null), $codes);
        if ($f->wholeRestaurant()) {
            foreach ($codes as $code) {
                $rows[] = [__('Rewards'), __(M::get($code)['label']), (int) $rewards[$code]];
            }
        }

        return ['headings' => [__('Unit'), __('Figure'), __('Value')], 'rows' => $rows];
    }

    /** @return array{headings: list<string>, rows: list<list<string|int|null>>} */
    private function subscription(Tenant $tenant): array
    {
        $rows = DB::table('invoices')->where('tenant_id', $tenant->id)->orderByDesc('issued_at')->orderByDesc('id')->limit(500)->get()
            ->map(fn ($i): array => [(string) $i->invoice_number, (string) $i->plan_name, (string) $i->billing_cycle,
                $i->period_starts_at ? substr((string) $i->period_starts_at, 0, 10) : '', $i->period_ends_at ? substr((string) $i->period_ends_at, 0, 10) : '',
                (string) $i->total, (string) $i->amount_paid, (string) $i->status, $i->paid_at ? substr((string) $i->paid_at, 0, 10) : ''])->all();

        return ['headings' => [__('Invoice'), __('Plan'), __('Billing cycle'), __('Period start'), __('Period end'), __('Total (TZS)'), __('Paid (TZS)'), __('Status'), __('Paid on')], 'rows' => $rows];
    }

    public static function format(string $code, string $value): string
    {
        return M::get($code)['kind'] === 'money' ? $value : (string) (int) round((float) $value);
    }

    public static function percent(int $part, int $whole): string
    {
        return $whole === 0 ? '—' : number_format($part * 100 / $whole, 1).'%';
    }
}
