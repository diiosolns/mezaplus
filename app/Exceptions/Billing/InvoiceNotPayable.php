<?php

namespace App\Exceptions\Billing;

use RuntimeException;

/** Billing domain error (ADR-0014); the message is translated and safe to show. */
final class InvoiceNotPayable extends RuntimeException
{
    public function __construct(string $message = '')
    {
        parent::__construct($message !== '' ? $message : __('This invoice cannot take this payment.'));
    }
}
