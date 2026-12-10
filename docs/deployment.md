# Deployment (cPanel-first)

No production deployment has been performed. These are the steps for when one is approved separately.
The whole procedure (first install, upgrade with a backup first, smoke checks, scheduler and worker, backup and restore
check, rollback and roll-forward) was rehearsed in production mode on Apache + PHP-FPM with HTTPS on 2026-12-09; the
evidence is in `docs/phases/12/evidence/staging-rehearsal.txt` (ADR-0022 §6). Real cPanel staging happens with the
approved deployment.

## Hosting prerequisites
- PHP **8.3 or 8.4** CLI and web (same version), with extensions: `ctype`, `curl`, `dom`, `fileinfo`, `filter`,
  `hash`, `intl`, `mbstring`, `openssl`, `pcre`, `pdo`, `pdo_mysql`, `session`, `tokenizer`, `xml`, `zip`,
  `gd` **with JPEG, PNG and WebP support** (required since Phase 05 for logo and cover uploads; check with
  `php -r 'print_r(gd_info());'`), `bcmath` recommended.
- MySQL **8.0+** or MariaDB **10.6+** (InnoDB, `utf8mb4`; large index prefixes are default on these versions).
  Laravel 13 itself supports MySQL 5.7+/MariaDB 10.3+, but MezaPlus CI only tests MySQL 8.0 and MariaDB 10.11.
