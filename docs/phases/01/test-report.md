# Phase 01 test report

## Environment
- Ubuntu 24.04 container, PHP 8.3.6 (CLI), Composer 2.8.12, Node 22.23.5 / npm 10.9.9
- MariaDB 10.11.14 (local), databases `mezaplus_testing` (tests) and a throwaway `mezaplus_fresh` (clean install)
- Chromium + Playwright (pre-installed) for UI checks
- Date: 2026-12-06

## Commands and results

| # | Command | Exit | Result |
|---|---|---|---|
| 1 | `PAO_DISABLE=1 php vendor/bin/phpunit` (DB_HOST=127.0.0.1, MariaDB) | 0 | **OK (130 tests, 483 assertions)** in ~5 s |
| 2 | `vendor/bin/pint --test` | 0 | clean |
| 3 | `composer validate --strict` | 0 | valid |
| 4 | `composer audit --abandoned=ignore` | 0 | no advisories |
| 5 | `npm audit --omit=dev --audit-level=high` | 0 | 0 vulnerabilities |
| 6 | `npm run build` | 0 | built (CSS 1,024.8 kB / 147.2 kB gzip; JS 206.2 kB / 61.4 kB gzip) |
| 7 | Clean-room: export staged tree → `composer install`, `npm ci`, `npm run build`, `key:generate`, `migrate --force`, `db:seed --class=ProductionSeeder` ×2, `db:seed`, `pint --test`, `phpunit` | all 0 | 5 migrations ran; 2 settings rows, 0 users after 3 seed runs; 130 tests OK |
| 8 | `migrate:rollback --force` then `migrate --force` (throwaway DB) | 0 / 0 | all Phase 01 tables dropped (only `migrations` left) and recreated |
| 9 | Playwright script (desktop 1366×860 and iPhone 13) | 0 | see implementation.md UI evidence |

Earlier iterations (fixed before commit): 26 failures from Eloquent strict-mode missing attributes on new users
(model defaults added); 3 test-assertion errors (404 vs 405 on GET /logout, inline `<script>` false positive,
strict-mode mass-assignment exception); 1 PHPUnit data-provider warning. Visual defects fixed: platform sidebar
hidden by Tabler 1.8 layout rule, hero heading contrast, stale validation state.

## Coverage by test class
| Class | Focus | Positive | Negative | Authorization | Isolation |
|---|---|---|---|---|---|
| `Auth/LoginTest` | sign-in, regeneration, throttling, suspended, logout | ✔ | ✔ | ✔ | |
| `Auth/PasswordResetTest` | link, enumeration-safe, token, policy, throttle | ✔ | ✔ | | |
| `Auth/EmailVerificationTest` | notice, signed link, wrong hash, other user, resend throttle | ✔ | ✔ | ✔ | ✔ (cross-user) |
| `Auth/PasswordConfirmationTest` | confirm / wrong / guest | ✔ | ✔ | ✔ | |
| `Account/ProfileTest` | profile, email re-verify, uniqueness, password, throttle, preferences, mass-assignment | ✔ | ✔ | ✔ | |
| `Preferences/LocaleTest`, `ThemeTest` | switching, persistence, invalid values, Accept-Language, XSS-safe cookie | ✔ | ✔ | | |
| `Marketing/MarketingPagesTest` | 6 pages × EN/SW, indicative pricing, settings-driven contacts | ✔ | ✔ | | |
| `Marketing/InquiryFormTest` | store + notify, demo rules, honeypot, rate limit, locked type | ✔ | ✔ | ✔ | |
| `Platform/PlatformAccessTest` | guest, non-owner, owner, unverified, suspended, empty list | ✔ | ✔ | ✔ | ✔ (platform boundary) |
| `Platform/ContactSettingsTest` | update, validation, component-level authz, revoked mid-session | ✔ | ✔ | ✔ | |
| `Platform/PlatformSettingsServiceTest` | typed values, after-commit cache invalidation, fallback | ✔ | ✔ | | |
| `Errors/ErrorPagesTest` | 7 codes, localized 404, context links, no referer echo, debug off, maintenance | ✔ | ✔ | | ✔ (area links) |
| `Security/SecurityBoundaryTest` | headers, request id, no tenant/customer routes, platform middleware, throttles | ✔ | ✔ | ✔ | ✔ |
| `Console/CommandsTest` | admin creation, weak password, non-interactive refusal, contact command | ✔ | ✔ | | |
| `Database/SchemaAndSeedingTest` | InnoDB/utf8mb4, columns, unique indexes, ULIDs, UTC, idempotent seeding | ✔ | ✔ | | |
| `Unit/*` | Money, DisplayTime, ContactDetails, translation coverage | ✔ | ✔ | | |

## Limitations
- **Tenant/branch isolation and concurrency:** not applicable in Phase 01 (no tenant data or contended counters exist).
  Tests assert that no tenant/customer routes exist. Locking tests on MySQL start with the phases that introduce quotas
  and balances.
- **CI not yet executed on GitHub:** the workflow runs after the branch is pushed (Gate A). Locally only MariaDB 10.11
  was exercised; MySQL 8.0 runs first in CI.
- PHP 8.4 was not available locally; it is covered by the CI matrix.
- Real SMTP delivery was not tested (mail uses `log`/`array` drivers by design; no live messages).
- No automated accessibility audit yet; screenshots reviewed manually.
- Target cPanel host not yet verified (needs owner's hosting details).
