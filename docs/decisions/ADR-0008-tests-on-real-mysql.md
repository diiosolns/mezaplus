# ADR-0008: Tests and CI on real MySQL/MariaDB

**Status:** Accepted.

## Decision
`phpunit.xml` uses `DB_CONNECTION=mysql` / `mezaplus_testing` (no SQLite). CI (`.github/workflows/ci.yml`) runs on
pull requests and pushes to `main` with PHP 8.3 + MySQL 8.0 and PHP 8.4 + MariaDB 10.11 service containers, plus
Pint, Composer validate/audit, npm audit and the Vite build. No secrets and no deployment steps.

## Consequences
Locking/concurrency tests in later phases (campaign quotas, loyalty balances) run on the real engine as SRS §14
requires. Developers need a local MySQL/MariaDB to run tests.
