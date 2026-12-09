# ADR-0022: Quality assurance, security hardening, operations and pilot readiness

- Status: Accepted. The owner approved the 8 Phase 12 decisions on 2026-12-08 ("approved all"). Decision 1
  (Larastan) followed after the Phase 12 merge; see §9.
- Scope: SRS §12 (security and operational requirements), §13 (deployment and scheduled jobs), §14 (acceptance
  testing), §15 (pilot), §16 (outstanding decisions).

## Context

Phases 01–11 delivered the MVP modules. Before a pilot with 3–5 restaurants, SRS §12–§14 still asked for optional
owner MFA, automated database and media backups with restoration tests, error monitoring, a content security policy,
and evidence that migrations, deployment, rollback, both languages and mobile pages work on the target kind of host.
Hosting is cPanel without Redis or a persistent worker (ADR-0001). No new Composer or npm packages were wanted.

## Decision

1. **Two-step sign-in (TOTP).** RFC 6238 codes (SHA-1, 6 digits, 30-second steps, ±1 step) implemented in
   `App\Support\Security\Totp` without a package; `TwoFactorService` holds enrolment, challenge, recovery codes,
   disable and reset.
   - Optional for restaurant staff (Account → Security). **Required for every user with platform access**
     (`mezaplus.security.two_factor_required_for_platform`, default true): the `two-factor` middleware on the
     platform routes and on Livewire requests sends them to set it up at their next sign-in.
   - The secret is stored encrypted (`users.two_factor_secret`), confirmed with a first code before it counts.
     10 single-use recovery codes (`XXXXX-XXXXX`) are shown once and stored as HMAC-SHA256 hashes keyed with
     `APP_KEY`. A used code is removed; the last accepted time step is stored (`two_factor_last_step`) so a code
     cannot be replayed, under a row lock (tested concurrently on MySQL/MariaDB).
   - Sign-in: password first (existing throttling), then a pending sign-in in the regenerated session for 5 minutes;
     5 wrong codes end it; the challenge is throttled (5 per minute per pending account and IP).
   - Changing two-step settings needs a password confirmed in the last 15 minutes.
   - Reset by a platform user with `platform.users.manage` (not their own; only an owner can reset an owner), with a
     reason, audited as `platform.user.two_factor_reset`. Enabling and using a recovery code are audited too. A
     server command `mezaplus:two-factor:reset` is the last resort when no platform owner can reset an account.
2. **Backups.** `BackupService` writes a daily backup to `storage/backups/{YYYYmmdd-HHMMSS}/` (private, mode 0600):
   `database.sql.gz` (mysqldump with `--single-transaction`, or a PHP export in one consistent snapshot where
   mysqldump is missing), `media.zip` (restaurant images only), `manifest.json` (counts and SHA-256). Temporary
   tables (`sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`) are saved without rows. An `.incomplete`
   marker stays until the backup is finished. Kept 14 days, never fewer than the newest 3. Scheduled daily at 01:40
   (`backups:daily`, run in the scheduler process); `backup:run`, `backup:list`, `backup:verify` by hand.
   - Restore check: `backup:verify` restores a backup into a separate empty database (`BACKUP_VERIFY_DATABASE`),
     compares tables and rows and the checksums; weekly on Sundays at 05:10 when that database is configured.
   - Off-site: the host's own backups plus a manual monthly download (see docs/operations/backups.md). `APP_KEY` is
     kept separately from the backups: encrypted columns cannot be read without it.
   - `/platform/health` shows the newest backup, its size and counts, and warns when it is older than 26 hours.
3. **Logs and monitoring.** Daily log files kept 14 days (`LOG_DAILY_DAYS`). A Monolog processor
   (`RedactSensitiveData`) masks e-mail addresses, Tanzanian and international phone numbers, bearer tokens,
   `key=value` secrets, long tokens and sensitive context keys (password, code, token, secret, phone, email …), and
   turns exceptions into redacted text. `/platform/health` shows the number of errors in the last 24 hours and the
   latest five (already redacted). No external monitoring service.
4. **Browser security.** `SecurityHeaders` sends a Content-Security-Policy with a per-request nonce (Vite and
   Livewire use it): `default-src 'self'`, scripts only from the site and with the nonce, `object-src 'none'`,
   `base-uri 'self'`, `form-action 'self'`, `frame-ancestors 'self'`, reports to `POST /csp-report` (20 per minute
   per IP, logged). The customer portal gets no `'unsafe-eval'`; staff, platform and marketing pages keep it for
   Alpine/Livewire. Staff pages started in report-only mode and are **enforced** by default since the Phase 12
   browser pass found no violations (`MEZAPLUS_CSP_STAFF_MODE=report` switches back). All inline `onclick`,
   `onsubmit` and `onchange` handlers were replaced by `data-confirm` / `data-autosubmit` in `resources/js/forms.js`.
   - Trusted proxies come from `TRUSTED_PROXIES` (empty = none).
   - The private disk is no longer served by URL (`serve => false`): media and exports go through controllers that
     check access.
   - `public/.htaccess` compresses text responses and caches hashed build files for a year.
