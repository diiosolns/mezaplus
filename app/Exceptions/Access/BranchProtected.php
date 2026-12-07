<?php

namespace App\Exceptions\Access;

use RuntimeException;

/** The primary branch cannot be deactivated or deleted; assigned branches cannot be deleted. */
final class BranchProtected extends RuntimeException
{
    public function __construct(string $message = '')
    {
        parent::__construct($message !== '' ? $message : __('This branch cannot be changed this way.'));
    }
}
