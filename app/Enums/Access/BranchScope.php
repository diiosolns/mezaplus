<?php

namespace App\Enums\Access;

/**
 * Which branches a membership may act in (ADR-0013). `selected` with no assigned branches
 * means no branch access (fail closed). Owners always have `all`.
 */
enum BranchScope: string
{
    case All = 'all';
    case Selected = 'selected';

    public function label(): string
    {
        return match ($this) {
            self::All => __('All branches'),
            self::Selected => __('Selected branches'),
        };
    }
}
