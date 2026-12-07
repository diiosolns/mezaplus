# Deployment (cPanel-first)

No production deployment has been performed. These are the steps for when one is approved separately.

## Hosting prerequisites
- PHP **8.3 or 8.4** CLI and web (same version), with extensions: `ctype`, `curl`, `dom`, `fileinfo`, `filter`,
  `hash`, `intl`, `mbstring`, `openssl`, `pcre`, `pdo`, `pdo_mysql`, `session`, `tokenizer`, `xml`, `zip`,
  `gd` (or `imagick` for later media phases), `bcmath` recommended.
- MySQL **8.0+** or MariaDB **10.6+** (InnoDB, `utf8mb4`; large index prefixes are default on these versions).
  Laravel 13 itself supports MySQL 5.7+/MariaDB 10.3+, but MezaPlus CI only tests MySQL 8.0 and MariaDB 10.11.
- HTTPS certificate (AutoSSL/Let's Encrypt), SMTP account, cron.
- Composer 2 available over SSH (or deploy a `vendor/` built on a matching PHP version).
- Node is **not** needed on the server: build assets locally/CI (`npm ci && npm run build`) and upload `public/build`.
- Document root must point to the `public/` directory (never the project root).

## First deployment
```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env            # then edit production values (docs/configuration.md)
php artisan key:generate        # first deployment only
php artisan migrate --force
php artisan db:seed --class=ProductionSeeder --force
php artisan storage:link
php artisan optimize:clear
php artisan optimize
php artisan mezaplus:create-platform-admin   # interactive; grants the platform Owner role (ADR-0010)
```

## Subsequent deployments
```bash
php artisan down
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan db:seed --class=ProductionSeeder --force   # idempotent
php artisan optimize:clear && php artisan optimize
php artisan up
```
Never run `migrate:fresh`, `migrate:reset` or `db:wipe` against real data. Take a database backup before migrating.

### Upgrading a Phase 01 installation to Phase 02
1. Back up the database.
2. Run the subsequent-deployment steps above (9 additive migrations; `ProductionSeeder` now also seeds the
   permission catalogue and system roles).
3. `php artisan mezaplus:platform:bootstrap-owners` — grants the Owner role to the emails still listed in
   `MEZAPLUS_PLATFORM_OWNER_EMAILS`. **The allow-list no longer grants access**, so until this runs nobody can open
   `/platform`. Afterwards the variable can be emptied.
4. Optionally set `TENANCY_REGISTRATION_ENABLED` / `TENANCY_REQUIRES_APPROVAL`, then `php artisan config:cache`.

### Upgrading a Phase 02 installation to Phase 03
1. Back up the database.
2. Deploy the code, then `php artisan migrate --force` — 5 additive migrations. Two of them add `public_id` to
   `tenant_memberships` and `roles` and backfill a ULID per existing row (fast; one UPDATE per row). Existing
   memberships get `branch_scope = all`, so nobody loses access.
3. `php artisan db:seed --class=ProductionSeeder --force` — adds `platform.users.view`, `platform.users.manage`,
   `platform.roles.manage` and grants them to the platform roles (idempotent).
4. Optionally set `TENANCY_INVITATION_TTL_DAYS`, then `php artisan optimize`.
5. Make sure the queue cron runs: invitation and "added to restaurant" emails are queued.

## Cron (cPanel → Cron Jobs, every minute)
```
* * * * * cd /home/USER/mezaplus && php artisan schedule:run >> /dev/null 2>&1
```
Without persistent workers, process the database queue from the scheduler (to be added to `routes/console.php`
when scheduled jobs arrive) or with a second cron entry:
```
* * * * * cd /home/USER/mezaplus && php artisan queue:work database --stop-when-empty --max-time=50 --timeout=40 --tries=3 >> /dev/null 2>&1
```
`retry_after` (config/queue.php, default 90 s) must stay above `--timeout`.
Queued work so far: the contact-inquiry email, the new-restaurant notification to the support address, and employee
invitation / "added to restaurant" emails (invitation payloads are encrypted in the `jobs` table).

## Rollback
Code: redeploy the previous release. Schema: Phase 01–03 migrations can be rolled back with
`php artisan migrate:rollback --step=N` **only on an environment without real data**; on production restore
from the pre-deployment backup instead.

## Behind a proxy / CDN
If the site is behind Cloudflare or a load balancer, configure trusted proxies in `bootstrap/app.php`
(`$middleware->trustProxies(at: [...])`) so HTTPS detection and rate-limit IPs are correct.
