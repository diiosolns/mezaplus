<?php

namespace App\Models\Campaign;

use App\Enums\Campaign\RuleType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * SRS §07.6 campaign_rules: an allowlisted rule type with its single operator and a numeric
 * value (ADR-0018 §2). Never code.
 *
 * @property RuleType $rule_type
 * @property string $operator
 * @property string $rule_value
 */
class CampaignRule extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return ['rule_type' => RuleType::class];
    }
}
