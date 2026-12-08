<?php

namespace App\Enums\Campaign;

/**
 * SRS §07.6 coupons.status (ADR-0018 §9–12). A claimed coupon is provisional; it becomes
 * redeemed only when an authorised cashier confirms the purchase. A reversed redemption
 * voids the coupon (it cannot be used again).
 */
enum CouponStatus: string
{
    case Claimed = 'claimed';
    case Redeemed = 'redeemed';
    case Expired = 'expired';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Claimed => __('Ready to use'),
            self::Redeemed => __('Used'),
            self::Expired => __('Expired'),
            self::Void => __('Cancelled'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Claimed => 'bg-green-lt',
            self::Redeemed => 'bg-blue-lt',
            self::Expired => 'bg-secondary-lt',
            self::Void => 'bg-red-lt',
        };
    }
}