- HTTPS certificate (AutoSSL/Let's Encrypt), SMTP account, cron.
- Composer 2 available over SSH (or deploy a `vendor/` built on a matching PHP version).
- Node is **not** needed, on the server or on the computer that prepares the release: the built assets are committed
  in `public/build` (CI checks that they match `resources/css` and `resources/js`).
- Document root must point to the `public/` directory (never the project root).

## cPanel runbook (Phase 12)

### 1. Check the account (once)
| Check | How | Must be |
|---|---|---|
| PHP version, web and CLI the same | cPanel → *MultiPHP Manager*; over SSH `php -v` | 8.3 or 8.4 |
| Extensions | `php -m` | the list above, plus `zip` for Excel exports |
| GD formats | `php -r 'print_r(gd_info());'` | JPEG, PNG and WebP support |
| Upload size | *MultiPHP INI Editor* | `upload_max_filesize` and `post_max_size` ≥ 5 MB |
| Database | cPanel → *MySQL Databases* | MySQL 8.0+ / MariaDB 10.6+, one database and one user with ALL PRIVILEGES on it only |
| `mysqldump` | `command -v mysqldump` | present (otherwise backups use the slower PHP export; fine for a pilot) |
| HTTPS | *SSL/TLS Status* (AutoSSL) | valid certificate for the domain |
| Cron | *Cron Jobs* | available, every minute |
| SMTP | an e-mail account or the host's relay | working credentials |

### 2. Folder layout
Keep the application **outside** `public_html` and point the domain at its `public/` folder (cPanel → *Domains* →
document root `mezaplus/current/public`). A layout that allows a quick rollback:
```
/home/USER/mezaplus/
├── releases/2026-12-09-phase12/   # one folder per release (code, vendor/, public/build/)
├── shared/.env                    # chmod 600, one per installation
├── shared/storage/                # uploads, logs, backups; survives releases
└── current -> releases/…          # the document root is current/public
```
In each release: `ln -s ../../shared/.env .env` and `rm -rf storage && ln -s ../../shared/storage storage`. If the
host refuses symbolic links for the document root, use one folder and keep the previous release as a zip instead.

### 3. Production `.env` (start from `.env.example`)
- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain` (final domain: QR codes print it).
- `APP_KEY`: generate **once** with `php artisan key:generate` on the first install and keep a copy outside the server
  (password manager). Never rotate it: customer contacts, vouchers, two-step secrets and recovery codes depend on it.
- `DB_*` from cPanel; `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `CACHE_STORE=database`,
  `QUEUE_CONNECTION=database`, `FILESYSTEM_DISK=local`, `LOG_LEVEL=info`.
- `MAIL_*` for SMTP (never the `log` mailer in production: sign-in codes and invitations would not be sent).
- `MEZAPLUS_HSTS=true` once HTTPS works on every address; `MEZAPLUS_CSP=true`, `MEZAPLUS_CSP_STAFF_MODE=enforce`.
- `TRUSTED_PROXIES` only if the host or a CDN puts a proxy in front (ask the host for its addresses; `*` only if every
  request passes through it).
- `BACKUP_VERIFY_DATABASE`: a second, empty database for the weekly restore check (same database user).
- `chmod 600 shared/.env`. Never commit or e-mail it.

### 4. Build the release (on a computer or CI, not on the server)
```bash
git clone --branch main https://github.com/diiosolns/mezaplus.git release && cd release
composer install --no-dev --optimize-autoloader
rm -rf tests .git                # public/build is already in the repository; no Node needed
```
Upload the folder to `releases/`, then link `.env` and `storage` as above.

### 5. Install or upgrade
First install: the commands under *First deployment* below. Upgrade:
```bash
cd /home/USER/mezaplus/current
php artisan down --retry=60
php artisan backup:run                  # Phase 12 and later; before that use cPanel → Backup or mysqldump
cd ../ && ln -sfn releases/NEW current.new && mv -T current.new current && cd current
php artisan migrate --force
php artisan db:seed --class=ProductionSeeder --force   # idempotent
php artisan optimize:clear && php artisan optimize
php artisan up
```
`php artisan storage:link` is only needed once per release folder if `public/storage` is missing. If the host's PHP
keeps old code in OPcache after the switch, restart PHP from cPanel (*MultiPHP Manager*) or wait for it to expire.
The rehearsal's maintenance window was about 2 seconds plus the migration time.

### 6. Smoke check after every deployment
1. `https://your-domain/up` answers 200; the home page shows the padlock.
2. `curl -sI https://your-domain/ | grep -iE 'strict-transport|content-security|x-frame'` shows the headers.
3. `https://your-domain/.env` and `https://your-domain/composer.json` answer 404.
4. A wrong address shows the MezaPlus 404 page, never a stack trace (`APP_DEBUG=false`).
5. Sign in as a platform user (two-step sign-in), open **/platform/health**: no overdue tasks after an hour, a backup
   from the last night, no unexpected errors.
6. Open a restaurant's menu from a printed QR code on a phone, in English and Swahili.
7. `php artisan about --only=environment` shows `production`, debug OFF.

### 7. Rollback
- Code only (the new release has no migrations, or they were not run): switch `current` back to the previous release,
  `php artisan optimize`, `php artisan up`.
- Code and schema, keeping data written since the upgrade: `php artisan migrate:rollback --step=N` with the **new**
  code (N = migrations added by the release; Phase 12 adds 1, which only drops the two-step columns), then switch back.
- Worst case: `php artisan down`, restore the pre-upgrade backup (docs/operations/backups.md), switch back, `php artisan
  optimize`, `php artisan up`. Everything written after the backup is lost; say so to the restaurants.
All three were rehearsed except the second on staging (rehearsed on a copy of the development database).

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
php artisan backup:run          # since Phase 12
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan db:seed --class=ProductionSeeder --force   # idempotent
php artisan optimize:clear && php artisan optimize
php artisan up
```
Never run `migrate:fresh`, `migrate:reset` or `db:wipe` against real data. Take a database backup before migrating
(`backup:run` since Phase 12). With the release folders of the runbook, upload the new release instead of running
`composer install` on the server.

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

### Upgrading a Phase 03 installation to Phase 04
1. Back up the database.
2. Deploy the code, then run `php artisan migrate --force`. This applies 4 additive migrations, which create the billing tables only. No existing table changes.
3. Run `php artisan db:seed --class=ProductionSeeder --force`. This seeds the 13 SRS features, the proposed Starter, Business and Premium plans (TZS 20,000 / 50,000 / 100,000), and the four new platform permissions. It is idempotent and never overwrites edited plans.
4. Run `php artisan mezaplus:billing:backfill --dry-run`, then `php artisan mezaplus:billing:backfill`.
   - **Required.** Until it runs, existing restaurants have no subscription, which counts as restricted. They are redirected to the subscription page, but no data is lost.
   - It gives each existing restaurant a trial on `BILLING_DEFAULT_PLAN`, and it is safe to run again.
5. Set the payment instructions at /platform/settings and review the plans at /platform/plans (they are proposed prices).
6. Optionally set the `BILLING_*` variables, then run `php artisan optimize`.
7. Make sure **both** cron entries below run:
   - the scheduler issues renewal invoices and updates statuses hourly, and sends reminders daily at 08:00;
   - the reminder and restriction emails are queued.

   Access checks themselves never depend on cron.
8. To check: `php artisan schedule:list` shows `billing:process-subscriptions` and `billing:send-reminders`.
   `php artisan mezaplus:billing:process` runs the hourly work at once.

To roll back without real data, run `php artisan migrate:rollback --step=4`. With real billing data, restore the pre-deployment backup instead: invoices and payments are financial records.

### Upgrading a Phase 04 installation to Phase 05
1. Back up the database **and** `storage/app/private` (restaurant images live there from now on).
2. Check that PHP's GD has WebP, JPEG and PNG support and that `upload_max_filesize` / `post_max_size` are at least
   5 MB (or `MEDIA_MAX_UPLOAD_KB`).
3. Deploy the code, then `php artisan migrate --force`: 4 additive migrations create 7 tables (`media_assets`,
   `restaurant_profiles`, `restaurant_branding`, `restaurant_social_links`, `branch_hours`, `branch_hour_exceptions`,
   `restaurant_tables`). No existing table changes and no seeding or backfill is needed: existing restaurants get
   their profile (named after the restaurant) and default branding the first time they are used.
4. `php artisan optimize`.
5. Make sure `storage/app/private` is writable by PHP and **not** web-accessible (it is outside `public/`).

To roll back without real data, run `php artisan migrate:rollback --step=4` and delete `storage/app/private/tenants/*/media`.
With real data, restore the pre-deployment backups instead.

### Upgrading a Phase 05 installation to Phase 06
1. Back up the database **and** `storage/app/private` (menu photos are stored there too).
2. Deploy the code, then `php artisan migrate --force`: 5 additive migrations add `menus.archived_at` (nullable) and
   create 19 tables (menu translations, branches and schedules; categories; items, item links, photos, sizes, branch
   prices; modifier groups and options; dietary tags; allergens). No existing data changes; existing menus stay drafts.
3. `php artisan db:seed --class=ProductionSeeder --force` — adds the 14 allergens (only missing rows; safe to re-run).
   Existing restaurants get the default dietary tags the first time their item library is used.
4. `php artisan optimize`. Menu changes invalidate their own cache entries (per restaurant); no cache flush needed.

To roll back without real data, run `php artisan migrate:rollback --step=5` (drops the menu tables and
`menus.archived_at`) and delete the menu photos from `storage/app/private/tenants/*/media`. With real data, restore the
pre-deployment backups instead.

### Upgrading a Phase 06 installation to Phase 07
1. Back up the database.
2. **Set `APP_URL` to the final public `https://` domain** (then `php artisan config:cache`). Every QR code prints this
   address; codes printed with another host keep pointing there for ever.
3. Deploy the code (`composer install --no-dev` adds `chillerlan/php-qrcode` and `chillerlan/php-settings-container`),
   then `php artisan migrate --force`: 3 additive migrations create `qr_codes`, `visitor_sessions`, `qr_scan_events`
   and `engagement_events` and add a unique index `(tenant_id, branch_id, id)` to `restaurant_tables`. No existing data
   changes; no seeding needed.
4. `php artisan optimize`. Make sure the cron entries below run: `CleanupExpiredVisitorSessionsJob` is scheduled daily
   at 03:10 and is a queued job.
5. PHP GD (with PNG) is required for PNG exports and was already required for images. Nothing else is needed on the
   server; `pdftoppm` and `rsvg-convert` are only used by the tests.
6. Check: scan a printed test code with a phone; it opens the published menu over https.

To roll back without real data, run `php artisan migrate:rollback --step=3` (drops the four tables and the index).
With real data, restore the pre-deployment backup instead; printed codes stop working until Phase 07 is back.

### Upgrading a Phase 07 installation to Phase 08
1. Back up the database.
2. Deploy the code (no new Composer or npm packages), then `php artisan migrate --force`: 3 additive migrations create
   the 11 campaign and coupon tables and add the foreign key `qr_codes_campaign_fk`. No existing data changes; no
   seeding needed (the `campaigns.enabled`, `campaigns.limit` and `coupons.enabled` plan features already exist since
   Phase 04 — check their values per plan at **/platform/plans**).
3. `php artisan optimize`. The scheduler cron entry must run every minute: `ProcessCampaignSchedulesJob` (every minute)
   starts and ends campaigns, `ExpireCouponsJob` (every 5 minutes) marks expired vouchers. Both are queued jobs, so
   the queue cron entry must run too. Vouchers are also checked synchronously, so a late job never lets an expired
   voucher through.
4. **Do not rotate `APP_KEY`** once vouchers exist (codes are hashed and encrypted with it).
5. Check: publish a small test offer, claim it from a phone over https, validate and redeem it on the Vouchers screen,
   then reverse the redemption and end the offer.

To roll back without real data, run `php artisan migrate:rollback --step=3`. With real data, restore the
pre-deployment backup instead (redeploying Phase 07 code with the Phase 08 tables in place is harmless: they are
ignored, but issued vouchers can no longer be redeemed).

### Upgrading a Phase 08 installation to Phase 09
1. Back up the database **and `APP_KEY`** (customer contacts are encrypted with it and every lookup hash uses it).
2. Deploy the code (no new Composer or npm packages), then `php artisan migrate --force`: 3 additive migrations create
   `customers`, `customer_consents`, `customer_visits`, `customer_verification_challenges`, `customer_sessions` and
   `notification_logs`, then add `customer_id` foreign keys to `visitor_sessions`, `qr_scan_events`,
   `engagement_events`, `coupons` and `coupon_redemptions`. The last migration first checks every existing
   `customer_id` and stops with an error naming the table if any value has no customer (before Phase 09 they are all
   empty); nothing is changed in that case.
3. `php artisan db:seed --class=ProductionSeeder --force` to add the new permission `visits.record` and give it to the
   Branch Manager and Cashier system roles (idempotent; custom roles are not touched).
4. Configure a real mailer (`MAIL_MAILER=smtp` and its `MAIL_*` values) — customers sign in with emailed codes, and
   with the `log` mailer email sign-in is switched off. Leave `CUSTOMER_SMS_DRIVER=none`: no SMS provider is approved.
   Set `CUSTOMER_POLICY_VERSION` and `CUSTOMER_RETENTION_MONTHS` if the defaults (`2026-12`, 24) do not fit.
5. `php artisan optimize`. The scheduler now also runs `CleanupExpiredVerificationCodesJob` hourly and
   `EraseInactiveCustomersJob` daily at 03:40 (both queued).
6. Check: on a phone over https, open *My account* on a restaurant page, ask for a code, confirm it, then show the
   visit code to a cashier who records a visit on **Visits**; download the data and delete the test account.

To roll back without real data, run `php artisan migrate:rollback --step=3`. With real data, restore the
pre-deployment backup instead.

### Upgrading a Phase 09 installation to Phase 10
1. Back up the database and `APP_KEY` (reward voucher codes are stored as keyed hashes and encrypted copies).
2. Deploy the code (no new Composer or npm packages), then `php artisan migrate --force`: 3 additive migrations create
   `loyalty_programs`, `loyalty_program_branches`, `loyalty_rewards`, `loyalty_accounts`, `loyalty_transactions`,
   `loyalty_point_lots`, `loyalty_point_allocations`, `loyalty_reward_claims` and `loyalty_reward_redemptions`. No
   existing table is changed. MySQL 8.0.16+ or MariaDB 10.4+ is needed for the CHECK constraints and the generated
   `live_marker` column (the supported hosts already meet this).
3. No seeder run is needed: the `loyalty.*` permission codes and the `loyalty.points.enabled` /
   `loyalty.visits.enabled` plan features exist since Phases 03–04. Check on **Plans** which plans include them.
4. Optional `.env` values: `LOYALTY_STAMPS_PER_BRANCH_PER_DAY`, `LOYALTY_REFUND_LOT_DAYS`,
   `LOYALTY_REDEMPTION_REVERSAL_DAYS`, `LOYALTY_MAX_ADJUSTMENT`, `LOYALTY_EXPIRY_BATCH` (see configuration.md).
5. `php artisan optimize`. The scheduler now also runs `ExpireLoyaltyPointsJob` hourly, `ExpireRewardClaimsJob` every
   5 minutes and `ReconcileLoyaltyJob` daily at 04:10 (all queued).
6. Check: create a programme on **Loyalty**, add a reward and activate it; record a visit for a test customer on
   **Visits** or **Award points**; claim the reward on the phone (*Loyalty* page), redeem the voucher on
   **Redeem reward**, then run `php artisan loyalty:reconcile` (exit code 0 means every balance matches its ledger).

To roll back without real data, run `php artisan migrate:rollback --step=3`. With real loyalty data, restore the
pre-deployment backup instead: the ledger is the record of customers' balances.

### Upgrading a Phase 10 installation to Phase 11
1. Back up the database.
2. Deploy the code (no new Composer or npm packages; Excel exports need PHP's `zip` extension — check with
   `php -m | grep zip`; without it the Excel button answers with a message and CSV/PDF still work), then `php artisan migrate --force`: 3 additive migrations create
   `analytics_daily`, `report_exports`, `scheduled_task_runs`, `customer_feedback`, `feedback_responses`,
   `review_links`, `platform_announcements`, `platform_announcement_dismissals`, `support_tickets`,
   `support_ticket_messages` and `notification_templates`. No existing table is changed.
3. Run `php artisan db:seed --class=ProductionSeeder --force` to add the six new platform permissions to the platform
   roles (it only inserts missing rows and syncs system role permission sets).
4. `php artisan optimize`, then fill the figures for past days once:
   `php artisan analytics:rebuild 2026-01-01 $(date +%F)` (all restaurants; use `--tenant=` for one). Days older than
   90 days get visitor-days instead of exact unique visitors.
5. The scheduler now also runs `AggregateAnalyticsJob` hourly (:07), `GenerateDailyAnalyticsJob` daily at 02:20,
   `CleanupReportExportsJob` hourly (:37) and `ApplyFeedbackRetentionJob` daily at 04:30 (all queued). Check
   **/platform/health** after an hour: every task should show a last success and none *Overdue*.
6. Check: open **Reports** in a restaurant, export a CSV, leave feedback from the portal footer, reply to it, and
   open a support ticket and answer it on the platform.

To roll back without real data, run `php artisan migrate:rollback --step=3`. With real feedback or tickets, restore
the pre-deployment backup instead (analytics rows can always be rebuilt).

### Upgrading a Phase 11 installation to Phase 12
1. Back up the database (cPanel → *Backup*, or `mysqldump`) and keep `APP_KEY` safe: the `backup:run` command arrives
   with this release.
2. Deploy the code (no new Composer or npm packages; rebuild `public/build`), then `php artisan migrate --force`: 1
   additive migration adds four nullable two-step columns to `users`. `php artisan db:seed --class=ProductionSeeder
   --force` changes nothing new but is safe.
3. Add the new `.env` values from `.env.example` (CSP, `TRUSTED_PROXIES`, two-step, `BACKUP_*`, `LOG_DAILY_DAYS`,
   `QUEUE_WORKER_FROM_SCHEDULER`), then `php artisan optimize`.
4. **Cron:** keep the `schedule:run` entry; the scheduler now runs the queue worker itself. **Delete the second
   `queue:work` cron entry** (if both stay, two workers may run at once; harmless for correctness but wasteful).
5. Every platform user is asked to set up two-step sign-in at their next sign-in (an authenticator app such as Google
   Authenticator, Microsoft Authenticator or Aegis). Tell them before the upgrade.
6. Create the restore-check database (empty, same user) and set `BACKUP_VERIFY_DATABASE`; run `php artisan backup:run`
   and `php artisan backup:verify` once; both must end with exit code 0.
7. Check: **/platform/health** shows the backup; the smoke check above passes.

To roll back without real data, run `php artisan migrate:rollback --step=1` and redeploy Phase 11. With real data the
same works (the step only removes the two-step columns, so platform users would sign in with a password only).

## Cron (cPanel → Cron Jobs, every minute)
```
* * * * * cd /home/USER/mezaplus && php artisan schedule:run >> /dev/null 2>&1
```
The scheduler runs the billing jobs (`routes/console.php`): `ProcessSubscriptionsJob` hourly and
`SendSubscriptionRemindersJob` daily at 08:00, since Phase 07 `CleanupExpiredVisitorSessionsJob` daily at 03:10, and
since Phase 08 `ProcessCampaignSchedulesJob` every minute and `ExpireCouponsJob` every 5 minutes, and since Phase 09
`CleanupExpiredVerificationCodesJob` hourly and `EraseInactiveCustomersJob` daily at 03:40, and since Phase 10
`ExpireLoyaltyPointsJob` hourly, `ExpireRewardClaimsJob` every 5 minutes and `ReconcileLoyaltyJob` daily at 04:10,
and since Phase 11 `AggregateAnalyticsJob` hourly, `GenerateDailyAnalyticsJob` daily at 02:20,
`CleanupReportExportsJob` hourly and `ApplyFeedbackRetentionJob` daily at 04:30. All are queued jobs, so the queue must also be processed. **Since Phase 12 the
scheduler starts the worker itself** every minute (`queue:work database --stop-when-empty --max-time=50 --timeout=40
--tries=3 --sleep=3`, never two at once; `QUEUE_WORKER_FROM_SCHEDULER=true`), and also runs `DatabaseBackupJob` daily
at 01:40 and the restore check on Sundays at 05:10. One cron entry is enough:
```
* * * * * cd /home/USER/mezaplus/current && php artisan schedule:run >> /dev/null 2>&1
```
Where the host offers a supervised long-running worker, set `QUEUE_WORKER_FROM_SCHEDULER=false` and run
`php artisan queue:work database --timeout=40 --tries=3` there instead. `retry_after` (config/queue.php, default 90 s)
must stay above `--timeout`.
Queued work so far: the contact-inquiry email, the new-restaurant notification to the support address, and employee
invitation / "added to restaurant" emails (invitation payloads are encrypted in the `jobs` table), the billing jobs and
subscription reminder/restriction emails. Customer sign-in codes (Phase 09) are **not** queued: they are sent during
the request, so a slow SMTP server slows the sign-in page.
Loyalty earning, claims and redemptions happen in the request; only expiry, voucher expiry and reconciliation are
jobs. If the queue stops, due points stay unusable (every spend checks expiry first) but are not yet recorded as
expired. `php artisan loyalty:reconcile` can be run by hand at any time; it only reports (exit code 1 on a mismatch,
also logged and audited as `loyalty.reconcile_mismatch`) and never changes balances.
Since Phase 11 large report exports, the feedback and support e-mails and the analytics jobs are queued too. The
scheduler records when it queued each task and the worker how it ended (`scheduled_task_runs`); **/platform/health**
marks a task *Overdue* when it has not succeeded within twice its interval plus 10 minutes — the usual cause is a
missing or failing cron entry. Export files live in `storage/app/private/exports/` and are deleted after 24 hours.

## Rollback
See *cPanel runbook → 7. Rollback*. Never run `migrate:fresh`, `migrate:reset` or `db:wipe` against real data.

## Behind a proxy / CDN
If the site is behind Cloudflare, a load balancer or the host's own proxy, set `TRUSTED_PROXIES` to its addresses (or
`*` if every request passes through it) and run `php artisan config:cache`, so HTTPS detection, secure cookies and
rate-limit IPs are correct. Leave it empty otherwise: a trusted proxy can set the client IP.
