<?php

namespace App\Services\Qr;

use App\Enums\Tenancy\BranchStatus;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Billing\SubscriptionService;
use App\Support\Locales;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Context of a public customer page (SRS §02 TenantContext "public slug or QR token",
 * ADR-0017 §8–10): the restaurant (active, menu visible on its plan), the branch (from
 * ?branch=slug, or the only active branch) and the language (?lang=, the language cookie,
 * then the restaurant's default). The portal has no session.
 */
class PublicPortal
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionService $subscriptions,
    ) {}

    /** Active restaurant for the slug, with its context set; null for unknown or not active. */
    public function tenant(string $slug, string $source = 'public_slug'): ?Tenant
    {
        if (preg_match('/^[a-z0-9-]{1,50}$/', $slug) !== 1) {
            return null;
        }

        $tenant = Tenant::query()->where('slug', $slug)->first();
        if ($tenant === null || ! $tenant->isActive()) {
            return null;
        }

        $this->context->set($tenant, null, $source);

        return $tenant;
    }

    public function enter(Tenant $tenant, string $source): void
    {
        $this->context->set($tenant, null, $source);
    }

    /** Whether the plan lets customers see the menu (restricted mode, ADR-0014). */
    public function visible(Tenant $tenant): bool
    {
        return $this->subscriptions->publicMenuVisible($tenant);
    }

    public function branch(Request $request, Tenant $tenant): ?Branch
    {
        $slug = $request->query('branch');
        $active = Branch::query()->where('status', BranchStatus::Active->value);

        if (is_string($slug) && preg_match('/^[a-z0-9-]{1,60}$/', $slug) === 1) {
            $branch = (clone $active)->where('slug', $slug)->first();
            if ($branch !== null) {
                return $branch;
            }
        }

        $branches = $active->limit(2)->get();

        return $branches->count() === 1 ? $branches->first() : null;
    }

    public function locale(Request $request, Tenant $tenant): string
    {
        $cookie = (string) config('qr.locale_cookie');
        $requested = $request->query('lang');

        if (is_string($requested) && Locales::isSupported($requested)) {
            Cookie::queue(Cookie::make($cookie, $requested, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'lax'));
            $locale = $requested;
        } else {
            $stored = $request->cookie($cookie);
            $locale = is_string($stored) && Locales::isSupported($stored) ? $stored
                : (Locales::isSupported($tenant->locale) ? $tenant->locale : 'en');
        }

        app()->setLocale($locale);

        return $locale;
    }

    /**
     * Query parameters that keep the branch in every link.
     *
     * @return array<string, string>
     */
    public static function query(?Branch $branch): array
    {
        return $branch !== null ? ['branch' => $branch->slug] : [];
    }
}
