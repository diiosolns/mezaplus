# Phase 12 handover

- **Base:** `main` @ `50a6bd0` (Phase 11 merged in PR #13; status and test fix in PRs #14 and #15)
- **Branch:** `phase/12-qa-pilot` (head SHA reported at Gate A and in the PR)
- **Status:** ready for review. Not pushed, not merged, not deployed. The pilot has not started.

Phase 12 is the last phase of the SRS delivery plan. After it is merged, the MVP is complete in code. Going live
depends on the owner items in docs/pilot/blockers.md.

## Completed
- **Two-step sign-in (TOTP):**
  - authenticator app with 10 single-use recovery codes;
  - optional for restaurant staff, required for platform users;
  - audited reset on the platform user page, and `php artisan mezaplus:two-factor:reset {email} --reason=` as a
    last resort.
- **Backups:**
  - daily database, image and manifest backup (14 days, newest 3 always kept);
  - weekly restore check into a separate database;
  - `backup:run`, `backup:list` and `backup:verify` commands;
  - backups card on **/platform/health**.
- **Logs:** e-mails, phones, tokens and secrets are redacted; daily files are kept 14 days; the health page shows
  errors from the last 24 hours.
- **Browser security:**
  - nonce-based CSP, enforced on the portal, marketing and staff areas (staff enforcement followed a clean 175-page
    browser pass; `MEZAPLUS_CSP_STAFF_MODE=report` relaxes it);
  - report endpoint;
  - `TRUSTED_PROXIES`;
  - inline handlers removed;
  - asset compression and caching.
- **Operations:** the scheduler starts the queue worker without overlap, so one cron entry is enough.
- **QA:**
  - SRS traceability review;
  - cross-tenant sweep of 54 record routes;
  - concurrency tests for two-step codes;
  - axe WCAG 2.1 AA (18 pages);
  - query counts;
  - production-mode staging rehearsal: install, upgrade, backup, restore check, rollback and roll-forward.
- **Documents:**
  - cPanel runbook;
  - operations guides (backups, monitoring, retention, incident response);
  - EN/SW quick guides for restaurants and the platform (Swahili pending native review);
  - admin guide;
  - pilot kit (readiness report, blockers B1–B14, checklist, training, acceptance sign-off, release notes);
  - ADR-0022.

Details: implementation.md, test-report.md, ADR-0022.

## Fixed during QA
1. Accessibility findings:
   - header menus had no accessible name;
   - report tabs did not expose their state, and the table region could not be reached by keyboard;
   - two contrast failures;
   - customer links were empty when a customer had no name;
   - links in grey text were not underlined.
2. The private `local` disk was served by signed URL. It is no longer served (`serve => false`).
3. `BACKUP_KEEP_MIN` was a fixed value; it can now be set in `.env`.

## Dependencies introduced
None. Composer and npm lockfiles are unchanged. Backups use `mysqldump` if it is present; otherwise they use a PHP
export taken in one snapshot.

## Migration and rollback
1 additive migration, `2026_12_16_100100_add_two_factor_to_users` (4 nullable columns on `users`).
Upgrade and rollback steps are in docs/deployment.md, "Upgrading a Phase 11 installation to Phase 12". In short:
1. Back up.
2. Deploy and migrate.
3. Add the new `.env` keys.
4. Remove the separate `queue:work` cron.
5. Warn platform users that two-step sign-in will be required.
6. Create the restore-check database.
7. Run `backup:run` and `backup:verify`.

To roll back, run `php artisan migrate:rollback --step=1` and redeploy Phase 11. The rehearsal also tested a full
restore of the pre-upgrade backup.

## Open items for the owner
- **Larastan** (decision 1) could not be installed because the development environment refuses Composer downloads
  from GitHub. Choose one:
  - allow those downloads and add it in this branch; or
  - add it in a short CI-only follow-up.
- **Proposed traceability exceptions** (docs/requirements-traceability.md), to approve or reject:
  - privacy compliance cannot be certified without legal advice (B4);
  - real iPhone/Safari and Android testing will happen at the first pilot site.
- **Blockers B1–B14** (docs/pilot/blockers.md): hosting, SMTP, domain, legal, tax, payment gateway, SMS, pricing,
  Swahili review, real devices, off-site backups and the pilot restaurants.
- No production deployment and no live charges or messages without separate approval.

## Local verification
```bash
git checkout phase/12-qa-pilot
composer install && npm ci && npm run build
php artisan migrate
DB_USERNAME=... DB_PASSWORD=... php vendor/bin/phpunit       # expect OK (all tests)
php vendor/bin/phpunit tests/Feature/Security
php artisan backup:run && php artisan backup:verify          # needs BACKUP_VERIFY_DATABASE
php artisan serve
```

To try it by hand:
1. Sign in as a platform user. You are sent to set up two-step sign-in. Scan the code, enter a code, and save the
   recovery codes.
2. Sign out and sign in again. Enter a code, then try a recovery code once; it does not work a second time.
3. As a restaurant owner, go to **Account → Security** and turn two-step sign-in on and off.
4. **Platform → Health** shows the latest backup and the error count.
5. In the browser developer tools, every page has a `Content-Security-Policy` header and no CSP errors in the
   console.
