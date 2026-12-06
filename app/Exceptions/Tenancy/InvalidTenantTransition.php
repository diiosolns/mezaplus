<?php

namespace App\Exceptions\Tenancy;

use App\Enums\Tenancy\TenantStatus;
use DomainException;

final class InvalidTenantTransition extends DomainException
{
    public function __construct(public readonly TenantStatus $from, public readonly TenantStatus $to)
    {
        parent::__construct("A {$from->value} restaurant cannot become {$to->value}.");
    }
}
