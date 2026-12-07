<?php

namespace App\Enums\Menu;

/** SRS §07.4 menu_items.status (ADR-0016). Archived items do not count against the plan limit. */
enum MenuItemStatus: string
{
    case Active = 'active';
    case Hidden = 'hidden';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Hidden => __('Hidden'),
            self::Archived => __('Archived'),
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-green-lt',
            self::Hidden => 'bg-yellow-lt',
            self::Archived => 'bg-secondary-lt',
        };
    }

    public function countsAgainstLimit(): bool
    {
        return $this !== self::Archived;
    }
}
