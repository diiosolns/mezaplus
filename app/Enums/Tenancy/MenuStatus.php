<?php

namespace App\Enums\Tenancy;

/** SRS §07.4 menus.status (ADR-0016): draft → published → archived; archived can be restored as draft. */
enum MenuStatus: string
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

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'bg-yellow-lt',
            self::Published => 'bg-green-lt',
            self::Archived => 'bg-secondary-lt',
        };
    }
}
