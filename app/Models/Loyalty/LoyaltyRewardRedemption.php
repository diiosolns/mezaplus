<?php

namespace App\Models\Loyalty;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * SRS §07.7 loyalty_reward_redemptions: staff used a reward voucher (once per claim).
 *
 * @property int $id
 * @property string $public_id
 * @property int $claim_id
 * @property int $branch_id
 * @property int|null $redeemed_by
 * @property string $receipt_reference
 * @property string $receipt_key
 * @property string|null $purchase_amount
 * @property string $idempotency_key
 * @property Carbon $redeemed_at
 * @property Carbon|null $reversed_at
 * @property int|null $reversed_by
 * @property string|null $reversal_reason
 */
class LoyaltyRewardRedemption extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $hidden = ['idempotency_key', 'receipt_key'];

    protected function casts(): array
    {
        return [
            'purchase_amount' => 'decimal:2',
            'redeemed_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<LoyaltyRewardClaim, $this> */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(LoyaltyRewardClaim::class, 'claim_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function redeemer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'redeemed_by');
    }
}
