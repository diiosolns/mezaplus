<?php

namespace App\Models\Restaurant;

use App\Enums\Restaurant\BrandFont;
use App\Enums\Restaurant\BrandLayout;
use App\Enums\Restaurant\BrandTheme;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.3 restaurant_branding (one per restaurant). Values are allowlisted (ADR-0015).
 *
 * @property string $primary_color
 * @property string|null $secondary_color
 * @property BrandTheme $theme
 * @property BrandLayout $layout
 * @property BrandFont $font
 */
class RestaurantBranding extends Model
{
    use BelongsToTenant;

    public const DEFAULT_PRIMARY = '#206bc4';

    protected $table = 'restaurant_branding';

    protected $attributes = [
        'primary_color' => self::DEFAULT_PRIMARY,
        'secondary_color' => null,
        'theme' => 'auto',
        'layout' => 'list',
        'font' => 'system',
    ];

    protected function casts(): array
    {
        return [
            'theme' => BrandTheme::class,
            'layout' => BrandLayout::class,
            'font' => BrandFont::class,
        ];
    }
}
