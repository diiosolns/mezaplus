<?php

namespace App\Models\Loyalty;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * SRS §07.7 loyalty_point_allocations: how much of a lot a transaction took (negative) or gave
 * back (positive). Insert-only, like the ledger.
 *
 * @property int $id
 * @property int $transaction_id
 * @property int $point_lot_id
 * @property int $points
 */
class LoyaltyPointAllocation extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Loyalty allocations are immutable.'));
        static::deleting(fn () => throw new LogicException('Loyalty allocations are immutable.'));
    }

    protected function casts(): array
    {
        return ['points' => 'integer'];
    }
}
