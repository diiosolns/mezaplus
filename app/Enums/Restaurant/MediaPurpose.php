<?php

namespace App\Enums\Restaurant;

/**
 * What an uploaded image is for; each purpose has its own size rules (config/media.php).
 * Phase 06 adds menu item and category images (ADR-0016).
 */
enum MediaPurpose: string
{
    case Logo = 'logo';
    case Cover = 'cover';
    case MenuItem = 'menu_item';
    case Category = 'category';

    public function label(): string
    {
        return match ($this) {
            self::Logo => __('Logo'),
            self::Cover => __('Cover image'),
            self::MenuItem => __('Item photo'),
            self::Category => __('Category image'),
        };
    }
}
