<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** SRS §07.4 menu_item_modifier_groups. */
class MenuItemModifierGroup extends Model
{
    use BelongsToTenant;

    protected $attributes = ['sort_order' => 0];
}
