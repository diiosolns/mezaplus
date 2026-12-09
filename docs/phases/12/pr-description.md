# Phase 12: QA, security hardening, deployment runbook and pilot readiness

This PR implements MezaPlus Phase 12 (QA, deployment and pilot readiness) per SRS v1.0 §12–§16.
- **Base:** `main` @ `50a6bd0`.
- **Decisions:** recorded in ADR-0022. The owner approved all 8, including the SRS job-name differences.

## Summary
- **Two-step sign-in (TOTP):**
  - 10 single-use recovery codes;
  - replay protection under a row lock;
  - a 5-minute pending sign-in with 5 attempts, plus `throttle:two-factor`;
  - optional for restaurant staff, required for platform users (`two-factor` middleware on the platform routes and
    Livewire);
  - audited resets on the platform user page and with `mezaplus:two-factor:reset`.
- **Backups:**
  - `BackupService` with a daily job: database (mysqldump, or a PHP export in one snapshot), images, a manifest with
    checksums, private files, 14 days kept and the newest 3 always kept;
  - a weekly restore check into a separate database;
  - `backup:run`, `backup:list` and `backup:verify`;
  - a health page card.
- **Logs:** redaction on the `single` and `daily` channels; 14-day daily files; errors of the last 24 hours on
  **/platform/health**.
- **Browser security:**
  - nonce-based CSP on every area (portal without `unsafe-eval`; staff enforced after a clean 175-page browser pass);
  - `POST /csp-report`;
  - `TRUSTED_PROXIES`;
  - 22 inline handlers replaced by `data-confirm`/`data-autosubmit`;
  - gzip and immutable caching of hashed assets;
  - the private disk is no longer served.
- **Operations:** the scheduler runs the queue worker without overlap, so one cron entry is enough.
- **Accessibility:** fixes from an axe WCAG 2.1 AA pass (menu names, tab state, keyboard access, contrast, empty
  links, underlined links).
- **Documents:**
  - cPanel runbook with upgrade and rollback;
  - docs/operations (backups, monitoring, retention, incident response);
  - EN/SW quick guides (Swahili pending native review);
  - admin guide;
  - docs/pilot (readiness report, blockers B1–B14, checklist, training, acceptance sign-off, release notes);
  - traceability matrix §12–§16.
- **Schema:** 1 additive migration (4 nullable two-step columns on `users`). No new dependencies.

## Evidence
- **`phpunit`:** **OK (690 tests, 9,393 assertions)** on MariaDB 10.11, random order (seed 1796800309), no skips. 30 new tests:
  - `TwoFactorTest`
  - `TwoFactorConcurrencyTest`
  - `HardeningTest`
  - `BackupTest`
  - `CrossTenantSweepTest` (54 record routes, all 403/404)
- **Other checks:** Pint clean; `composer validate` OK; Composer and npm audits clean; `npm run build` OK; lockfiles
  unchanged.
- **Browser:**
  - 175 pages with the CSP enforced and no violations;
  - axe: 18 pages clean;
  - 5–51 queries per page;
  - Pixel 7 walkthrough in English and Swahili.
- **Production-mode staging** (Apache, PHP-FPM, HTTPS):
  - install, then upgrade from Phase 11 (2.0 s switch);
  - security headers, compression and caching;
  - sensitive paths return 404;
  - two-step sign-in forced for platform users;
  - concurrent `schedule:run` runs one worker;
  - `backup:run` and `backup:verify` OK;
  - redaction seen in production logs;
  - restore-based rollback and roll-forward.

  Evidence is in `docs/phases/12/evidence/staging-rehearsal.txt`.
- Full report: docs/phases/12/test-report.md.

## Upgrade note
1. Back up the database and `APP_KEY`.
2. Deploy, then run `php artisan migrate --force`.
3. Add the new `.env` keys from `.env.example`, then run `php artisan optimize`.
4. **Remove the separate `queue:work` cron.**
5. Tell platform users that two-step sign-in will be required.
6. Create the restore-check database, then run `backup:run` and `backup:verify`.

Details: docs/deployment.md.

## Not done / for the owner
- **Larastan** (decision 1): blocked by the development environment, which refuses Composer downloads from GitHub.
  It needs an owner choice and is not worked around.
- **Proposed traceability exceptions:**
  - privacy compliance is not certified (B4);
  - real iPhone/Safari testing will happen at the pilot.
- **Real cPanel staging:** at the approved deployment (decision 6).
- **Pilot blockers B1–B14:** see docs/pilot/blockers.md.

## Risks
- Platform users must have an authenticator app before the upgrade.
- With the staff CSP enforced, a browser extension or a future inline script could break a page. Setting
  `MEZAPLUS_CSP_STAFF_MODE=report` relaxes it without a deploy.
- Off-site backup copies are a manual monthly task.
- MySQL 8.0 and PHP 8.4 are tested only in CI. Safari is not tested.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_011mrd7brQZL2ovXrDYbacDT
