<?php

namespace App\Enums\Billing;

enum InvoiceStatus: string
{
    case Issued = 'issued';
    case Paid = 'paid';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Issued => __('Unpaid'),
            self::Paid => __('Paid'),
            self::Void => __('Void'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Issued => 'bg-yellow-lt',
            self::Paid => 'bg-green-lt',
            self::Void => 'bg-secondary-lt',
        };
    }
}
