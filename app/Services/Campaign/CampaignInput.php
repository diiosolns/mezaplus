<?php

namespace App\Services\Campaign;

use App\Enums\Campaign\CampaignAudience;
use App\Enums\Campaign\OfferType;
use App\Enums\Campaign\RewardType;
use App\Exceptions\Campaign\CampaignRuleViolation;
use App\Models\Menu\MenuCategory;
use App\Models\Menu\MenuItem;
use App\Models\Tenancy\Branch;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Validated campaign settings from the builder or an API (ADR-0018 §1–3). Every value is
 * checked against an allowlist or a range; references (branches, items, categories) are
 * looked up by public id inside the current restaurant, so another restaurant's records are
 * never found. Dates are local times in the restaurant's timezone, stored in UTC.
 */
final class CampaignInput
{
    public const MAX_CLAIMS = 100000;

    public const MAX_VALIDITY_MINUTES = 129600; // 90 days

    /**
     * @param  list<int>  $branchIds
     * @param  list<int>  $itemIds
     * @param  list<int>  $categoryIds
     * @param  list<array{day: int, starts_at: string, ends_at: string}>  $schedules
     */
    public function __construct(
        public readonly string $name,
        public readonly string $title,
        public readonly ?string $description,
        public readonly ?string $terms,
        public readonly OfferType $offerType,
        public readonly CampaignAudience $audience,
        public readonly RewardType $rewardType,
        public readonly ?string $discountValue,
        public readonly ?string $maxDiscountAmount,
        public readonly ?int $rewardItemId,
        public readonly ?string $minSpend,
        public readonly ?int $minEligibleQuantity,
        public readonly ?CarbonImmutable $startsAt,
        public readonly ?CarbonImmutable $endsAt,
        public readonly array $branchIds,
        public readonly array $itemIds,
        public readonly array $categoryIds,
        public readonly array $schedules,
        public readonly ?int $maxClaims,
        public readonly ?int $maxRedemptions,
        public readonly ?int $perCustomerLimit,
        public readonly int $voucherValidityMinutes,
        public readonly int $priority,
        public readonly bool $isStackable,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function from(array $data, string $timezone): self
    {
        $offerType = OfferType::tryFrom((string) ($data['offer_type'] ?? ''))
            ?? throw new CampaignRuleViolation(__('Choose the kind of offer.'), 'offer_type');
        $audience = CampaignAudience::tryFrom((string) ($data['audience'] ?? 'anyone'))
            ?? throw new CampaignRuleViolation(__('Choose who can claim the offer.'), 'audience');
        $rewardType = RewardType::tryFrom((string) ($data['reward_type'] ?? ''))
            ?? throw new CampaignRuleViolation(__('Choose the reward.'), 'reward_type');

        $discount = null;
        $maxDiscount = null;
        $rewardItemId = null;
        if ($rewardType === RewardType::Percentage) {
            $discount = self::amount($data['discount_value'] ?? null, 'discount_value', true);
            if (Money::compare($discount, '0.00') <= 0 || Money::compare($discount, '100.00') > 0) {
                throw new CampaignRuleViolation(__('A percentage must be more than 0 and at most 100.'), 'discount_value');
            }
            $maxDiscount = self::amount($data['max_discount_amount'] ?? null, 'max_discount_amount', false);
            if ($maxDiscount !== null && Money::compare($maxDiscount, '0.00') <= 0) {
                throw new CampaignRuleViolation(__('Enter an amount greater than zero.'), 'max_discount_amount');
            }
        } elseif ($rewardType === RewardType::Fixed) {
            $discount = self::amount($data['discount_value'] ?? null, 'discount_value', true);
            if (Money::compare($discount, '0.00') <= 0) {
                throw new CampaignRuleViolation(__('Enter an amount greater than zero.'), 'discount_value');
            }
        } elseif ($rewardType === RewardType::FreeItem) {
            $rewardItemId = self::itemIds([(string) ($data['reward_item'] ?? '')], 'reward_item')[0] ?? null;
            if ($rewardItemId === null) {
                throw new CampaignRuleViolation(__('Choose the free item.'), 'reward_item');
            }
        }

        $minSpend = self::amount($data['min_spend'] ?? null, 'min_spend', false);
        if ($minSpend !== null && Money::compare($minSpend, '0.00') <= 0) {
            $minSpend = null;
        }
        $minQuantity = self::integer($data['min_eligible_quantity'] ?? null, 'min_eligible_quantity', 1, 100);

        $startsAt = self::dateTime($data['starts_at'] ?? null, $timezone, 'starts_at');
        $endsAt = self::dateTime($data['ends_at'] ?? null, $timezone, 'ends_at');
        if ($startsAt !== null && $endsAt !== null && $endsAt->lte($startsAt)) {
            throw new CampaignRuleViolation(__('The end must be after the start.'), 'ends_at');
        }

        $maxClaims = self::integer($data['max_claims'] ?? null, 'max_claims', 1, self::MAX_CLAIMS);
        $maxRedemptions = self::integer($data['max_redemptions'] ?? null, 'max_redemptions', 1, self::MAX_CLAIMS);

        // ADR-0019 §13–14: a per-customer limit needs to know the customer, so it makes the offer
        // verified-only; personal offers are always verified-only; welcome and birthday offers
        // are once per customer (birthday: once a year).
        $perCustomer = self::integer($data['per_customer_limit'] ?? null, 'per_customer_limit', 1, 100);
        if ($offerType->isOncePerCustomer()) {
            $perCustomer = 1;
        }
        if ($offerType->isPersonal() || $perCustomer !== null) {
            $audience = CampaignAudience::Verified;
        }
        $validity = self::integer($data['voucher_validity_minutes'] ?? 1440, 'voucher_validity_minutes', 15, self::MAX_VALIDITY_MINUTES) ?? 1440;

        return new self(
            name: self::text($data['name'] ?? null, 'name', 80, true) ?? '',
            title: self::text($data['title'] ?? null, 'title', 120, true) ?? '',
            description: self::text($data['description'] ?? null, 'description', 1000, false),
            terms: self::text($data['terms'] ?? null, 'terms', 2000, false),
            offerType: $offerType,
            audience: $audience,
            rewardType: $rewardType,
            discountValue: $discount,
            maxDiscountAmount: $maxDiscount,
            rewardItemId: $rewardItemId,
            minSpend: $minSpend,
            minEligibleQuantity: $minQuantity,
            startsAt: $startsAt,
            endsAt: $endsAt,
            branchIds: self::branchIds((array) ($data['branches'] ?? [])),
            itemIds: self::itemIds((array) ($data['items'] ?? []), 'items'),
            categoryIds: self::categoryIds((array) ($data['categories'] ?? [])),
            schedules: self::schedules((array) ($data['schedules'] ?? [])),
            maxClaims: $maxClaims,
            maxRedemptions: $maxRedemptions,
            perCustomerLimit: $perCustomer,
            voucherValidityMinutes: $validity,
            priority: self::integer($data['priority'] ?? 0, 'priority', 0, 100) ?? 0,
            isStackable: filter_var($data['is_stackable'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
    }

    /**
     * What cannot change once vouchers exist (ADR-0018 §3), in a comparable form.
     *
     * @return array<string, mixed>
     */
    public function lockedSettings(): array
    {
        $schedules = $this->schedules;
        sort($schedules);
        $branches = $this->branchIds;
        sort($branches);
        $items = $this->itemIds;
        sort($items);
        $categories = $this->categoryIds;
        sort($categories);

        return [
            'offer_type' => $this->offerType->value,
            'audience' => $this->audience->value,
            'reward_type' => $this->rewardType->value,
            'discount_value' => $this->discountValue,
            'max_discount_amount' => $this->maxDiscountAmount,
            'reward_item_id' => $this->rewardItemId,
            'min_spend' => $this->minSpend,
            'min_eligible_quantity' => $this->minEligibleQuantity,
            'starts_at' => $this->startsAt?->utc()->format('Y-m-d H:i'),
            'branches' => $branches,
            'items' => $items,
            'categories' => $categories,
            'schedules' => $schedules,
            'voucher_validity_minutes' => $this->voucherValidityMinutes,
            'is_stackable' => $this->isStackable,
            'per_customer_limit' => $this->perCustomerLimit,
        ];
    }

    public static function amount(mixed $value, string $field, bool $required): ?string
    {
        $raw = str_replace([',', ' '], '', trim((string) $value));
        if ($raw === '') {
            if ($required) {
                throw new CampaignRuleViolation(__('Enter an amount such as 15000 or 4500.50.'), $field);
            }

            return null;
        }
        if (preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $raw) !== 1) {
            throw new CampaignRuleViolation(__('Enter an amount such as 15000 or 4500.50.'), $field);
        }
        [$whole, $cents] = array_pad(explode('.', $raw), 2, '');

        return ((string) (int) $whole).'.'.str_pad($cents, 2, '0');
    }

    private static function integer(mixed $value, string $field, int $min, int $max): ?int
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^\d{1,7}$/', $raw) !== 1 || (int) $raw < $min || (int) $raw > $max) {
            throw new CampaignRuleViolation(__('Enter a whole number from :min to :max.', ['min' => $min, 'max' => $max]), $field);
        }

        return (int) $raw;
    }

    private static function text(mixed $value, string $field, int $max, bool $required): ?string
    {
        $text = trim(str_replace("\r\n", "\n", (string) $value));
        $text = preg_replace('/[^\S\n]+/u', ' ', $text) ?? '';
        if ($text === '') {
            if ($required) {
                throw new CampaignRuleViolation(__('This field is required.'), $field);
            }

            return null;
        }
        if (mb_strlen($text) > $max) {
            throw new CampaignRuleViolation(__('At most :max characters.', ['max' => $max]), $field);
        }

        return $text;
    }

    private static function dateTime(mixed $value, string $timezone, string $field): ?CarbonImmutable
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}$/', $raw) !== 1) {
            throw new CampaignRuleViolation(__('Enter a date and time.'), $field);
        }
        try {
            $at = CarbonImmutable::createFromFormat('Y-m-d H:i', str_replace('T', ' ', $raw), $timezone);
        } catch (Throwable) {
            $at = null;
        }
        if (! $at instanceof CarbonImmutable || $at->year < 2020 || $at->year > 2100) {
            throw new CampaignRuleViolation(__('Enter a date and time.'), $field);
        }

        return $at->utc();
    }

    /** @param  array<mixed>  $ids  @return list<int> */
    private static function branchIds(array $ids): array
    {
        $ids = self::publicIds($ids, 'branches');
        $found = $ids === [] ? [] : Branch::query()->whereIn('public_id', $ids)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        if (count($found) !== count($ids)) {
            throw new CampaignRuleViolation(__('Choose branches of this restaurant.'), 'branches');
        }
        sort($found);

        return $found;
    }

    /** @param  array<mixed>  $ids  @return list<int> */
    private static function itemIds(array $ids, string $field): array
    {
        $ids = self::publicIds($ids, $field);
        $found = $ids === [] ? [] : MenuItem::query()->whereIn('public_id', $ids)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        if (count($found) !== count($ids)) {
            throw new CampaignRuleViolation(__('Choose items of this restaurant.'), $field);
        }
        sort($found);

        return $found;
    }

    /** @param  array<mixed>  $ids  @return list<int> */
    private static function categoryIds(array $ids): array
    {
        $ids = self::publicIds($ids, 'categories');
        $found = $ids === [] ? [] : MenuCategory::query()->whereIn('public_id', $ids)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        if (count($found) !== count($ids)) {
            throw new CampaignRuleViolation(__('Choose categories of this restaurant.'), 'categories');
        }
        sort($found);

        return $found;
    }

    /** @param  array<mixed>  $ids  @return list<string> */
    private static function publicIds(array $ids, string $field): array
    {
        $clean = [];
        foreach ($ids as $id) {
            $id = (string) $id;
            if ($id === '') {
                continue;
            }
            if (preg_match('/^[0-9A-Z]{26}$/', $id) !== 1) {
                throw new CampaignRuleViolation(__('The selection is not valid.'), $field);
            }
            $clean[$id] = true;
        }
        if (count($clean) > 200) {
            throw new CampaignRuleViolation(__('Too many selected.'), $field);
        }

        return array_keys($clean);
    }

    /**
     * @param  array<mixed>  $rows  each {day, starts_at, ends_at}
     * @return list<array{day: int, starts_at: string, ends_at: string}>
     */
    private static function schedules(array $rows): array
    {
        $clean = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $day = (int) ($row['day'] ?? 0);
            $start = trim((string) ($row['starts_at'] ?? ''));
            $end = trim((string) ($row['ends_at'] ?? ''));
            if ($start === '' && $end === '') {
                continue;
            }
            if ($day < 1 || $day > 7 || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) !== 1 || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end) !== 1) {
                throw new CampaignRuleViolation(__('Enter a day and a start and end time.'), 'schedules');
            }
            if ($end <= $start) {
                throw new CampaignRuleViolation(__('Each time window must end after it starts, on the same day.'), 'schedules');
            }
            $clean[] = ['day' => $day, 'starts_at' => $start, 'ends_at' => $end];
        }
        if (count($clean) > 21) {
            throw new CampaignRuleViolation(__('At most :max time windows.', ['max' => 21]), 'schedules');
        }
        usort($clean, fn (array $a, array $b): int => [$a['day'], $a['starts_at']] <=> [$b['day'], $b['starts_at']]);

        return $clean;
    }
}
