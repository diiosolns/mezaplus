<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Media\MediaAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.4 menu_item_images (up to 4 per item, one primary).
 *
 * @property int $menu_item_id
 * @property int $media_id
 * @property int $sort_order
 * @property bool $is_primary
 */
class MenuItemImage extends Model
{
    use BelongsToTenant;

    protected $attributes = ['sort_order' => 0, 'is_primary' => false];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_primary' => 'boolean'];
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function media(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_id');
    }
}
