<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.4 dietary_tags (per restaurant). Default tags (is_default) are named in English and
 * translated through lang/sw.json; a restaurant's own tags carry their other-language name
 * in `translations` (ADR-0016).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property array<string, string>|null $translations
 * @property bool $is_default
 */
class DietaryTag extends Model
{
    use BelongsToTenant, HasTranslatedName;

    protected $attributes = ['translations' => null, 'is_default' => false, 'sort_order' => 0];

    protected function casts(): array
    {
        return ['translations' => 'array', 'is_default' => 'boolean'];
    }

    public function label(?string $locale = null): string
    {
        return $this->is_default ? __($this->name, [], $locale) : $this->translatedName($locale);
    }
}
