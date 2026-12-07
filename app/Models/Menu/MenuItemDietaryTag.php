<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** SRS §07.4 menu_item_dietary_tags. */
class MenuItemDietaryTag extends Model
{
    use BelongsToTenant;
}
