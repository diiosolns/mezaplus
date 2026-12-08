<?php

namespace App\Enums\Platform;

/** platform_announcements.audience (ADR-0021 §15). */
enum AnnouncementAudience: string
{
    case All = 'all';
    case Owners = 'owners';
    case Plans = 'plans';

    public function label(): string
    {
        return match ($this) {
            self::All => __('Everyone in every restaurant'),
            self::Owners => __('Restaurant owners only'),
            self::Plans => __('Restaurants on chosen plans'),
        };
    }
}
