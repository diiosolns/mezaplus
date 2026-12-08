<?php

namespace App\Support\Analytics;

/**
 * The fixed list of daily metrics (ADR-0021 §1–4). Every metric has one written definition;
 * reports never invent a figure that is not listed here.
 *
 * - kind: count (whole numbers), money (TZS, verified amounts only), units (loyalty points or
 *   stamps; dimension `points`/`stamps`), rating (sum of ratings; the average is
 *   rating_sum ÷ count).
 * - additive: whether branch rows add up to the restaurant total. Distinct counts (unique
 *   visitors, distinct customers) are not additive; their restaurant total is computed directly.
 * - dimensions: optional breakdown stored besides the total ('' dimension), e.g. per QR code.
 * - snapshot: a value at the end of the day (outstanding units), not a sum over the day.
 */
final class MetricCatalog
{
    public const SCANS = 'qr.scans';

    public const UNIQUE_VISITORS = 'visitors.unique';

    public const PORTAL_VISITS = 'portal.visits';

    public const MENU_VIEWS = 'menu.views';

    public const CATEGORY_VIEWS = 'category.views';

    public const ITEM_VIEWS = 'item.views';

    public const OFFER_IMPRESSIONS = 'offer.impressions';

    public const OFFER_VIEWS = 'offer.views';

    public const COUPONS_CLAIMED = 'coupons.claimed';

    public const COUPONS_REDEEMED = 'coupons.redeemed';

    public const COUPONS_EXPIRED = 'coupons.expired';

    public const DISCOUNT_VALUE = 'discount.value';

    public const CUSTOMERS_NEW = 'customers.new';

    public const VISITS_RECORDED = 'visits.recorded';

    public const VISITS_CUSTOMERS = 'visits.customers';

    public const PURCHASE_VALUE = 'purchase.verified';

    public const LOYALTY_EARNED = 'loyalty.earned';

    public const LOYALTY_CLAIMED = 'loyalty.claimed';

    public const LOYALTY_REFUNDED = 'loyalty.refunded';

    public const LOYALTY_EXPIRED = 'loyalty.expired';

    public const LOYALTY_ADJUSTED_IN = 'loyalty.adjusted_in';

    public const LOYALTY_ADJUSTED_OUT = 'loyalty.adjusted_out';

    public const LOYALTY_REVERSED = 'loyalty.reversed';

    public const LOYALTY_FORFEITED = 'loyalty.forfeited';

    public const LOYALTY_OUTSTANDING = 'loyalty.outstanding';

    public const REWARDS_CLAIMED = 'rewards.claimed';

    public const REWARDS_REDEEMED = 'rewards.redeemed';

    public const REWARDS_EXPIRED = 'rewards.expired';

    public const REWARDS_VOIDED = 'rewards.voided';

    public const FEEDBACK_COUNT = 'feedback.count';

    public const FEEDBACK_RATING_SUM = 'feedback.rating_sum';

