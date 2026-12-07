<?php

namespace App\Enums\Restaurant;

/** Public menu layout (ADR-0015 allowlist; advanced branding). */
enum BrandLayout: string
{
    case List = 'list';
    case Grid = 'grid';
    case Compact = 'compact';

    public function label(): string
    {
        return match ($this) {
            self::List => __('List with photos'),
            self::Grid => __('Photo grid'),
            self::Compact => __('Compact list'),
        };
    }
}
