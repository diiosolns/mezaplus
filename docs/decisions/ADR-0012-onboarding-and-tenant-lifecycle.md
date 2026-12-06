# ADR-0012: Onboarding and tenant lifecycle

**Status:** Accepted (owner approved Phase 02 decisions 1–4 and 7–10, 2026-12-06).

## Context
SRS §03: register, approve, activate, suspend and archive restaurants; onboarding creates "defaults, owner membership,
permissions, primary branch and draft menu atomically in a database transaction". Plans and trials arrive in Phase 04.

## Decision
- **Self-service registration** at `/register` (guests create their owner account; signed-in users add a restaurant).
  New restaurants start **pending** when `TENANCY_REQUIRES_APPROVAL=true` (default) and active otherwise.
  Platform-created restaurants are active immediately (creation by the platform is the approval).
- **Pending** restaurants: the owner may open the dashboard (`tenant.active:setup`) to prepare it; other members are
  blocked; nothing is public. **Suspended**/**archived**: workspace blocked for everyone with an explanatory 403 page.
- **Transitions:** pending → active | archived; active → suspended | archived; suspended → active | archived;
  archived is final. Suspending/archiving requires a reason. Validated against the row locked with
  `SELECT … FOR UPDATE`; each change is audited (`tenant.status_changed`) and raises `TenantStatusChanged` after commit.
- **Email verification** is required before entering `/app/{tenant}` (route middleware `verified`).
- **Slugs:** 3–50 characters, lowercase letters/digits/single hyphens, not starting/ending with a hyphen, not reserved
  (`config/tenancy.php`), globally unique (`tenants_slug_uq` decides races). Slugs are the public menu address, so they
  are not editable in Phase 02.
- **Atomic onboarding** (`TenantRegistrationService`): owner (when new), tenant, settings
  (`onboarding.plan_intent = trial`, `onboarding.source`, `onboarding.registered_by`, `onboarding.checklist_dismissed`),
  owner membership + system Owner role, primary branch ("Main Branch"/"Tawi Kuu"), draft menu ("Main Menu"/"Menyu Kuu"),
  audit row — one transaction. `TenantRegistered` (notify platform), the verification email (self-service) and the
  "set your password" link (platform-created owner) are dispatched only after commit.
- **Platform-created restaurants:** existing user by email becomes owner; a new email gets an unverified account with a
  random unusable password and a password-reset ("set your password") link.

## Consequences
- No plan/subscription is created yet: Phase 04 reads `onboarding.plan_intent` to start the trial.
- Archived restaurants keep their data (no deletes); restore needs a future decision.
