<?php

namespace App\Exceptions\Feedback;

use RuntimeException;

/** Feedback cannot be accepted or changed (ADR-0021 §9–11). $reason is a stable code; the message is safe to show. */
class FeedbackRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
