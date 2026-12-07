<?php

namespace App\Models\Restaurant;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Media\MediaAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.3 restaurant_profiles (one per restaurant). Logo and cover reference media_assets
 * (ADR-0015).
 *
 * @property int $id
 * @property string $display_name
 * @property string|null $description
 * @property int|null $logo_media_id
 * @property int|null $cover_media_id
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $website
 */
class RestaurantProfile extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'description' => null,
        'logo_media_id' => null,
        'cover_media_id' => null,
        'phone' => null,
        'email' => null,
        'website' => null,
    ];

    /** @return BelongsTo<MediaAsset, $this> */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'logo_media_id');
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function cover(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'cover_media_id');
    }
}
