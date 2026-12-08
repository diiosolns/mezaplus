<?php

namespace App\Enums\Loyalty;

/**
 * Reward voucher states (ADR-0020 §10–12):
 *   issued → redeemed (staff, once)
 *   issued → expired (job or on use; units refunded)
 *   issued → void (staff with a reason; units refunded; or account erased: no refund)
 *   redeemed → void (redemption reversed within 7 days; units refunded)
 */
enum ClaimStatus: string
{
    case Issued = 'issued';
    case Redeemed = 'redeemed';
    case Expired = 'expired';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Issued => __('Ready to use'),
            self::Redeemed => __('Used'),
            self::Expired => __('Expired'),
            self::Void => __('Cancelled'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Issued => 'bg-green-lt',
            self::Redeemed => 'bg-blue-lt',
            self::Expired => 'bg-secondary-lt',
            self::Void => 'bg-red-lt',
        };
    }
}
