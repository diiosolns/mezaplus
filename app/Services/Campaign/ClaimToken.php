<?php

namespace App\Services\Campaign;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Protection of the claim form on the session-less portal (ADR-0018 §8), instead of a session
 * and CSRF token:
 *
 * - the offer page sets a random HttpOnly nonce cookie (path /r/{slug}, SameSite=Lax) and puts
 *   a signed token in the form: HMAC(restaurant, offer, expiry, random id, nonce);
 * - the POST must carry the token, the same nonce cookie (so another site cannot forge the
 *   form), and an Origin or Referer of this site; the token expires after 15 minutes and
 *   works once (its random id is remembered in the cache until it expires).
 */
final class ClaimToken
{
    public static function nonce(): string
    {
        return Str::random(32);
    }

    public static function isWellFormedNonce(mixed $nonce): bool
    {
        return is_string($nonce) && preg_match('/^[A-Za-z0-9]{32}$/', $nonce) === 1;
    }

    public static function issue(int $tenantId, string $campaignPublicId, string $nonce): string
    {
        $payload = self::encode(json_encode([
            't' => $tenantId,
            'c' => $campaignPublicId,
            'e' => now()->addMinutes((int) config('campaigns.claim_token_minutes', 15))->getTimestamp(),
            'r' => Str::random(20),
        ], JSON_THROW_ON_ERROR));

        return $payload.'.'.self::sign($payload, $nonce);
    }

    /**
     * Checks the token and spends it. Returns null when valid, otherwise "invalid", "expired"
     * or "used".
     */
    public static function consume(mixed $token, int $tenantId, string $campaignPublicId, mixed $nonce): ?string
    {
        if (! is_string($token) || ! self::isWellFormedNonce($nonce) || preg_match('/^[A-Za-z0-9_\-]{20,400}\.[a-f0-9]{64}$/', $token) !== 1) {
            return 'invalid';
        }
        [$payload, $signature] = explode('.', $token, 2);
        if (! hash_equals(self::sign($payload, (string) $nonce), $signature)) {
            return 'invalid';
        }

        $data = json_decode((string) base64_decode(strtr($payload, '-_', '+/'), true), true);
        if (! is_array($data) || ($data['t'] ?? null) !== $tenantId || ($data['c'] ?? null) !== $campaignPublicId || ! is_int($data['e'] ?? null) || ! is_string($data['r'] ?? null)) {
            return 'invalid';
        }
        if ($data['e'] < now()->getTimestamp()) {
            return 'expired';
        }

        $ttl = max(1, $data['e'] - now()->getTimestamp() + 60);

        return Cache::add('campaign-claim:'.$tenantId.':'.$data['r'], 1, $ttl) ? null : 'used';
    }

    private static function sign(string $payload, string $nonce): string
    {
        return hash_hmac('sha256', 'claim|'.$payload.'|'.$nonce, (string) config('app.key'));
    }

    private static function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
