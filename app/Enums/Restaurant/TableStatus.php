<?php

namespace App\Enums\Restaurant;

enum TableStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Inactive => __('Inactive'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-green-lt',
            self::Inactive => 'bg-secondary-lt',
        };
    }
}