    /**
     * @return array<string, array{kind: string, additive: bool, snapshot?: bool, dimension?: string, label: string, definition: string}>
     */
    public static function all(): array
    {
        return [
            self::SCANS => ['kind' => 'count', 'additive' => true, 'dimension' => 'qr', 'label' => 'QR scans',
                'definition' => 'Scans of your QR codes (bots excluded). A scan is not a visit.'],
            self::UNIQUE_VISITORS => ['kind' => 'count', 'additive' => false, 'label' => 'Unique visitors',
                'definition' => 'Different browsers that opened your pages that day (browsers that ask not to be tracked are not counted).'],
            self::PORTAL_VISITS => ['kind' => 'count', 'additive' => true, 'label' => 'Portal sessions',
                'definition' => 'Browsing sessions on your pages; a session ends after 30 minutes without activity. Not a verified visit.'],
            self::MENU_VIEWS => ['kind' => 'count', 'additive' => true, 'dimension' => 'menu', 'label' => 'Menu views',
                'definition' => 'Times a menu was opened.'],
            self::CATEGORY_VIEWS => ['kind' => 'count', 'additive' => true, 'dimension' => 'category', 'label' => 'Category views',
                'definition' => 'Taps on a menu category (counted since Phase 11).'],
            self::ITEM_VIEWS => ['kind' => 'count', 'additive' => true, 'dimension' => 'item', 'label' => 'Item views',
                'definition' => 'Times an item\'s details were opened.'],
            self::OFFER_IMPRESSIONS => ['kind' => 'count', 'additive' => true, 'dimension' => 'campaign', 'label' => 'Offer impressions',
                'definition' => 'Times an offer was shown in a list or banner (counted since Phase 11).'],
            self::OFFER_VIEWS => ['kind' => 'count', 'additive' => true, 'dimension' => 'campaign', 'label' => 'Offer views',
                'definition' => 'Times an offer\'s own page was opened.'],
            self::COUPONS_CLAIMED => ['kind' => 'count', 'additive' => true, 'dimension' => 'campaign', 'label' => 'Vouchers claimed',
                'definition' => 'Vouchers issued that day.'],
            self::COUPONS_REDEEMED => ['kind' => 'count', 'additive' => true, 'dimension' => 'campaign', 'label' => 'Vouchers redeemed',
                'definition' => 'Vouchers used at the till that day, without reversed redemptions.'],
            self::COUPONS_EXPIRED => ['kind' => 'count', 'additive' => true, 'dimension' => 'campaign', 'label' => 'Vouchers expired',
                'definition' => 'Unused vouchers that expired that day.'],
            self::DISCOUNT_VALUE => ['kind' => 'money', 'additive' => true, 'dimension' => 'campaign', 'label' => 'Discounts given',
                'definition' => 'Voucher discounts recorded at the till (reversed redemptions excluded).'],
            self::CUSTOMERS_NEW => ['kind' => 'count', 'additive' => true, 'label' => 'New verified customers',
                'definition' => 'Customers who confirmed a phone or email for the first time.'],
            self::VISITS_RECORDED => ['kind' => 'count', 'additive' => true, 'label' => 'Verified visits',
                'definition' => 'Visits recorded by staff with a receipt (reversed visits excluded). Scans are never visits.'],
            self::VISITS_CUSTOMERS => ['kind' => 'count', 'additive' => false, 'label' => 'Customers with a verified visit',
                'definition' => 'Different customers with at least one verified visit that day.'],
            self::PURCHASE_VALUE => ['kind' => 'money', 'additive' => true, 'label' => 'Verified purchase value',
                'definition' => 'Purchase amounts staff entered for verified visits (each receipt once). Not your total sales.'],
            self::LOYALTY_EARNED => ['kind' => 'units', 'additive' => true, 'dimension' => 'unit', 'label' => 'Units earned',
                'definition' => 'Points or stamps earned, bonuses included.'],
            self::LOYALTY_CLAIMED => ['kind' => 'units', 'additive' => true, 'dimension' => 'unit', 'label' => 'Units spent on rewards',
                'definition' => 'Points or stamps taken by reward claims.'],
            self::LOYALTY_REFUNDED => ['kind' => 'units', 'additive' => true, 'dimension' => 'unit', 'label' => 'Units refunded',
                'definition' => 'Points or stamps given back for cancelled, expired or reversed rewards. Redeemed = spent − refunded.'],
            self::LOYALTY_EXPIRED => ['kind' => 'units', 'additive' => true, 'dimension' => 'unit', 'label' => 'Units expired',
                'definition' => 'Unused points or stamps that expired.'],
            self::LOYALTY_ADJUSTED_IN => ['kind' => 'units', 'additive' => true, 'dimension' => 'unit', 'label' => 'Units added by staff',
                'definition' => 'Manual credit adjustments.'],
            self::LOYALTY_ADJUSTED_OUT => ['kind' => 'units', 'additive' => true, 'dimension' => 'unit', 'label' => 'Units removed by staff',
                'definition' => 'Manual debit adjustments.'],
            self::LOYALTY_REVERSED => ['kind' => 'units', 'additive' => true, 'dimension' => 'unit', 'label' => 'Units reversed',
                'definition' => 'Earnings taken back when a visit was reversed.'],
            self::LOYALTY_FORFEITED => ['kind' => 'units', 'additive' => true, 'dimension' => 'unit', 'label' => 'Units forfeited',
                'definition' => 'Units removed when a customer deleted their data.'],
            self::LOYALTY_OUTSTANDING => ['kind' => 'units', 'additive' => true, 'snapshot' => true, 'dimension' => 'unit', 'label' => 'Units outstanding',
                'definition' => 'Unspent points or stamps of all members at the end of the day (restaurant-wide only).'],
            self::REWARDS_CLAIMED => ['kind' => 'count', 'additive' => true, 'dimension' => 'reward', 'label' => 'Rewards claimed',
                'definition' => 'Reward vouchers issued.'],
            self::REWARDS_REDEEMED => ['kind' => 'count', 'additive' => true, 'dimension' => 'reward', 'label' => 'Rewards fulfilled',
                'definition' => 'Reward vouchers redeemed at the till (reversed redemptions excluded).'],
            self::REWARDS_EXPIRED => ['kind' => 'count', 'additive' => true, 'dimension' => 'reward', 'label' => 'Rewards expired',
                'definition' => 'Reward vouchers that expired unused.'],
            self::REWARDS_VOIDED => ['kind' => 'count', 'additive' => true, 'dimension' => 'reward', 'label' => 'Rewards cancelled',
                'definition' => 'Reward vouchers cancelled by staff (including reversed redemptions).'],
            self::FEEDBACK_COUNT => ['kind' => 'count', 'additive' => true, 'label' => 'Feedback received',
                'definition' => 'Feedback submitted (hidden spam excluded).'],
            self::FEEDBACK_RATING_SUM => ['kind' => 'rating', 'additive' => true, 'label' => 'Sum of ratings',
                'definition' => 'Used for the average rating: sum ÷ feedback received.'],
        ];
    }

    /** @return array{kind: string, additive: bool, snapshot?: bool, dimension?: string, label: string, definition: string} */
    public static function get(string $code): array
    {
        return self::all()[$code] ?? throw new \InvalidArgumentException("Unknown metric {$code}");
    }

    public static function exists(string $code): bool
    {
        return isset(self::all()[$code]);
    }
}
