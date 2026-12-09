<?php

namespace App\Support\Logging;

use Illuminate\Log\Logger;
use Monolog\LogRecord;

/**
 * Log redaction (SRS §12 privacy, ADR-0022 §3): e-mail addresses, phone numbers, long tokens
 * and secrets in key=value form are masked in the message and context of every log record
 * before it is written. Applied with `tap` to the file channels in config/logging.php.
 */
class RedactSensitiveData
{
    private const SENSITIVE_KEYS = '/(pass(word)?|secret|token|code|otp|api[_-]?key|authorization|cookie|session|phone|email|contact|recovery)/i';

    public function __invoke(Logger $logger): void
    {
        foreach ($logger->getHandlers() as $handler) {
            if (method_exists($handler, 'pushProcessor')) {
                $handler->pushProcessor(fn (LogRecord $record): LogRecord => $record->with(
                    message: self::text($record->message),
                    context: self::array($record->context),
                    extra: self::array($record->extra),
                ));
            }
        }
    }

    public static function text(string $value): string
    {
        $patterns = [
            // e-mail addresses
            '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/' => '[email]',
            // Bearer and key=value secrets
            '/(Bearer\s+)[A-Za-z0-9._~+\/=\-]+/i' => '$1[redacted]',
            '/\b(password|passwd|secret|token|api[_-]?key|otp|code)(["\']?\s*[:=]\s*["\']?)[^\s"\'&,;]+/i' => '$1$2[redacted]',
            // phone numbers: Tanzanian mobiles (+255 / 255 / 0 then 6 or 7) and any +international
            '/(?<![\w\/.:-])(?:\+|00)?(?:255[ \-]?|0)[67]\d{2}[ \-]?\d{3}[ \-]?\d{3}(?![\w\/.:-])/' => '[phone]',
            '/(?<![\w\/.:-])\+\d{9,15}(?![\w\/.:-])/' => '[phone]',
            // long hex or base64-like tokens (signed URLs, voucher secrets, session ids)
            '/\b[A-Fa-f0-9]{32,}\b/' => '[token]',
            '/\b[A-Za-z0-9_\-]{40,}\b/' => '[token]',
        ];

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $value);
    }

    /**
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    public static function array(array $values, int $depth = 0): array
    {
        foreach ($values as $key => $value) {
            if ($value instanceof \Throwable) {
                // Exception messages can carry SQL bindings (QueryException) or user input.
                $values[$key] = self::exception($value);
            } elseif (is_string($key) && preg_match(self::SENSITIVE_KEYS, $key) === 1 && ! is_array($value) && ! $value instanceof \Throwable) {
                $values[$key] = '[redacted]';
            } elseif (is_string($value)) {
                $values[$key] = self::text($value);
            } elseif (is_array($value) && $depth < 4) {
                $values[$key] = self::array($value, $depth + 1);
            }
        }

        return $values;
    }

    private static function exception(\Throwable $e): string
    {
        $out = '';
        $depth = 0;
        do {
            $out .= ($depth > 0 ? "\nCaused by: " : '').get_class($e).': '.self::text($e->getMessage())
                .' at '.$e->getFile().':'.$e->getLine()."\n".self::text($e->getTraceAsString());
            $e = $e->getPrevious();
        } while ($e !== null && ++$depth < 3);

        return $out;
    }
}
