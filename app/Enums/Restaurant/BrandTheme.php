<?php

namespace App\Enums\Restaurant;

/** Public menu colour scheme (ADR-0015 allowlist). */
enum BrandTheme: string
{
    case Auto = 'auto';
    case Light = 'light';
    case Dark = 'dark';

    public function label(): string
    {
        return match ($this) {
            self::Auto => __('Automatic (follows the phone)'),
            self::Light => __('Light'),
            self::Dark => __('Dark'),
        };
    }
}
