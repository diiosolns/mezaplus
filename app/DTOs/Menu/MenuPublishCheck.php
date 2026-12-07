<?php

namespace App\DTOs\Menu;

/**
 * What stands between a menu and publishing (ADR-0016). Problems block publishing; warnings
 * (missing translations) do not: customers then see the base language.
 */
final readonly class MenuPublishCheck
{
    /**
     * @param  list<string>  $problems
     * @param  list<string>  $warnings
     */
    public function __construct(
        public array $problems,
        public array $warnings,
        public int $visibleItems,
    ) {}

    public function publishable(): bool
    {
        return $this->problems === [];
    }
}
