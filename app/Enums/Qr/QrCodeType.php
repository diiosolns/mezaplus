<?php

namespace App\Enums\Qr;

/**
 * SRS §04 QR types (ADR-0017). Restaurant, branch and table codes since Phase 07, campaign
 * codes since Phase 08 (ADR-0018 §16), loyalty codes since Phase 10 (ADR-0020 §17), feedback
 * codes since Phase 11 (ADR-0021 §12; restaurant-wide or for one branch).
 */
enum QrCodeType: string
{
    case Restaurant = 'restaurant';
    case Branch = 'branch';
    case Table = 'table';
    case Campaign = 'campaign';
    case Loyalty = 'loyalty';
    case Feedback = 'feedback';

    /** @return list<self> */
    public static function enabled(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type): bool => $type->isEnabled()));
    }

    public function isEnabled(): bool
    {
        return in_array($this, [self::Restaurant, self::Branch, self::Table, self::Campaign, self::Loyalty, self::Feedback], true);
    }

    public function needsBranch(): bool
    {
        return in_array($this, [self::Branch, self::Table], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Restaurant => __('Whole restaurant'),
            self::Branch => __('Branch'),
            self::Table => __('Table'),
            self::Campaign => __('Offer'),
            self::Loyalty => __('Loyalty'),
            self::Feedback => __('Feedback'),
        };
    }
}
