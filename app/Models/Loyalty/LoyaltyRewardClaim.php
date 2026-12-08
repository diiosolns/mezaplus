<?php

namespace App\Models\Loyalty;

use App\Enums\Loyalty\ClaimStatus;
use App\Enums\Loyalty\UnitType;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * SRS §07.7 loyalty_reward_claims: a reward voucher (ADR-0020 §10–12). The code is kept only as
 * an HMAC, its last four characters and an encrypted copy for the member's page.
 *
 * @property int $id
 * @property string $public_id
 * @property int $account_id
 * @property int $reward_id
 * @property string $code_hash
 * @property string $code_suffix
 * @property string $code_ciphertext
 * @property UnitType $unit_type
 * @property int $units_spent
 * @property ClaimStatus $status
 * @property int $claim_transaction_id
 * @property int|null $refund_transaction_id
 * @property string $idempotency_key
 * @property Carbon $claimed_at
 * @property Carbon $expires_at
 * @property Carbon|null $redeemed_at
 * @property Carbon|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 */
class LoyaltyRewardClaim extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'issued'];

    protected $hidden = ['code_hash', 'code_ciphertext', 'idempotency_key'];

    protected function casts(): array
    {
        return [
            'status' => ClaimStatus::class,
            'unit_type' => UnitType::class,
            'units_spent' => 'integer',
            'claimed_at' => 'datetime',
            'expires_at' => 'datetime',
            'redeemed_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function isUsable(): bool
    {
        return $this->status === ClaimStatus::Issued && $this->expires_at->isFuture();
    }

    public function plainCode(): string
    {
        return decrypt($this->code_ciphertext);
    }

    /** @return BelongsTo<LoyaltyAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LoyaltyAccount::class, 'account_id');
    }

    /** @return BelongsTo<LoyaltyReward, $this> */
    public function reward(): BelongsTo
    {
        return $this->belongsTo(LoyaltyReward::class, 'reward_id');
    }

    /** @return HasOne<LoyaltyRewardRedemption, $this> */
    public function redemption(): HasOne
    {
        return $this->hasOne(LoyaltyRewardRedemption::class, 'claim_id');
    }
}
