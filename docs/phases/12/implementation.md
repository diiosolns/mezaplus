# Phase 12 implementation

Decisions and invariants: ADR-0022. Commits on `phase/12-qa-pilot` (base `50a6bd0`):
`aaff580` (two-step sign-in, backups, log redaction, CSP), `74a09b8` (QA fixes, enforced staff CSP, sweep test), and
the documentation commit.

## Code
| Area | Files |
|---|---|
| Two-step sign-in | `app/Support/Security/Totp.php`, `app/Services/Access/TwoFactorService.php`, `app/Http/Controllers/Auth/{LoginController,TwoFactorChallengeController}.php`, `app/Http/Controllers/Account/SecurityController.php`, `app/Http/Middleware/EnsureTwoFactorEnrolled.php`, `UserController::resetTwoFactor`, `app/Console/Commands/TwoFactorReset.php`, `AuthenticationService` (split), `User` casts; views `auth/two-factor-challenge`, `account/security`, platform user page; migration `2026_12_16_100100_add_two_factor_to_users` |
| Backups | `config/backup.php`, `app/Services/Operations/BackupService.php`, `app/Jobs/Operations/{DatabaseBackupJob,VerifyBackupJob}.php`, commands `BackupRun`, `BackupList`, `BackupVerify`, `storage/backups/.gitignore`, schedule entries in `routes/console.php`, `config/operations.php` |
| Logs and health | `app/Support/Logging/RedactSensitiveData.php` (tap on `single`/`daily`), `app/Services/Operations/LogSummaryService.php`, `OperationsController::health`, `platform/health.blade.php` (backups, latest errors, stale alert) |
| Browser security | `SecurityHeaders` (nonce CSP by area), `CspReportController` + `POST /csp-report`, nonces on inline scripts, `resources/js/forms.js` (`data-confirm`, `data-autosubmit`, `data-no-submit`) replacing 22 inline handlers, `TrustProxies::at()` from config, private disk `serve => false`, `public/.htaccess` compression and asset caching |
| Queue | scheduler-started `queue:work --stop-when-empty` with `withoutOverlapping` (`QUEUE_WORKER_FROM_SCHEDULER`) |
| Accessibility | header menu names, reports tab/scroll-region semantics, contrast (report header, portal badge), empty customer link, underlined links in grey text |
| Config | `config/mezaplus.php` (`security.*`), `.env.example` (all Phase 12 keys), `phpunit.xml` (two-step requirement off in tests), CI creates the restore-check database |
| Translations | `lang/sw.json` (+49 strings) |

## Tests added
`TwoFactorTest` (11), `TwoFactorConcurrencyTest` (1, real engine), `HardeningTest` (8), `BackupTest` (8, real restore),
`CrossTenantSweepTest` (2); `PlatformOperationsTest` updated (15 scheduled tasks).

## Not changed
No new Composer or npm packages (Larastan could not be installed, ADR-0022 §9). No change to tenant data model, plans,
permissions catalogue or business rules.
