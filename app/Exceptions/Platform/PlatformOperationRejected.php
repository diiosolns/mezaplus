<?php

namespace App\Exceptions\Platform;

use RuntimeException;

/** A platform operation (announcement, support ticket, job) cannot be done (ADR-0021 §15–18). */
class PlatformOperationRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
