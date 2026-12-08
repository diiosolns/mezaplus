<?php

namespace App\Models\Campaign;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Tenancy\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * SRS §07.6 coupon_redemptions: the verified use of a coupon, confirmed by a cashier with the
 * receipt, the purchase and the qualifying items; the discount is computed by the server
 * (ADR-0018 §9–10). Append-only: a mistake is reversed, never edited.
 *
 * @property int $id
 * @property string $public_id
 * @property int $coupon_id
 * @property int $campaign_id
 * @property int $branch_id
 * @property int|null $redeemed_by
 * @property string $purchase_amount
 * @property string $eligible_amount
 * @property string $discount_amount
 * @property string $receipt_reference
 * @property string $receipt_key
 * @property list<array{item: string, name: string, unit_price: string, quantity: int}>|null $qualifying_items
 * @property string $idempotency_key
 * @property Carbon $redeemed_at
 * @property Carbon|null $reversed_at
 */
class CouponRedemption extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $hidden = ['idempotency_key'];

    protected function casts(): array
    {
        return [
            'purchase_amount' => 'decimal:2',
            'eligible_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'qualifying_items' => 'array',
            'redeemed_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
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

    /** @return BelongsTo<User, $this> */
    public function redeemer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'redeemed_by');
    }

    /** @return HasOne<CouponRedemptionReversal, $this> */
    public function reversal(): HasOne
    {
        return $this->hasOne(CouponRedemptionReversal::class, 'redemption_id');
    }
}
