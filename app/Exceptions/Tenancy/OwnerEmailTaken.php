<?php

namespace App\Exceptions\Tenancy;

use DomainException;

final class OwnerEmailTaken extends DomainException
{
    public function __construct()
    {
        parent::__construct('An account with this email address already exists.');
    }
}
