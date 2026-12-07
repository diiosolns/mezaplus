<?php

/*
|--------------------------------------------------------------------------
| Tenancy (SRS §02, §03)
|--------------------------------------------------------------------------
|
| Path-based tenancy: restaurant workspaces live under /app/{tenant} and the public
| portal under /r/{tenant}, where {tenant} is the restaurant slug. One shared database;
| every tenant-owned row carries tenant_id (ADR-0011).
|
*/

return [

    'registration' => [
        // Self-service restaurant registration at /register.
        'enabled' => (bool) env('TENANCY_REGISTRATION_ENABLED', true),

        // When true, self-registered restaurants start as "pending" and a platform
        // administrator approves them. Owners can sign in and prepare the restaurant
        // (dashboard only) while pending; public pages stay unavailable.
        'requires_approval' => (bool) env('TENANCY_REQUIRES_APPROVAL', true),

        // Plans arrive in Phase 04: onboarding only records the owner's intent.
        'default_plan_intent' => 'trial',
    ],

    'slug' => [
        'min' => 3,
        'max' => 50,
        'pattern' => '/^[a-z0-9](?:[a-z0-9]|-(?=[a-z0-9]))*$/',

        // Words that would collide with application routes or be misleading.
        'reserved' => [
            'about', 'account', 'admin', 'api', 'app', 'assets', 'build', 'contact', 'demo',
            'docs', 'faq', 'features', 'help', 'livewire', 'login', 'logout', 'mail',
            'mezaplus', 'platform', 'pricing', 'q', 'r', 'register', 'root', 'storage',
            'support', 'system', 'up', 'www',
        ],
    ],

    'business_types' => ['restaurant', 'cafe', 'bar', 'fast_food', 'bakery', 'hotel', 'other'],

    // Session key remembering the restaurant a member last opened (convenience only;
    // the URL is always the source of truth for tenant context).
    'session_key' => 'tenancy.current_tenant',

    /*
    | Employee invitations (ADR-0013): single-use tokens, stored hashed, valid for
    | `ttl_days`; re-sending issues a new token at most `max_sends` times in total and
    | not more often than every `resend_cooldown_seconds`.
    */
    'invitations' => [
        'ttl_days' => (int) env('TENANCY_INVITATION_TTL_DAYS', 7),
        'max_sends' => 5,
        'resend_cooldown_seconds' => 60,
    ],
];
