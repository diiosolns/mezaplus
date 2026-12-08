<?php

namespace App\Models\Loyalty;

use App\Enums\Loyalty\UnitType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * SRS §07.7 loyalty_point_lots: one per credit, with its own expiry (ADR-0020 §7–8).
 * remaining_points only moves through allocations; an expired lot keeps remaining 0.
 *
 * @property int $id
 * @property int $account_id
 * @property int $earning_transaction_id
 * @property UnitType $unit_type
 * @property int $original_points
 * @property int $remaining_points
 * @property Carbon|null $expires_at
 * @property Carbon|null $expired_at
 */
class LoyaltyPointLot extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'unit_type' => UnitType::class,
            'original_points' => 'integer',
            'remaining_points' => 'integer',
            'expires_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    /** Units can still be spent or returned to this lot at the moment. */
    public function isOpen(?Carbon $at = null): bool
    {
        $at ??= now();

        return $this->expired_at === null && ($this->expires_at === null || $this->expires_at->gt($at));
    }
}
