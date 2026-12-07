# Phase 03: Employees, roles and branch access

Implements MezaPlus Phase 03 per SRS v1.0 §§02–03, 07.2–07.3, 08–10, 12. Base: `main` @ `ea5a236`. Decisions are
recorded in ADR-0013 (owner approved all 11).

## Summary
- **Employees:**
  - Invite by email or add directly. An existing account joins at once; a new email gets an account and a
    set-password link.
  - Edit roles, branch access and details; deactivate or reactivate. Access is revoked on the member's next
    request.
  - The list has search and filters.
- **Invitations:**
  - The 32-byte token is stored only as SHA-256 and expires after 7 days (`TENANCY_INVITATION_TTL_DAYS`).
  - It is single-use under a row lock and bound to the invited email. The new-account page fixes the email and
    verifies it.
  - Re-send replaces the token (cool-down and limit); invitations can be revoked.
  - Acceptance re-checks the inviter's current authority.
  - The email is queued and encrypted. The invitation page sends no-referrer and no-store headers.
- **Access model:**
  - `branch_scope` all/selected with `membership_branches` (composite tenant FKs).
  - `tenant.permission:` and `tenant.branch` middleware; branch-aware `TenantAccessService::can()`.
  - Policies for memberships, roles, branches, invitations and users.
- **No privilege escalation** (`AccessAuthority`, enforced in the services and the policies):
  - roles and branches only within the actor's own authority;
  - only members below the actor, never the owner or oneself;
  - custom roles only from held permissions;
  - `subscription.manage` is owner-only.
- **Single owner:**
  - Transfer requires the password plus the typed slug, takes a tenant row lock, and makes the old owner a Manager.
  - The last owner can never be deactivated or demoted.
- **Custom roles:** create, edit, clone system roles; delete only when unused. Basic branch CRUD with
  primary-branch rules.
- **Platform → Users:**
  - Support views; Owner and Administrator suspend or reactivate (never themselves or a platform Owner).
  - Only Owners grant or revoke platform roles.
  - New codes `platform.users.view/manage` and `platform.roles.manage`.
- **Migrations:** 5 additive migrations, with backfill: existing memberships get `all` branches. Every access change
  is audited. Swahili for all new screens and emails.

## Evidence
- `phpunit`: **OK (344 tests, 2577 assertions)** on MariaDB 10.11 (89 new). Random order ×3 also OK.
- Pint clean; `composer validate --strict` OK; Composer and npm audits clean; `npm run build` OK.
- Throwaway DB:
  - migrate and seed: 56 permissions;
  - rolling back the 5 migrations works;
  - upgrade from Phase 02 data: backfill verified, seeder idempotent;
  - `route:cache` and `config:cache` OK.
- Screenshots: `docs/phases/03/screenshots/` (16). Full report: `docs/phases/03/test-report.md`.

## Upgrade note
After deploying, run `php artisan migrate --force` and `php artisan db:seed --class=ProductionSeeder --force`.
Invitation emails are queued, so the queue cron must run.

## SRS deviations for review (ADR-0013)
1. Added columns:
   - `tenant_memberships`: `public_id`, `branch_scope`, `deactivated_at/by`;
   - `roles.public_id`;
   - `employee_profiles.phone`;
   - invitation tracking columns and the generated `pending_email`.
2. Single-owner model with transfer.
3. A completed password reset marks the email verified.
4. Middleware aliases `tenant.permission` and `tenant.branch`.

## Not included
- Plans, billing and plan limits (Phase 04; prerequisites in handover.md).
- Branch hours, tables and profile (Phase 05).
- Phone-only staff accounts.
- Owner MFA (Phase 12).
- No deployment, no live messages or charges.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_011mrd7brQZL2ovXrDYbacDT
