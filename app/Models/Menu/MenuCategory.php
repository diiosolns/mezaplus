<?php

namespace App\Models\Menu;

use App\Enums\Menu\CategoryStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Media\MediaAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SRS §07.4 menu_categories: categories and subcategories (two levels) of one menu. The
 * parent must be in the same menu (composite FK); cycles and depth are checked by
 * MenuCategoryService (ADR-0016).
 *
 * @property int $id
 * @property int $menu_id
 * @property int|null $parent_id
 * @property string $public_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property int|null $image_id
 * @property int $sort_order
 * @property CategoryStatus $status
 */
class MenuCategory extends Model
{
    use BelongsToTenant, HasPublicId;

    public const MAX_DEPTH = 2;

    protected $attributes = [
        'parent_id' => null,
        'description' => null,
        'image_id' => null,
        'sort_order' => 0,
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return ['status' => CategoryStatus::class, 'sort_order' => 'integer', 'parent_id' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<Menu, $this> */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    /** @return BelongsTo<MenuCategory, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'parent_id');
    }

    /** @return HasMany<MenuCategory, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(MenuCategory::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<CategoryTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(CategoryTranslation::class, 'category_id');
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'image_id');
    }

    /** @return BelongsToMany<MenuItem, $this> */
    public function items(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class, 'menu_item_categories', 'category_id', 'menu_item_id')
            ->withPivot('sort_order')->orderByPivot('sort_order')->orderBy('menu_items.id');
    }
}
