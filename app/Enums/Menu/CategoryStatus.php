<?php

namespace App\Enums\Menu;

/** SRS §07.4 menu_categories.status: hidden categories (and their subcategories) are not shown. */
enum CategoryStatus: string
{
    case Active = 'active';
    case Hidden = 'hidden';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Visible'),
            self::Hidden => __('Hidden'),
        };
    }
}
