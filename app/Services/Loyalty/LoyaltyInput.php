<?php

namespace App\Services\Loyalty;

use App\Enums\Loyalty\ProgramType;
use App\Enums\Loyalty\RewardType;
use App\Exceptions\Campaign\CampaignRuleViolation;
use App\Exceptions\Loyalty\LoyaltyRejected;
use App\Models\Menu\MenuItem;
use App\Models\Tenancy\Branch;
use App\Services\Campaign\CampaignInput;
use App\Support\Money;

/**
 * Validated programme and reward settings (ADR-0020 §1, §5–8, §13). Every value is checked
 * server-side; ids come from this restaurant only (the tenant scope finds nothing else).
 */
final class LoyaltyInput
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, description: ?string, program_type: ProgramType, earning_rate: int, spend_unit: ?string, min_spend: ?string, welcome_bonus: int, birthday_bonus: int, expiry_days: ?int, branch_ids: list<int>}
     *
     * @throws LoyaltyRejected
     */
    public static function program(array $data): array
    {
        $type = ProgramType::tryFrom((string) ($data['program_type'] ?? ''))
            ?? throw new LoyaltyRejected('invalid', __('Choose points or stamps.'), 'program_type');
        $points = $type === ProgramType::Points;

        $branchIds = [];
        foreach ((array) ($data['branches'] ?? []) as $publicId) {
            $branch = is_string($publicId) ? Branch::query()->where('public_id', $publicId)->first() : null;
            if ($branch === null) {
                throw new LoyaltyRejected('invalid', __('Choose branches of this restaurant.'), 'branches');
            }
            $branchIds[] = $branch->id;
        }

        $spendUnit = $points ? self::amount($data['spend_unit'] ?? null, 'spend_unit', true) : null;
        if ($spendUnit !== null && Money::compare($spendUnit, '1.00') < 0) {
            throw new LoyaltyRejected('invalid', __('The amount must be at least 1.'), 'spend_unit');
        }

        return [
            'name' => self::text($data['name'] ?? null, 'name', 2, 80),
            'description' => self::optionalText($data['description'] ?? null, 'description', 500),
            'program_type' => $type,
            'earning_rate' => self::integer($data['earning_rate'] ?? null, 'earning_rate', 1, 10000, true),
            'spend_unit' => $spendUnit,
            'min_spend' => self::amount($data['min_spend'] ?? null, 'min_spend', false),
            'welcome_bonus' => self::integer($data['welcome_bonus'] ?? null, 'welcome_bonus', 0, 1000000, false) ?? 0,
            'birthday_bonus' => self::integer($data['birthday_bonus'] ?? null, 'birthday_bonus', 0, 1000000, false) ?? 0,
            'expiry_days' => self::integer($data['expiry_days'] ?? null, 'expiry_days', 1, 3650, false),
            'branch_ids' => array_values(array_unique($branchIds)),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, description: ?string, required_units: int, reward_type: RewardType, reward_value: ?string, max_discount_amount: ?string, reward_item_id: ?int, stock_limit: ?int, per_customer_limit: ?int, validity_days: int, sort_order: int}
     *
     * @throws LoyaltyRejected
     */
    public static function reward(array $data): array
    {
        $type = RewardType::tryFrom((string) ($data['reward_type'] ?? ''))
            ?? throw new LoyaltyRejected('invalid', __('Choose what the reward gives.'), 'reward_type');

        $value = null;
        $max = null;
        $itemId = null;
        if ($type === RewardType::FreeItem) {
            $item = is_string($data['reward_item'] ?? null) ? MenuItem::query()->where('public_id', $data['reward_item'])->first() : null;
            if ($item === null) {
                throw new LoyaltyRejected('invalid', __('Choose the free item.'), 'reward_item');
            }
            $itemId = $item->id;
        } else {
            $value = self::amount($data['reward_value'] ?? null, 'reward_value', true);
            if (Money::compare((string) $value, '0.00') <= 0 || ($type === RewardType::Percentage && Money::compare((string) $value, '100.00') > 0)) {
                throw new LoyaltyRejected('invalid', $type === RewardType::Percentage ? __('Enter a percentage from 1 to 100.') : __('Enter an amount such as 15000 or 4500.50.'), 'reward_value');
            }
            if ($type === RewardType::Percentage) {
                $max = self::amount($data['max_discount_amount'] ?? null, 'max_discount_amount', false);
                if ($max !== null && Money::compare($max, '0.00') <= 0) {
                    throw new LoyaltyRejected('invalid', __('Enter an amount such as 15000 or 4500.50.'), 'max_discount_amount');
                }
            }
        }

        return [
            'name' => self::text($data['name'] ?? null, 'name', 2, 80),
            'description' => self::optionalText($data['description'] ?? null, 'description', 500),
            'required_units' => (int) self::integer($data['required_units'] ?? null, 'required_units', 1, 100000000, true),
            'reward_type' => $type,
            'reward_value' => $value,
            'max_discount_amount' => $max,
            'reward_item_id' => $itemId,
            'stock_limit' => self::integer($data['stock_limit'] ?? null, 'stock_limit', 1, 1000000, false),
            'per_customer_limit' => self::integer($data['per_customer_limit'] ?? null, 'per_customer_limit', 1, 1000, false),
            'validity_days' => self::integer($data['validity_days'] ?? null, 'validity_days', 1, 365, false) ?? 30,
            'sort_order' => self::integer($data['sort_order'] ?? null, 'sort_order', 0, 1000, false) ?? 0,
        ];
    }

    public static function reason(mixed $value): string
    {
        $reason = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new LoyaltyRejected('reason', __('Give a reason of 5 to 255 characters.'), 'reason');
        }

        return $reason;
    }

    private static function text(mixed $value, string $field, int $min, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
        if (mb_strlen($text) < $min || mb_strlen($text) > $max) {
            throw new LoyaltyRejected('invalid', __('Use :min to :max characters.', ['min' => $min, 'max' => $max]), $field);
        }

        return $text;
    }

    private static function optionalText(mixed $value, string $field, int $max): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) > $max) {
            throw new LoyaltyRejected('invalid', __('Use at most :max characters.', ['max' => $max]), $field);
        }

        return $text;
    }

    private static function integer(mixed $value, string $field, int $min, int $max, bool $required): ?int
    {
        $raw = str_replace([',', ' '], '', trim((string) $value));
        if ($raw === '') {
            if ($required) {
                throw new LoyaltyRejected('invalid', __('Enter a whole number from :min to :max.', ['min' => number_format($min), 'max' => number_format($max)]), $field);
            }

            return null;
        }
        if (preg_match('/^\d{1,9}$/', $raw) !== 1 || (int) $raw < $min || (int) $raw > $max) {
            throw new LoyaltyRejected('invalid', __('Enter a whole number from :min to :max.', ['min' => number_format($min), 'max' => number_format($max)]), $field);
        }

        return (int) $raw;
    }

    private static function amount(mixed $value, string $field, bool $required): ?string
    {
        try {
            return CampaignInput::amount($value, $field, $required);
        } catch (CampaignRuleViolation $e) {
            throw new LoyaltyRejected('invalid', $e->getMessage(), $field);
        }
    }
}
