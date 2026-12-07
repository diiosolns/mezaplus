<?php

namespace App\Exceptions\Access;

use RuntimeException;

/** System roles cannot be edited or deleted; roles in use cannot be deleted. */
final class RoleProtected extends RuntimeException
{
    public function __construct(string $message = '')
    {
        parent::__construct($message !== '' ? $message : __('This role cannot be changed.'));
    }
}
