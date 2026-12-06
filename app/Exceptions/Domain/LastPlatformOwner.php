<?php

namespace App\Exceptions\Domain;

use RuntimeException;

/** Revoking this role would leave the platform without any Owner. */
final class LastPlatformOwner extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The last platform owner cannot be revoked.');
    }
}
