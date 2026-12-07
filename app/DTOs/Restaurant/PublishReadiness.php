<?php

namespace App\DTOs\Restaurant;

/** Result of PublishReadinessService::check(): ready when no blocking item is open. */
final readonly class PublishReadiness
{
    /** @param  list<ReadinessItem>  $items */
    public function __construct(public array $items) {}

    public function ready(): bool
    {
        return $this->missing() === [];
    }

    /** @return list<ReadinessItem> open blocking items */
    public function missing(): array
    {
        return array_values(array_filter($this->items, fn (ReadinessItem $i): bool => $i->blocking && ! $i->done));
    }

    /** @return list<ReadinessItem> open recommended items */
    public function suggestions(): array
    {
        return array_values(array_filter($this->items, fn (ReadinessItem $i): bool => ! $i->blocking && ! $i->done));
    }

    public function percent(): int
    {
        return $this->items === [] ? 100 : (int) floor(100 * count(array_filter($this->items, fn (ReadinessItem $i): bool => $i->done)) / count($this->items));
    }
}
