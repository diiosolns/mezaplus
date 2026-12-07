<?php

namespace App\Exceptions\Access;

use RuntimeException;

/** The action would affect the owner or leave the restaurant without an owner. */
final class OwnershipProtected extends RuntimeException
{
    public function __construct(string $message = '')
    {
        parent::__construct($message !== '' ? $message : __('The restaurant owner cannot be changed this way.'));
    }
}
