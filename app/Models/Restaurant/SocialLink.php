<?php

namespace App\Models\Restaurant;

use App\Enums\Restaurant\SocialPlatform;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.3 restaurant_social_links (one link per platform).
 *
 * @property SocialPlatform $platform
 * @property string $url
 * @property int $sort_order
 */
class SocialLink extends Model
{
    use BelongsToTenant;

    protected $table = 'restaurant_social_links';

    protected function casts(): array
    {
        return ['platform' => SocialPlatform::class, 'sort_order' => 'integer'];
    }
}
