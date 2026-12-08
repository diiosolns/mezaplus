<?php

namespace App\Enums\Customer;

/** SRS §07.7 customer_visits.status (ADR-0019 §11). */
enum CustomerVisitStatus: string
{
    case Recorded = 'recorded';
    case Reversed = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::Recorded => __('Recorded'),
            self::Reversed => __('Reversed'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Recorded => 'bg-green-lt',
            self::Reversed => 'bg-red-lt',
        };
    }
}
