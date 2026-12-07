<?php

namespace App\Enums\Restaurant;

/**
 * What an uploaded image is for; each purpose has its own size rules (config/media.php).
 * Phase 06 adds menu item and category images.
 */
enum MediaPurpose: string
{
    case Logo = 'logo';
    case Cover = 'cover';

    public function label(): string
    {
        return match ($this) {
            self::Logo => __('Logo'),
            self::Cover => __('Cover image'),
        };
    }
}
