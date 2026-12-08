# Deployment (cPanel-first)

No production deployment has been performed. These are the steps for when one is approved separately.

## Hosting prerequisites
- PHP **8.3 or 8.4** CLI and web (same version), with extensions: `ctype`, `curl`, `dom`, `fileinfo`, `filter`,
  `hash`, `intl`, `mbstring`, `openssl`, `pcre`, `pdo`, `pdo_mysql`, `session`, `tokenizer`, `xml`, `zip`,
  `gd` **with JPEG, PNG and WebP support** (required since Phase 05 for logo and cover uploads; check with
  `php -r 'print_r(gd_info());'`), `bcmath` recommended.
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
`CleanupReportExportsJob` hourly and `ApplyFeedbackRetentionJob` daily at 04:30. All are queued jobs, so the queue must also be processed. Without
persistent workers, add a second cron entry:
```
* * * * * cd /home/USER/mezaplus && php artisan queue:work database --stop-when-empty --max-time=50 --timeout=40 --tries=3 >> /dev/null 2>&1
```
`retry_after` (config/queue.php, default 90 s) must stay above `--timeout`.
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
Code: redeploy the previous release. Schema: Phase 01–11 migrations can be rolled back with
`php artisan migrate:rollback --step=N` **only on an environment without real data**; on production restore
from the pre-deployment backup instead.

## Behind a proxy / CDN
If the site is behind Cloudflare or a load balancer, configure trusted proxies in `bootstrap/app.php`
(`$middleware->trustProxies(at: [...])`) so HTTPS detection and rate-limit IPs are correct.
