<?php

namespace App\Models\Menu;

use App\Enums\Menu\OptionStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.4 modifier_options: an option that adds a fixed amount (information only; no ordering).
 *
 * @property int $id
 * @property int $modifier_group_id
 * @property string $public_id
 * @property string $name
 * @property array<string, string>|null $translations
 * @property string $additional_price
 * @property OptionStatus $status
 * @property int $sort_order
 */
class ModifierOption extends Model
{
    use BelongsToTenant, HasPublicId, HasTranslatedName;

    protected $attributes = ['translations' => null, 'additional_price' => '0.00', 'status' => 'active', 'sort_order' => 0];

    protected function casts(): array
    {
        return ['translations' => 'array', 'additional_price' => 'decimal:2', 'status' => OptionStatus::class, 'sort_order' => 'integer'];
    }
}