5. **Queue worker on cPanel.** The scheduler starts `queue:work database --stop-when-empty --max-time=50
   --timeout=40 --tries=3 --sleep=3` every minute with `withoutOverlapping` (`QUEUE_WORKER_FROM_SCHEDULER`, default
   true), so one cron entry is enough and two workers never overlap; `retry_after` (90 s) stays above the timeout.
   Correctness never depends on the worker: eligibility, expiry and limits are checked in the request.
6. **Staging.** A production-mode rehearsal on Apache + PHP-FPM with HTTPS in the development container (cPanel-like
   layout: releases, shared `.env` and `storage`, a `current` link): first install of `main` (Phase 11), upgrade to
   Phase 12 with a backup first, smoke tests, scheduler and worker, backup and restore check, rollback by restoring
   the pre-upgrade dump, and roll-forward. The real cPanel staging happens with the separately approved deployment.
7. **Guides.** English and Swahili guides for restaurant staff and platform administrators, a training plan, a pilot
   checklist and an acceptance sign-off sheet in `docs/guides` and `docs/pilot`. The Swahili texts were written by
   the development agent and are marked **pending native-speaker review**.
8. **Names that differ from the SRS.** Kept as built, recorded here instead of renamed (renaming jobs would change
   queued payloads and the `scheduled_task_runs` history):

   | SRS §13 name | Implemented as | Why |
   |---|---|---|
   | `ProcessSubscriptionExpiryJob` | `ProcessSubscriptionsJob` | Also issues renewal invoices and applies downgrades (ADR-0014). |
   | `SendQueuedNotificationsJob` | `SendOperationalNotificationJob` plus Laravel's queued mail and notifications | One job per message, sent after commit (ADR-0021 §19). |
   | `DatabaseBackupJob` (hosting dependent) | `DatabaseBackupJob` | Same name; runs in the scheduler process, not the queue. |
   | Laravel 12 | Laravel 13 | "Laravel 12 or supported compatible version" (ADR-0001). |

   Every other SRS job exists under its SRS name; `AggregateAnalyticsJob`/`GenerateDailyAnalyticsJob` and the cleanup
   jobs are listed in docs/deployment.md.
9. **Static analysis.** Larastan 3 at level 5 (`phpstan.neon`: `app`, `config`, `database`, `routes`) runs in the CI
   lint job. It was not in the Phase 12 PR because the development environment refuses Composer's archive downloads
   from GitHub; after the merge the owner approved the follow-up. The three new packages were installed locally from
   the same commits through `git` (the lock file pins those commits; CI downloads them normally).
   - The first run found 140 findings. 66 came from one generic return type in `BelongsToTenant`, 10 from
     one-line doc comments PHPStan could not read; the rest were redundant `?->`/`??`, too-narrow doc types,
     unreachable `=== false` checks after `CarbonImmutable::createFromFormat` (Carbon 3 returns `null` or throws;
     every caller validates the format first, so no user could trigger the exception), and helper methods that read
     the database being treated as pure (`@phpstan-impure`).
   - Fixed in code, not in a baseline. One documented exception in `phpstan.neon`: `BillingCycle` has one case, so
     the cycle comparison in `SubscriptionPlan::priceFor()` is always true today; it stays for a future cycle.

## Consequences

- Rotating `APP_KEY` makes two-step secrets and recovery codes unreadable (as well as customer contacts and
  vouchers, ADR-0018/0019): every user with two-step sign-in would need a reset. Never rotate it without a plan.
- Losing the phone and all recovery codes needs a platform reset. When no other platform owner can do it, `php artisan
  mezaplus:two-factor:reset {email} --reason="…"` on the server turns it off (audited as a system action; identity
  checked offline first, docs/operations/incident-response.md).
- Backups on the same server are not off-site; the monthly manual download is an owner duty until the host offers
  more.
- The PHP export fallback is slower than mysqldump and meant for small databases; the health page shows which method
  ran.
- Adding new front-end code with inline scripts or handlers breaks under the enforced policy; use `report` mode first.
- Compliance with the Tanzania Personal Data Protection Act 2022, promotional-competition rules, tax and payment
  regulation is **not certified** by this work (docs/pilot/blockers.md).
