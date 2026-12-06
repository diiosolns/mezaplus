<?php

namespace App\Enums\Tenancy;

enum BranchStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
