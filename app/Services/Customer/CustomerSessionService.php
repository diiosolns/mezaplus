<?php

namespace App\Services\Customer;

use App\Models\Customer\Customer;
use App\Models\Customer\CustomerSession;
use App\Models\Tenancy\Tenant;
use Illuminate\Support\Str;

/**
 * Signed-in customers on the portal (SRS §09.3 "authorized customer sessions", ADR-0019 §5).
 *
 * The cookie holds a 64-character random token; only its SHA-256 is stored. A session belongs
 * to one restaurant (tenant_id, and the cookie path /r/{slug}); a token presented at another
 * restaurant finds nothing. Every successful verification starts a new session and ends the
 * browser's previous one (rotation). Sessions end after `idle_days` without use, at
 * `absolute_days`, on sign-out, when the customer is blocked or erased.
 */
class CustomerSessionService
{
    /** last_used_at is written at most this often (seconds), to keep page views cheap. */
    private const TOUCH_EVERY = 300;

    public function start(Tenant $tenant, Customer $customer, ?string $previousToken = null): string
    {
        if ($previousToken !== null) {
            $this->end($tenant, $previousToken);
        }

        $token = Str::random(64);
        $now = now();
        $session = new CustomerSession;
        $session->forceFill([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'token_hash' => self::hash($token),
            'created_at' => $now,
            'last_used_at' => $now,
            'expires_at' => $now->copy()->addDays((int) config('customers.session.absolute_days', 90)),
        ])->save();

        $customer->forceFill(['last_seen_at' => $now])->save();

        return $token;
    }

    /** The signed-in, active customer for this token at this restaurant, or null. */
    public function resolve(Tenant $tenant, mixed $token): ?Customer
    {
        if (! self::isWellFormed($token)) {
            return null;
        }

        $session = CustomerSession::acrossTenants()->where('tenant_id', $tenant->id)
            ->where('token_hash', self::hash((string) $token))->whereNull('revoked_at')->first();
        $now = now();
        if ($session === null || $session->expires_at->lte($now)
            || $session->last_used_at->lt($now->copy()->subDays((int) config('customers.session.idle_days', 30)))) {
            return null;
        }

        $customer = Customer::acrossTenants()->where('tenant_id', $tenant->id)->whereKey($session->customer_id)->first();
        if ($customer === null || ! $customer->isActive()) {
            return null;
        }

        if ($session->last_used_at->lt($now->copy()->subSeconds(self::TOUCH_EVERY))) {
            CustomerSession::acrossTenants()->whereKey($session->id)->update(['last_used_at' => $now]);
            Customer::acrossTenants()->whereKey($customer->id)->update(['last_seen_at' => $now]);
        }

        return $customer;
    }

    public function end(Tenant $tenant, mixed $token): void
    {
        if (self::isWellFormed($token)) {
            CustomerSession::acrossTenants()->where('tenant_id', $tenant->id)->where('token_hash', self::hash((string) $token))
                ->whereNull('revoked_at')->update(['revoked_at' => now()]);
        }
    }

    /** Signs the customer out everywhere (blocked, erased). */
    public function endAll(Customer $customer): int
    {
        return CustomerSession::acrossTenants()->where('tenant_id', $customer->tenant_id)->where('customer_id', $customer->id)
            ->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    public static function isWellFormed(mixed $token): bool
    {
        return is_string($token) && preg_match('/^[A-Za-z0-9]{64}$/', $token) === 1;
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
