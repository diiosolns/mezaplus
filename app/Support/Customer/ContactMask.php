<?php

namespace App\Support\Customer;

/**
 * Masked contact details for staff without customers.manage, confirmation pages and
 * notification logs (ADR-0019 §10): enough to recognise, not enough to contact.
 */
final class ContactMask
{
    /** +255712345678 → +2557•••••678 */
    public static function phone(string $e164): string
    {
        $length = strlen($e164);
        if ($length < 9) {
            return str_repeat('•', max(0, $length - 2)).substr($e164, -2);
        }

        return substr($e164, 0, 5).str_repeat('•', $length - 8).substr($e164, -3);
    }

    /** amina.juma@example.com → a•••@example.com */
    public static function email(string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return '•••';
        }

        return mb_substr($email, 0, 1).'•••'.substr($email, $at);
    }
}
