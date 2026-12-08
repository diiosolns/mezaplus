<?php

namespace App\Models\Campaign;

use App\Enums\Campaign\CouponStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Branch;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * SRS §07.6 coupons (ADR-0018 §6–7). The code is kept only as an HMAC (lookup), its last four
 * characters (staff lists) and an encrypted copy for the holder's own page; the holder's link
 * token only as a hash. None of these is ever serialised.
 *
 * @property int $id
 * @property string $public_id
 * @property int $campaign_id
 * @property int|null $customer_id
 * @property int|null $visitor_id
 * @property int|null $branch_id
 * @property string $code_hash
 * @property string $code_suffix
 * @property string $code_ciphertext
 * @property string $access_token_hash
 * @property CouponStatus $status
 * @property Carbon $claimed_at
 * @property Carbon $expires_at
 * @property Carbon|null $redeemed_at
 * @property Carbon|null $voided_at
 */
class Coupon extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $attributes = ['status' => 'claimed'];

    protected $hidden = ['code_hash', 'code_ciphertext', 'access_token_hash'];

    protected function casts(): array
    {
        return [
            'status' => CouponStatus::class,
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

    /** Claimed and not past its expiry (the expiry job may not have run yet). */
    public function isUsableAt(CarbonInterface $at): bool
    {
        return $this->status === CouponStatus::Claimed && $this->expires_at->gt($at);
    }

    /** The status a customer or cashier should see now. */
    public function effectiveStatus(?CarbonInterface $at = null): CouponStatus
    {
        $at ??= now();

        return $this->status === CouponStatus::Claimed && $this->expires_at->lte($at) ? CouponStatus::Expired : $this->status;
    }

    public function maskedCode(): string
    {
        return '•••••-•'.$this->code_suffix;
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasOne<CouponRedemption, $this> */
    public function redemption(): HasOne
    {
        return $this->hasOne(CouponRedemption::class);
    }
}
