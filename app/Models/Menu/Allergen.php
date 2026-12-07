<?php

namespace App\Models\Menu;

use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.4 allergens: one shared list for every restaurant (not tenant-owned), seeded by
 * MenuReferenceSeeder. Names are English; Swahili comes from lang/sw.json.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 */
class Allergen extends Model
{
    public function label(): string
    {
        return __($this->name);
    }
}
