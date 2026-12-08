<?php

namespace App\Support\Customer;

use App\Enums\Customer\VerificationChannel;

/**
 * Normalised customer contact (ADR-0019 §4, §6): the same person types their number or address
 * in many ways, but each restaurant must see one identity.
 *
 * - Phone: spaces, dashes, dots and brackets are ignored; "00" becomes "+"; a local number
 *   (0712 345 678, 712345678) or 255… gets the default country code; the result is E.164. A
 *   Tanzanian number must be a mobile number (+255 followed by 6 or 7 and eight digits).
 * - Email: trimmed and lower-cased, checked by PHP's validator, at most 254 characters.
 *
 * The blind index is HMAC-SHA256 of the channel, the restaurant and the normalised value with
 * the application key, so the same contact at two restaurants gives unrelated hashes.
 */
final class ContactIdentity
{
    private function __construct(
        public readonly VerificationChannel $channel,
        public readonly string $value,
    ) {}

    public static function phone(mixed $input): ?self
    {
        if (! is_string($input) || strlen($input) > 30) {
            return null;
        }
        $raw = preg_replace('/[\s\-\.\(\)]/', '', trim($input)) ?? '';
        if (str_starts_with($raw, '00')) {
            $raw = '+'.substr($raw, 2);
        }
        $country = (string) config('customers.default_country_code', '255');

        if (preg_match('/^\+[1-9]\d{7,14}$/', $raw) === 1) {
            $e164 = $raw;
        } elseif (preg_match('/^0\d{9}$/', $raw) === 1) {
            $e164 = '+'.$country.substr($raw, 1);
        } elseif (preg_match('/^'.preg_quote($country, '/').'\d{9}$/', $raw) === 1) {
            $e164 = '+'.$raw;
        } elseif (preg_match('/^[67]\d{8}$/', $raw) === 1) {
            $e164 = '+'.$country.$raw;
        } else {
            return null;
        }

        if (str_starts_with($e164, '+255') && preg_match('/^\+255[67]\d{8}$/', $e164) !== 1) {
            return null;
        }

        return new self(VerificationChannel::Sms, $e164);
    }

    public static function email(mixed $input): ?self
    {
        if (! is_string($input)) {
            return null;
        }
        $email = mb_strtolower(trim($input));
        if ($email === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return new self(VerificationChannel::Email, $email);
    }

    public static function for(VerificationChannel $channel, mixed $input): ?self
    {
        return $channel === VerificationChannel::Sms ? self::phone($input) : self::email($input);
    }

    public function hash(int $tenantId): string
    {
        return self::hashOf($tenantId, $this->channel, $this->value);
    }

    public static function hashOf(int $tenantId, VerificationChannel $channel, string $value): string
    {
        return hash_hmac('sha256', 'customer-contact|'.$channel->value.'|'.$tenantId.'|'.$value, (string) config('app.key'));
    }

    public function masked(): string
    {
        return $this->channel === VerificationChannel::Sms ? ContactMask::phone($this->value) : ContactMask::email($this->value);
    }
}
