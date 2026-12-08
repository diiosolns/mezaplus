<?php

namespace App\Enums\Customer;

/**
 * SRS §07.7 customers.status (ADR-0019). A blocked customer cannot sign in or claim; an erased
 * customer's personal details have been removed for good (the row stays for the records that
 * point at it).
 */
enum CustomerStatus: string
{
    case Active = 'active';
    case Blocked = 'blocked';
    case Erased = 'erased';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Blocked => __('Blocked'),
            self::Erased => __('Erased'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-green-lt',
            self::Blocked => 'bg-red-lt',
            self::Erased => 'bg-secondary-lt',
        };
    }
}
