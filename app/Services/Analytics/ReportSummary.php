<?php

namespace App\Services\Analytics;

use App\DTOs\Analytics\ReportFilters;
use App\Models\Tenancy\Tenant;
use App\Support\Analytics\MetricCatalog as M;

/**
 * The headline figures of the dashboard and the reports page (ADR-0021 §1–4, §22). Every rate
 * carries its numerator and denominator; money is only verified purchase value and discounts
 * given (never "revenue"); scans and portal sessions are never shown as visits.
 */
class ReportSummary
{
    public function __construct(private readonly ReportService $reports) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Tenant $tenant, ReportFilters $f): array
    {
        $codes = [M::SCANS, M::UNIQUE_VISITORS, M::PORTAL_VISITS, M::MENU_VIEWS, M::CATEGORY_VIEWS, M::ITEM_VIEWS,
            M::CUSTOMERS_NEW, M::VISITS_RECORDED, M::PURCHASE_VALUE, M::FEEDBACK_COUNT, M::FEEDBACK_RATING_SUM];
        $offerCodes = [M::OFFER_IMPRESSIONS, M::OFFER_VIEWS, M::COUPONS_CLAIMED, M::COUPONS_REDEEMED, M::COUPONS_EXPIRED, M::DISCOUNT_VALUE];
        $t = $this->reports->totals($tenant, $f, $codes);
        $o = $this->reports->totals($tenant, $f, $offerCodes, $f->campaignId !== null ? 'campaign:'.$f->campaignId : '');
        $int = fn (array $a, string $c): int => (int) round((float) $a[$c]);

        $unique = $this->reports->uniqueVisitors($tenant, $f);
        $repeat = $this->reports->repeatCustomers($tenant, $f);
        $feedback = $int($t, M::FEEDBACK_COUNT);

        return [
            'scans' => $int($t, M::SCANS),
            'unique' => $unique,
            'visitorDays' => $int($t, M::UNIQUE_VISITORS),
            'sessions' => $int($t, M::PORTAL_VISITS),
            'menuViews' => $int($t, M::MENU_VIEWS),
            'categoryViews' => $int($t, M::CATEGORY_VIEWS),
            'itemViews' => $int($t, M::ITEM_VIEWS),
            'newCustomers' => $int($t, M::CUSTOMERS_NEW),
            'visits' => $int($t, M::VISITS_RECORDED),
            'purchase' => $t[M::PURCHASE_VALUE],
            'repeat' => $repeat,
            'feedback' => $feedback,
            'rating' => $feedback > 0 ? round((float) $t[M::FEEDBACK_RATING_SUM] / $feedback, 1) : null,
            'impressions' => $int($o, M::OFFER_IMPRESSIONS),
            'offerViews' => $int($o, M::OFFER_VIEWS),
            'claimed' => $int($o, M::COUPONS_CLAIMED),
            'redeemed' => $int($o, M::COUPONS_REDEEMED),
            'expired' => $int($o, M::COUPONS_EXPIRED),
            'discounts' => $o[M::DISCOUNT_VALUE],
            'series' => $this->reports->series($tenant, $f, [M::SCANS, M::VISITS_RECORDED]),
            'updatedAt' => $this->reports->updatedAt($tenant, $f),
        ];
    }
}
