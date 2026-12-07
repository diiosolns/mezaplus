<?php

namespace App\Exceptions\Access;

use RuntimeException;

/** The person already has an active membership of this restaurant. */
final class AlreadyMember extends RuntimeException
{
    public function __construct(string $message = '')
    {
        parent::__construct($message !== '' ? $message : __('This person is already a member of this restaurant.'));
    }
}
