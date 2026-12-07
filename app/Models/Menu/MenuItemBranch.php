<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.4 menu_item_branches: branch price (replaces the base price) and availability.
 *
 * @property int $menu_item_id
 * @property int $branch_id
 * @property string|null $price_override
 * @property bool $is_available
 */
class MenuItemBranch extends Model
{
    use BelongsToTenant;

    protected $attributes = ['price_override' => null, 'is_available' => true];

    protected function casts(): array
    {
        return ['price_override' => 'decimal:2', 'is_available' => 'boolean'];
    }
}
