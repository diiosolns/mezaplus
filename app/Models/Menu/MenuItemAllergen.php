<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** SRS §07.4 menu_item_allergens (allergen_id references the shared allergens list). */
class MenuItemAllergen extends Model
{
    use BelongsToTenant;
}
