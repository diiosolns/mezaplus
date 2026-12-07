<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.4 variant_branch_prices: branch price for a size (replaces the size price) and
 * availability. price is null when only availability is overridden.
 *
 * @property int $variant_id
 * @property int $branch_id
 * @property string|null $price
 * @property bool $is_available
 */
class VariantBranchPrice extends Model
{
    use BelongsToTenant;

    protected $attributes = ['price' => null, 'is_available' => true];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_available' => 'boolean'];
    }
}
