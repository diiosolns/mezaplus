# Phase 12 test report

## Environment
- Ubuntu 24.04 container, PHP 8.3.6 (CLI and PHP-FPM 8.3), Node 22.23 / npm 10.9, Composer 2.
- MariaDB 10.11.14 (local) with these databases:
  - `mezaplus_testing` for the test suite;
  - `mezaplus_backup_verify` for restore checks;
  - `mezaplus` for local development (fictitious demo data, upgraded to Phase 12);
  - disposable upgrade and install databases (`mezaplus_up01/06/10/11`, `mezaplus_fresh12`), dropped afterwards;
  - `mezaplus_staging` for the rehearsal.
- Apache 2.4 with `mod_ssl` (self-signed certificate) and `proxy_fcgi` to PHP-FPM, `.htaccess` enabled, for the
  production-mode staging rehearsal.
- Chromium and Playwright (desktop 1366×860; Pixel 7 emulation); axe-core 4.14 for accessibility.
- No real e-mail or SMS was sent (mailer `log`); no external service was called; no production system was touched.
- Dates: 2026-12-08 and 2026-12-09.

Test command (rows 3, 5 and 17):
```bash
DB_USERNAME=... DB_PASSWORD=... DB_HOST=127.0.0.1 PAO_DISABLE=1 php vendor/bin/phpunit --order-by=random
```

