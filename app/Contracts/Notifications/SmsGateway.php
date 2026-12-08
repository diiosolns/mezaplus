<?php

namespace App\Contracts\Notifications;

use RuntimeException;

/**
 * Configurable SMS provider (SRS §13 hosting "configurable SMS provider", ADR-0019 §1). The
 * driver is chosen by CUSTOMER_SMS_DRIVER. Only "none" exists until the owner approves a
 * provider; adding one means a new implementation of this interface and its credentials in
 * the environment, never in code. Implementations must not log the message text.
 */
interface SmsGateway
{
    /** Short provider name for notification logs. */
    public function name(): string;

    /** Whether SMS can be sent at all (phone verification is hidden otherwise). */
    public function available(): bool;

    /**
     * @param  string  $to  E.164 number
     *
     * @throws RuntimeException when the provider refuses or cannot be reached
     */
    public function send(string $to, #[\SensitiveParameter] string $message): void;
}
