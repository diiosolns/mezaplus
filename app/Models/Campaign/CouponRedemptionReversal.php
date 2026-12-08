<?php

namespace App\Models\Campaign;

use App\Models\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SRS §07.6 coupon_redemption_reversals (ADR-0018 §11): who reversed a redemption, when and why.
 *
 * @property int $redemption_id
 * @property string $reason
 * @property int|null $reversed_by
 * @property Carbon $reversed_at
 */
class CouponRedemptionReversal extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['reversed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
