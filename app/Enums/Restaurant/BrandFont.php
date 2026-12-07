<?php

namespace App\Enums\Restaurant;

/**
 * Public menu font (ADR-0015 allowlist; advanced branding). System font stacks only: no
 * web fonts are downloaded from third parties.
 */
enum BrandFont: string
{
    case System = 'system';
    case Serif = 'serif';
    case Rounded = 'rounded';
    case Condensed = 'condensed';

    public function label(): string
    {
        return match ($this) {
            self::System => __('Default'),
            self::Serif => __('Classic serif'),
            self::Rounded => __('Rounded'),
            self::Condensed => __('Condensed'),
        };
    }

    /** CSS font-family value; constants only, never user input. */
    public function stack(): string
    {
        return match ($this) {
            self::System => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
            self::Serif => 'Georgia, Cambria, "Times New Roman", Times, serif',
            self::Rounded => 'ui-rounded, "SF Pro Rounded", "Arial Rounded MT Bold", "Nunito", system-ui, sans-serif',
            self::Condensed => '"Roboto Condensed", "Arial Narrow", "Helvetica Neue Condensed", system-ui, sans-serif',
        };
    }
}
