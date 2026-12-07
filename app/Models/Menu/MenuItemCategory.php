<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** SRS §07.4 menu_item_categories: places a reusable item in a category (and so in its menu). */
class MenuItemCategory extends Model
{
    use BelongsToTenant;

    protected $attributes = ['sort_order' => 0];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }
}
