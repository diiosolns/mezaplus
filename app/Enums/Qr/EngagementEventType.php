<?php

namespace App\Enums\Qr;

/**
 * SRS §07.5 engagement_events.event_type (ADR-0017). A scan is recorded in qr_scan_events
 * and also as a qr_scan engagement event; a visit starts with a new visitor or after 30
 * minutes without activity. Search words are never recorded. Phase 08 adds offer views,
 * coupon claims and redemptions; Phase 10 loyalty earnings and reward claims and redemptions;
 * Phase 11 category views (a tap on a category) and offer impressions (an offer shown in a list).
 */
enum EngagementEventType: string
{
    case QrScan = 'qr_scan';
    case Visit = 'visit';
    case MenuView = 'menu_view';
    case ItemView = 'item_view';
    // Phase 08 (ADR-0018 §18)
    case OfferView = 'offer_view';
    case CouponClaim = 'coupon_claim';
    case CouponRedeem = 'coupon_redeem';
    // Phase 10 (ADR-0020)
    case LoyaltyEarn = 'loyalty_earn';
    case RewardClaim = 'reward_claim';
    case RewardRedeem = 'reward_redeem';
    // Phase 11 (ADR-0021 §1)
    case CategoryView = 'category_view';
    case OfferImpression = 'offer_impression';
}
