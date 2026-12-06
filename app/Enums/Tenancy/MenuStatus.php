<?php

namespace App\Enums\Tenancy;

/** Phase 02 creates draft menus only; publishing arrives in Phase 06. */
enum MenuStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';
}
