<?php

namespace App\Models\Menu;

use App\Enums\Menu\OptionStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SRS §07.4 menu_item_variants (sizes/portions). The variant price replaces the item's base
 * price; a branch price in variant_branch_prices replaces the variant price (ADR-0016).
 *
 * @property int $id
 * @property int $menu_item_id
 * @property string $public_id
 * @property string $name
 * @property array<string, string>|null $translations
 * @property string $price
 * @property OptionStatus $status
 * @property int $sort_order
 */
class MenuItemVariant extends Model
{
    use BelongsToTenant, HasPublicId, HasTranslatedName;

    protected $attributes = ['translations' => null, 'status' => 'active', 'sort_order' => 0];

    protected function casts(): array
    {
        return ['translations' => 'array', 'price' => 'decimal:2', 'status' => OptionStatus::class, 'sort_order' => 'integer'];
    }

    /** @return HasMany<VariantBranchPrice, $this> */
    public function branchPrices(): HasMany
    {
        return $this->hasMany(VariantBranchPrice::class, 'variant_id');
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
