<?php

namespace App\Models\Loyalty;

use App\Enums\Loyalty\RewardStatus;
use App\Enums\Loyalty\RewardType;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPublicId;
use App\Models\Media\MediaAsset;
use App\Models\Menu\MenuItem;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.7 loyalty_rewards (ADR-0020 §13).
 *
 * @property int $id
 * @property string $public_id
 * @property int $program_id
 * @property string $name
 * @property string|null $description
 * @property int|null $image_id
 * @property int $required_units
 * @property RewardType $reward_type
 * @property string|null $reward_value
 * @property string|null $max_discount_amount
 * @property int|null $reward_item_id
 * @property int|null $stock_limit
 * @property int $claimed_count
 * @property int|null $per_customer_limit
 * @property int $validity_days
 * @property int $sort_order
 * @property RewardStatus $status
 */
class LoyaltyReward extends Model
{
    use BelongsToTenant, HasPublicId;

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'active', 'claimed_count' => 0, 'validity_days' => 30, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'reward_type' => RewardType::class,
            'status' => RewardStatus::class,
            'required_units' => 'integer',
            'reward_value' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'stock_limit' => 'integer',
            'claimed_count' => 'integer',
            'per_customer_limit' => 'integer',
            'validity_days' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** @return BelongsTo<LoyaltyProgram, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'program_id');
    }

    /** @return BelongsTo<MenuItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'reward_item_id');
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'image_id');
    }

    public function stockLeft(): ?int
    {
        return $this->stock_limit === null ? null : max(0, $this->stock_limit - $this->claimed_count);
    }

    /** "Free Chai latte", "TZS 5,000 off", "10% off (up to TZS 3,000)". */
    public function valueSummary(): string
    {
        return match ($this->reward_type) {
            RewardType::FreeItem => __('Free :item', ['item' => $this->item?->name ?? __('item')]),
            RewardType::Fixed => __(':amount off', ['amount' => Money::format((string) $this->reward_value)]),
            RewardType::Percentage => $this->max_discount_amount !== null
                ? __(':percent% off (up to :max)', ['percent' => rtrim(rtrim((string) $this->reward_value, '0'), '.'), 'max' => Money::format((string) $this->max_discount_amount)])
                : __(':percent% off', ['percent' => rtrim(rtrim((string) $this->reward_value, '0'), '.')]),
        };
    }
}
