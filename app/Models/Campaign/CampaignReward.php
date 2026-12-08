<?php

namespace App\Models\Campaign;

use App\Enums\Campaign\RewardType;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Menu\MenuItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SRS §07.6 campaign_rewards: one per campaign. discount_value is the percentage (0–100] or
 * the amount off; free items name reward_item_id (ADR-0018 §10).
 *
 * @property RewardType $reward_type
 * @property string|null $discount_value
 * @property int|null $reward_item_id
 * @property int $quantity
 * @property string|null $max_discount_amount
 */
class CampaignReward extends Model
{
    use BelongsToTenant;

    protected $attributes = ['quantity' => 1];

    protected function casts(): array
    {
        return [
            'reward_type' => RewardType::class,
            'discount_value' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'quantity' => 'integer',
        ];
    }

    /** @return BelongsTo<MenuItem, $this> */
    public function rewardItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'reward_item_id');
    }
}
