<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** SRS §07.4 menu_translations: the menu's name and description in another language. */
class MenuTranslation extends Model
{
    use BelongsToTenant;

    protected $attributes = ['description' => null];
}
