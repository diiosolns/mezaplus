<?php

namespace App\Models\Menu;

use App\Enums\Menu\OptionStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SRS §07.4 modifier_groups: reusable across items (e.g. "Extras", "Choose a sauce").
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property array<string, string>|null $translations
 * @property int $min_selection
 * @property int $max_selection
 * @property OptionStatus $status
 */
class ModifierGroup extends Model
{
    use BelongsToTenant, HasPublicId, HasTranslatedName;

    protected $attributes = ['translations' => null, 'min_selection' => 0, 'max_selection' => 1, 'status' => 'active'];

    protected function casts(): array
    {
        return ['translations' => 'array', 'min_selection' => 'integer', 'max_selection' => 'integer', 'status' => OptionStatus::class];
    }

    /** @return HasMany<ModifierOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(ModifierOption::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return BelongsToMany<MenuItem, $this> */
    public function items(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class, 'menu_item_modifier_groups');
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
