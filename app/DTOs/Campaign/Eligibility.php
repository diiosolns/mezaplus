<?php

namespace App\DTOs\Campaign;

/** Result of CampaignEligibilityService::evaluate(): eligible, or the first reason it is not. */
final class Eligibility
{
    private function __construct(
        public readonly bool $eligible,
        public readonly ?string $reason,
        public readonly ?string $message,
    ) {}

    public static function yes(): self
    {
        return new self(true, null, null);
    }

    public static function no(string $reason, string $message): self
    {
        return new self(false, $reason, $message);
    }
}
