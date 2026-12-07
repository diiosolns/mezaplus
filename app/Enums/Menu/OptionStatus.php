<?php

namespace App\Enums\Menu;

/** Status of variants, modifier groups and modifier options. */
enum OptionStatus: string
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
}
