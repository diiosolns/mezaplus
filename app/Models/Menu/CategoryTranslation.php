<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** SRS §07.4 category_translations. */
class CategoryTranslation extends Model
{
    use BelongsToTenant;

    protected $attributes = ['description' => null];
}
