<?php

namespace App\Enums\Platform;

/** platform_announcements.status (ADR-0021 §15); "scheduled" is a published announcement whose start is still ahead. */
enum AnnouncementStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Published => __('Published'),
            self::Archived => __('Archived'),
        };
    }
}
