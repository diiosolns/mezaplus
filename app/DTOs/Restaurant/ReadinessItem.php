<?php

namespace App\DTOs\Restaurant;

/** One publish-readiness check (SRS §03 onboarding). */
final readonly class ReadinessItem
{
    public function __construct(
        public string $key,
        public string $label,
        public bool $done,
        public bool $blocking,
        public ?string $hint = null,
        public ?string $url = null,
    ) {}
}
