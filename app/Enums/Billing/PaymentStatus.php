<?php

namespace App\Enums\Billing;

enum PaymentStatus: string
{
    /** Payment notice sent by the restaurant, awaiting platform verification. */
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Awaiting confirmation'),
            self::Confirmed => __('Confirmed'),
            self::Rejected => __('Rejected'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'bg-blue-lt',
            self::Confirmed => 'bg-green-lt',
            self::Rejected => 'bg-red-lt',
        };
    }
}
