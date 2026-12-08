<?php

namespace App\DTOs\Analytics;

use Carbon\CarbonImmutable;

/**
 * Validated report filters (ADR-0021 §5–6). Dates are local calendar days (inclusive) in the
 * restaurant's time zone. branchIds NULL means the whole restaurant (only for members with
 * all-branch scope); otherwise the figures are limited to those branches. campaignId limits
 * offer and voucher figures to one campaign.
 */
final readonly class ReportFilters
{
    /**
     * @param  list<int>|null  $branchIds
     */
    public function __construct(
        public string $from,
        public string $to,
        public ?array $branchIds = null,
        public ?int $campaignId = null,
    ) {}

    public function days(): int
    {
        return (int) CarbonImmutable::parse($this->from)->diffInDays(CarbonImmutable::parse($this->to)) + 1;
    }

    public function wholeRestaurant(): bool
    {
        return $this->branchIds === null;
    }

    /** @return array{from: string, to: string, branches: list<int>|null, campaign: int|null} */
    public function toArray(): array
    {
        return ['from' => $this->from, 'to' => $this->to, 'branches' => $this->branchIds, 'campaign' => $this->campaignId];
    }
}
