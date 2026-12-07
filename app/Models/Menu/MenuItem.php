<?php

namespace App\Models\Menu;

use App\Enums\Menu\MenuItemStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SRS §07.4 menu_items: reusable items owned by the restaurant and placed in one or more
 * menus through categories (ADR-0016). Non-archived items count against menu_items.limit;
 * changes go through MenuItemService.
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string $base_price
 * @property string $currency
 * @property int|null $preparation_minutes
 * @property bool $is_featured
 * @property MenuItemStatus $status
 */
class MenuItem extends Model
{
    use BelongsToTenant, HasPublicId;

    public const MAX_IMAGES = 4;

    protected $attributes = [
        'description' => null,
        'preparation_minutes' => null,
        'is_featured' => false,
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'preparation_minutes' => 'integer',
            'is_featured' => 'boolean',
            'status' => MenuItemStatus::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return HasMany<MenuItemTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(MenuItemTranslation::class);
    }

    /** @return BelongsToMany<MenuCategory, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(MenuCategory::class, 'menu_item_categories', 'menu_item_id', 'category_id')->withPivot('sort_order');
    }

    /** @return HasMany<MenuItemVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(MenuItemVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<MenuItemImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(MenuItemImage::class)->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<MenuItemBranch, $this> */
    public function branchOverrides(): HasMany
    {
        return $this->hasMany(MenuItemBranch::class);
    }

    /** @return BelongsToMany<ModifierGroup, $this> */
    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class, 'menu_item_modifier_groups')->withPivot('sort_order')->orderByPivot('sort_order');
    }

    /** @return BelongsToMany<DietaryTag, $this> */
    public function dietaryTags(): BelongsToMany
    {
        return $this->belongsToMany(DietaryTag::class, 'menu_item_dietary_tags')->orderBy('sort_order')->orderBy('dietary_tags.id');
    }

    /** @return BelongsToMany<Allergen, $this> */
    public function allergens(): BelongsToMany
    {
        return $this->belongsToMany(Allergen::class, 'menu_item_allergens')->orderBy('sort_order');
    }
}
