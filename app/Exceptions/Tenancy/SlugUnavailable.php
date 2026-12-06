<?php

namespace App\Exceptions\Tenancy;

use DomainException;

final class SlugUnavailable extends DomainException
{
    public function __construct(public readonly string $slug)
    {
        parent::__construct("The restaurant address \"{$slug}\" is not available.");
    }
}
