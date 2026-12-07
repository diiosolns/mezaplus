<?php

namespace App\Models\Restaurant;

use App\Enums\Restaurant\TableStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.3 restaurant_tables. Unique table number per branch (case-insensitive).
 *
 * @property int $id
 * @property int $branch_id
 * @property string $public_id
 * @property string $table_number
 * @property string|null $name
 * @property int|null $capacity
 * @property TableStatus $status
 */
class RestaurantTable extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $attributes = [
        'name' => null,
        'capacity' => null,
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return ['status' => TableStatus::class, 'capacity' => 'integer'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
