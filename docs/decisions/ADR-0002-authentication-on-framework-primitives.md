# ADR-0002: Authentication on Laravel primitives, no starter kit

**Status:** Accepted (owner approved 2026-12-06).

## Context
Starter kits either bring Tailwind/React/Vue (Breeze, Laravel 13 starter kits) or, in the case of Fortify 1.44,
pull a pre-1.0 `laravel/passkeys` dependency. MezaPlus needs Tabler UI, English/Swahili and tenant-aware
extensions later (owner MFA, employee invitations).

## Decision
Implement login, logout, password reset, email verification and password confirmation with thin controllers
over Laravel's own session guard, password broker, `MustVerifyEmail`, signed URLs and `RateLimiter`.
Business rules live in `AuthenticationService`/`ProfileService`. Public registration is deferred to Phase 02
(restaurant onboarding); the first platform account is created with `mezaplus:create-platform-admin`.

Security properties: 5 failures per email+IP per minute then lockout plus 10/min/IP route throttle; session
regeneration on login and invalidation on logout; enumeration-safe reset responses; inactive accounts refused
(and signed out mid-session); password policy min 10 with letters and numbers (optional HIBP check); email change
forces re-verification.

## Consequences
We own ~300 lines of auth code and its tests (all covered). MFA (SRS §12 "optional owner MFA") is a later addition.
