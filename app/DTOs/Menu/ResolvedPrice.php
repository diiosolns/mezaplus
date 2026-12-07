<?php

namespace App\DTOs\Menu;

use App\Support\Money;

/**
 * The price a customer sees for an item (or one of its sizes) at a branch (ADR-0016).
 * source: base | branch | variant | variant_branch.
 */
final readonly class ResolvedPrice
{
    public function __construct(
        public string $amount,
        public string $currency,
        public string $source,
        public bool $available,
    ) {}

    public function formatted(): string
    {
        return Money::format($this->amount, $this->currency);
    }
}
