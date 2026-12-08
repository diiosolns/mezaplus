<?php

namespace App\Models\Campaign;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.6 campaign_limits: the quota and its counters, locked (FOR UPDATE) by every claim and
 * redemption; a CHECK constraint stops the counters passing the quota (ADR-0018 §9).
 * per_customer_limit is stored but enforced only once customers are verified (Phase 09).
 *
 * @property int|null $max_claims
 * @property int|null $max_redemptions
 * @property int|null $per_customer_limit
 * @property int $claimed_count
 * @property int $redeemed_count
 */
class CampaignLimit extends Model
{
    use BelongsToTenant;

    protected $attributes = ['claimed_count' => 0, 'redeemed_count' => 0];

    protected function casts(): array
    {
        return [
            'max_claims' => 'integer',
            'max_redemptions' => 'integer',
            'per_customer_limit' => 'integer',
            'claimed_count' => 'integer',
            'redeemed_count' => 'integer',
        ];
    }

    public function claimsLeft(): ?int
    {
        return $this->max_claims === null ? null : max(0, $this->max_claims - $this->claimed_count);
    }
}
