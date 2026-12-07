<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** SRS §07.4 menu_item_translations. */
class MenuItemTranslation extends Model
{
    use BelongsToTenant;

    protected $attributes = ['description' => null];
}
