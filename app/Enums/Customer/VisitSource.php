<?php

namespace App\Enums\Customer;

/** Who recorded a verified visit: a staff member directly, or a voucher redemption (ADR-0019 §11). */
enum VisitSource: string
{
    case Staff = 'staff';
    case Redemption = 'redemption';

    public function label(): string
    {
        return match ($this) {
            self::Staff => __('Recorded by staff'),
            self::Redemption => __('Voucher redemption'),
        };
    }
}