## Commands and results
| # | Command | Exit | Result |
|---|---|---|---|
| 1 | New test classes during development (`tests/Feature/Security`, `tests/Feature/Operations`) | 1 → 0 | Fixed along the way: wrong factory password and platform URL in the two-step tests; POST after password confirmation cannot be replayed (changes now check confirmation freshness themselves); `platform_settings` column names in the backup test; the CSP report route needed `routes/customer.php` (Laravel 13's `PreventRequestForgery`); `TrustProxies::at([])` instead of `null`; the phone redaction matched dates (tightened). |
| 2 | Full suite, first run with Phase 12 code | 1 | 687 tests, 2 failures: missing Swahili strings (`TranslationCoverageTest`) and the scheduled-task count in `PlatformOperationsTest`; both fixed. A second run still had the count failure; fixed. |
| 3 | Full suite after the QA fixes, seed 1796766234 | 0 | **OK, 689 tests, 9,374 assertions, 1 skipped** (the happy-hour test skips when its window would cross midnight; it ran at 00:50 EAT) |
| 4 | `vendor/bin/pint --test` | 0 | passed |
| 5 | `php vendor/bin/phpunit tests/Feature/Security/TwoFactorTest.php` (after adding `mezaplus:two-factor:reset`) | 0 | OK (11 tests, 213 assertions) |
| 6 | `composer validate --strict`; `composer audit --locked`; `npm audit --omit=dev` | 0 | valid; no advisories; 0 vulnerabilities |
| 7 | `git diff 50a6bd0 -- composer.json composer.lock package.json package-lock.json` | 0 | no changes (no new packages) |
| 8 | `composer require --dev larastan/larastan` | 1 | **Blocked:** GitHub archive downloads answer 403 in this environment. Reverted `composer.json`/`composer.lock`; not worked around (ADR-0022 §9). |
| 9 | `npm run build` | 0 | OK (CSS 1,025 KB / 145 KB gzip; JS 206 KB / 61 KB gzip) |
| 10 | **Fresh install** on a disposable database: `migrate --force`, `db:seed --class=ProductionSeeder --force` twice, `migrate:reset --force`, `migrate --force` | 0 | 100 tables; seeding idempotent (67 permissions, 3 plans); reset left only `migrations`; re-migrate 0 pending |
| 11 | **Upgrades** from release copies of Phases 01, 06 and 10 (11, 59 and 89 tables) to the current code | 0 | 100 tables, 0 pending. Limitation: the old releases ran with the current `vendor/` autoloader, so the Phase 01 seed failed on its own schema (expected) — the schema upgrade itself is what was tested |
| 12 | **Upgrade of a copy of the Phase 11 development database** + `loyalty:reconcile`, `migrate:rollback --step=1`, `migrate` | 0 | counts kept (3 restaurants, 9 users, 4 customers, 9 ledger rows, 1,851 analytics rows); reconcile 0 differences; rollback and re-migrate OK |
| 13 | `CrossTenantSweepTest` with `SWEEP_REPORT=1` | 0 | 54 workspace requests with another restaurant's ids: all 403/404; portal records of A under B's address: 404 |
| 14 | Browser walkthrough with the CSP **enforced on staff pages** (`MEZAPLUS_CSP_STAFF_MODE=enforce`, two-step required) | 0 | 175 pages (90 owner, 45 platform, 40 portal on Pixel 7). No CSP violation, no page error. Checked: reports modal, `data-autosubmit`, `data-confirm` (dialog asked, cancel stays), Livewire round trip (200), platform enrolment, challenge (wrong code refused), menu search, Swahili feedback, offer claim. First attempts failed on script selectors (the language switcher's submit button), not on the app. |
| 15 | axe-core WCAG 2.1 A/AA on 18 pages (6 portal on Pixel 7, 4 guest, 8 staff) | 0 | First run: 7 rule types failed (label-content-name-mismatch on header menus, aria-required-children/listitem on report tabs, scrollable-region-focusable, color-contrast ×2, link-name, link-in-text-block). All fixed; second run: **no violations**. Light mode only. |
| 16 | Page weight and query counts (demo data) | 0 | Portal pages 6–14 requests, 0.6–0.75 s locally; stylesheet 1 MB uncompressed (fixed in `.htaccess`: gzip + year-long cache, verified on Apache). Queries per page 5–51, ≤25 ms database time; no per-row repetition seen (demo lists are small). |
| 17 | Full suite, **final code**, seed 1796799868 | 0 | **OK (690 tests, 9,394 assertions)**, 4 min 0 s, no skips |
| 17b | Full suite after the console reset command and documents (commit for Gate A), seed 1796800309 | 0 | **OK (690 tests, 9,393 assertions)**, 3 min 53 s, no skips (assertion count varies with random data) |
| 18 | Staging rehearsal (production mode, Apache + PHP-FPM + HTTPS) | 0 | see below and `evidence/staging-rehearsal.txt` |

## Staging rehearsal (2026-12-09)
| Step | Result |
|---|---|
| Release A (`main` @ `50a6bd0`, Phase 11): `composer install --no-dev --optimize-autoloader`, `npm run build`, `key:generate` once, `migrate --force`, `ProductionSeeder`, `storage:link`, `optimize:clear`, `optimize` | all exit 0; 47 migrations |
| Platform owner created; restaurant registered through HTTPS; e-mail verified; approved on the platform | session cookies `Secure`, `HttpOnly`, `SameSite=Lax`; pages 200 |
| Upgrade to release B (`74a09b8`): `down`, manual mysqldump + media archive (A has no backup command), switch `current`, `migrate --force` (1 migration), seed, `optimize`, `up` | 503 during maintenance, 200 after; data counts unchanged |
| HTTP smoke on B | HSTS, CSP (nonce), `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy` present; gzip on HTML and CSS; `Cache-Control: public, max-age=31536000, immutable` on hashed assets; `/.env`, `/composer.json`, `/vendor/autoload.php`, `/storage/app/private/x` → 404; no stack trace on errors |
| Browser on B | restaurant pages 200; platform owner forced to `/account/security`, enrolled, `/platform` opens; wrong code refused, right code signs in; no console or CSP errors |
| Scheduler and worker | `schedule:list` shows 17 entries incl. `backups:daily`, `backups:verify`, the worker; two `schedule:run` at the same moment ran the worker and each task **once**; `retry_after` 90 > timeout 40 |
| Backups | `backup:run` (mysqldump, 100 tables) and `backup:verify` passed; manifest 470 rows = 434 restored + 36 rows of tables saved without rows; health page shows the backup (EAT) |
| Log redaction in production | e-mail, phone, token, password and exception message masked |
| Rollback | `down`, restore pre-upgrade dump, switch to A, `optimize`, `up`: 47 migrations, no two-step columns, A's pages and platform sign-in work |
| Roll-forward | maintenance window 2.0 s; `backup:run` and `backup:verify` passed; `about`: production, debug OFF |

## Not run here
- **MySQL 8.0 and PHP 8.4**: the CI matrix runs them after push (including the lock-wait concurrency tests).
- **Larastan** (row 8).
- **The real cPanel host**, real SMTP delivery, real domain and certificate (approved exception, decision 6).
- **Safari / iPhone and real Android phones**; dark-mode accessibility.
- The `migrate:rollback` path on staging (rehearsed on the development database copy, row 12).

## New test classes (30 tests)
| Class | Tests | Covers |
|---|---|---|
| `TwoFactorTest` | 11 | RFC 6238 vectors, drift and replay; turning it on stores the secret encrypted; changes need a recent password confirmation; sign-in asks for the code after the password; a recovery code works once; five wrong codes end the pending sign-in and it expires; a wrong password never reaches the second step; a restaurant owner may turn it off and renew codes; platform users must enrol and cannot turn it off; the support reset is audited and limited by role; the console reset needs a reason and is audited |
| `TwoFactorConcurrencyTest` | 1 | Real engine, two connections: the same code cannot be accepted twice at once (row lock, replay step) |
| `HardeningTest` | 8 | Portal policy enforced without eval and scripts carry the nonce; staff pages report or enforce as configured, marketing enforced; a controller's own policy is kept and the switch turns it off; **no view has inline event handlers or scripts without a nonce**; CSP reports accepted without a token and logged briefly; logs mask contacts, tokens and secrets; forwarded headers count only from trusted proxies; the queue worker is scheduled once with `retry_after` above the timeout |
| `BackupTest` | 8 | The PHP export is restored with the same rows and media; restored values and generated columns are identical; mysqldump backups restore; a damaged or altered backup fails the check; the check never restores into the application database; old backups are pruned but the newest kept; the job records its run and the health page shows the backup; the backup folder is never served |
| `CrossTenantSweepTest` | 2 | Every workspace GET route with record parameters, with another restaurant's ids; portal records under another restaurant's address |

## Acceptance criteria (Phase 12)
| Criterion | Evidence |
|---|---|
| Full suite and CI pass | rows 3, 17; CI runs after push (Gate A) |
| SRS traceability complete or approved exceptions | docs/requirements-traceability.md (§12–§16 rows; one approved and two proposed exceptions, B4 and real devices) |
| Staging smoke and restore evidence | staging table above, `evidence/staging-rehearsal.txt` |
| Deployment and rollback rehearsed | staging: install, upgrade, restore-based rollback, roll-forward |
| Pilot readiness report | docs/pilot/readiness-report.md |
| Real pilot acceptance | **not possible here**: needs real restaurant owners (docs/pilot/acceptance-signoff.md) |
