<?php

namespace App\Exceptions\Analytics;

use RuntimeException;

/** A report or export request cannot be served (ADR-0021). $reason is a stable code; the message is safe to show. */
class ReportRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
