<?php

namespace App\Services\Notification\Sms;

use App\Contracts\Notifications\SmsGateway;
use RuntimeException;

/** The default: no SMS provider is configured, so nothing is ever sent (ADR-0019 §1). */
final class DisabledSmsGateway implements SmsGateway
{
    public function name(): string
    {
        return 'none';
    }

    public function available(): bool
    {
        return false;
    }

    public function send(string $to, #[\SensitiveParameter] string $message): void
    {
        throw new RuntimeException('No SMS provider is configured.');
    }
}
