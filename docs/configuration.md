# Configuration

All values come from `.env` (template: `.env.example`) through `config/*.php`. Never commit `.env`.

## Required production values (SRS §13)
```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain   # printed in every QR code: set the final https domain before printing
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
DB_CONNECTION=mysql        # MySQL 8.0+/MariaDB 10.6+
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
MAIL_MAILER=smtp           # with MAIL_HOST/PORT/USERNAME/PASSWORD/FROM_ADDRESS
```

## MezaPlus settings
| Variable | Default | Meaning |
|---|---|---|
| `MEZAPLUS_DISPLAY_TIMEZONE` | `Africa/Dar_es_Salaam` | Time zone for displaying dates (storage is always UTC) |
| `MEZAPLUS_PLATFORM_OWNER_EMAILS` | empty | **Legacy.** Read only by the one-off `mezaplus:platform:bootstrap-owners` upgrade command; grants no access by itself (ADR-0010) |
| `TENANCY_REGISTRATION_ENABLED` | `true` | Show and accept the public `/register` restaurant form |
| `TENANCY_REQUIRES_APPROVAL` | `true` | New self-service restaurants start `pending` until a platform user approves them; `false` makes them `active` immediately |
| `TENANCY_INVITATION_TTL_DAYS` | `7` | Days an employee invitation link stays valid (ADR-0013). Re-send cool-down (60 s) and limit (5 sends) are fixed in `config/tenancy.php` |
| `BILLING_DEFAULT_PLAN` | `business` | Plan code preselected at registration and used by the backfill command (ADR-0014) |
| `BILLING_TRIAL_DAYS` | `14` | Trial length used when the catalogue is first seeded (afterwards, each plan's trial days are edited on the plan) |
| `BILLING_GRACE_DAYS` | `7` | Days of full access after an unpaid period ends, before the restaurant is restricted |
| `BILLING_RENEWAL_INVOICE_DAYS` | `7` | Days before the period ends that the renewal invoice is issued |
| `BILLING_INVOICE_DUE_DAYS` | `7` | Days from issue until an invoice is due |
| `BILLING_TAX_RATE` | `0` | Tax percentage added to invoices (shown separately). VAT treatment awaits the owner's confirmation |
| `BILLING_INVOICE_PREFIX` | `MP` | Invoice number prefix (`MP-2026-000001`) |
| `MEZAPLUS_CONTACT_PHONE` | `+255752194092` | Seed value for the public phone (only used if not yet in DB) |
| `MEZAPLUS_CONTACT_EMAIL` | `support@mezaplus.nizybit.pw` | Seed value for the public support email |
| `MEZAPLUS_PASSWORD_CHECK_COMPROMISED` | `false` | Check new passwords against Have I Been Pwned (needs outbound HTTPS) |
| `MEZAPLUS_HSTS` | `false` | Send `Strict-Transport-Security` on HTTPS responses |
| `MEZAPLUS_CSP` | `true` | Send a Content-Security-Policy with a per-request nonce on every page (ADR-0022 §4) |
| `MEZAPLUS_CSP_STAFF_MODE` | `enforce` | Staff, account and platform pages: `enforce` or `report` (browsers only report to `/csp-report`). Use `report` first after adding front-end code. The customer portal and marketing pages are always enforced |
| `TRUSTED_PROXIES` | empty | Proxies whose `X-Forwarded-*` headers are trusted: empty = none, comma-separated IPs/CIDR ranges, or `*` when every request passes through the host's proxy |
| `MEZAPLUS_TWO_FACTOR_REQUIRED_FOR_PLATFORM` | `true` | Users with platform access must set up two-step sign-in. `false` only for local development (the test suite sets it) |
| `BACKUP_PATH` | `storage/backups` | Folder for backups; must not be web-accessible |
| `BACKUP_METHOD` | `auto` | `auto` (mysqldump when present, else PHP export), `mysqldump` or `php` |
| `BACKUP_MYSQLDUMP_PATH` | `mysqldump` | Path to the mysqldump binary |
| `BACKUP_KEEP_DAYS` | `14` | Days backups are kept |
| `BACKUP_KEEP_MIN` | `3` | The newest backups that are never deleted, whatever their age |
| `BACKUP_VERIFY_DATABASE` | empty | A separate, empty database used by `backup:verify` (weekly on Sundays when set). Its tables are dropped and recreated; never the live database |
| `LOG_DAILY_DAYS` | `14` | Days of daily log files kept (`storage/logs/laravel-YYYY-MM-DD.log`); lines are redacted |
| `QUEUE_WORKER_FROM_SCHEDULER` | `true` | The scheduler starts `queue:work --stop-when-empty` every minute without overlap (cPanel). `false` where a supervised worker runs |
| `MEDIA_DISK` | `local` | Private disk for restaurant images (`storage/app/private`). Never a public disk; files are served only through the authorised media route (ADR-0015) |
| `MEDIA_MAX_UPLOAD_KB` | `5120` | Largest image upload in kilobytes (5 MB). PHP's `upload_max_filesize` and `post_max_size` must be at least this |
| `RESTAURANT_DEFAULT_CURRENCY` | `TZS` | Default currency for new restaurants (`config/restaurant.php`) |
| `RESTAURANT_DEFAULT_TIMEZONE` | `Africa/Dar_es_Salaam` | Default restaurant time zone |
| `RESTAURANT_DEFAULT_LOCALE` | `en` | Default restaurant language |
| `CUSTOMER_EMAIL_VERIFICATION` | `true` | Offer email sign-in codes. Works only with a real mailer (`MAIL_MAILER=smtp`, …): with `log` or `array` email sign-in is switched off so a code is never written to a log (ADR-0019 §1) |
| `CUSTOMER_SMS_DRIVER` | `none` | SMS adapter for phone sign-in. Only `none` exists: **no SMS provider is integrated** until the owner approves one (ADR-0019 §1) |
| `CUSTOMER_POLICY_VERSION` | `2026-12` | Version of the customer privacy notice stored with every consent. Change it when the notice text changes |
| `CUSTOMER_RETENTION_MONTHS` | `24` | Customers with no activity for this many months are erased by the daily job; `0` turns automatic erasure off |
| `CUSTOMER_VERIFY_REQUESTS_PER_HOUR` | `10` | Code requests per IP address per hour |
| `CUSTOMER_VERIFY_CONFIRMS_PER_HOUR` | `20` | Code confirmations per IP address per hour |
| `LOYALTY_STAMPS_PER_BRANCH_PER_DAY` | `1` | Stamp programmes: earning visits per customer, branch and local day (ADR-0020 §5) |
| `LOYALTY_REFUND_LOT_DAYS` | `30` | Refunded units whose original lot already expired get a new lot valid this many days (§11) |
| `LOYALTY_REDEMPTION_REVERSAL_DAYS` | `7` | Days within which a reward redemption can be reversed (§12) |
| `LOYALTY_MAX_ADJUSTMENT` | `100000` | Largest single staff adjustment, in units (§14) |
| `LOYALTY_EXPIRY_BATCH` | `500` | Point lots handled per hourly expiry run (the rest continue next hour) |

After changing `.env` on a server with cached config, run `php artisan config:cache` (or `config:clear`).

## Runtime-editable settings (database)
`platform_settings` keys `contact.phone`, `contact.email`: edited by the platform owner at **/platform/settings**
or with `php artisan mezaplus:platform:contact --phone=… --email=…`. Seeders never overwrite them.

`billing.payment_instructions` (bank account, mobile money number, which reference to use) is set by the platform owner at
**/platform/settings** and shown to restaurants on their subscription and invoice pages.
`billing.invoice_sequence` holds the last invoice number. It is maintained by the application under a row lock, so never edit it by hand.

Plans, prices and plan features are runtime data, edited at **/platform/plans** (ADR-0014). The seeder only inserts missing rows.

E-mail templates (Phase 11) are runtime data in `notification_templates`, edited at **/platform/settings/notifications**;
without a saved template the built-in text is used. Per restaurant, `tenant_settings` key
`notifications.feedback_received` (default on) switches the new-feedback e-mail to staff.

## Fixed application settings
- `config/tenancy.php`: slug length/pattern and the reserved slug list, business types, default plan intent (`trial`).
- `config/app.php` `timezone` = `UTC` (do not change).
- `config/database.php` mysql/mariadb: `engine=InnoDB`, `timezone=+00:00`, `utf8mb4_unicode_ci`.
- `config/media.php`: accepted types (JPEG, PNG, WebP by content; no SVG/GIF), 6000 px / 24 MP input limits,
  WebP quality 82, logo (min 128×128, stored within 512×512) and cover (min 800×300, stored within 1920×1080) sizes;
  since Phase 06 also `menu_item` and `category` (min 400×300, stored within 1200×1200).
- `config/menu.php` (Phase 06, ADR-0016): category depth 2, 3 schedule windows a day, 4 photos per item, 10 sizes per
  item, 20 options per modifier group, description ≤ 1,000 characters, preparation time ≤ 240 minutes, maximum price
  100,000,000.00, public menu cache ≤ 86,400 s (it also expires at the next schedule boundary), the default dietary
  tags and the 14 allergens (code → English name; Swahili names in `lang/sw.json`).
- `config/qr.php` (Phase 07, ADR-0017): visitor cookie `mezaplus_visitor` (90 days), a visit after 30 idle minutes,
  rate limits per IP (scan 60/min, public pages 120/min), public thumbnail width 480 px, public image cache 7 days,
  language cookie `mezaplus_lang`. QR design limits are code constants: quiet zone 4 modules, logo ≤ 22% of the
  width (error correction H), colour contrast ≥ 4.5:1, label ≤ 40 characters, PNG 512/1024/2048 px, PDF A6/A5 and
  an A4 sheet of 6.
- `config/campaigns.php` (Phase 08, ADR-0018): claim form token lifetime 15 minutes, claims per minute per IP
  (`CAMPAIGN_CLAIMS_PER_MINUTE`, default 10), voucher checks per minute per staff member
  (`CAMPAIGN_CHECKS_PER_MINUTE`, default 30), reversal window 7 days, portal cookies `mezaplus_claim` (claim nonce)
  and `mezaplus_vouchers` (this browser's vouchers, at most 10). Builder limits are code constants: voucher validity
  15 minutes to 90 days, priority 0–100, title ≤ 120 and name ≤ 80 characters, terms ≤ 2,000.
  `config/media.php` adds `campaign_banner` (min 800×300, stored within 1600×900).
- `config/customers.php` (Phase 09, ADR-0019): default country code 255; codes of 6 digits valid 10 minutes, 5 wrong
  tries, a new code per address after 60 s and at most 3 per 10 minutes, challenges kept 24 hours; customer session
  cookie `mezaplus_customer` (30 days idle, 90 days at most), challenge cookie `mezaplus_verify`, form nonce cookie
  `mezaplus_form` (form tokens 30 minutes); visit codes of 6 characters valid 10 minutes; visit reversal 7 days;
  offers: welcome within 30 days of registering, birthday ±7 days with the birthday saved 30 days before;
  `notification_logs` kept 90 days.
- **Email sign-in needs working SMTP.** Without it nobody can create an account and offers for verified customers
  cannot be claimed. Test the mailer before announcing accounts to customers.
- **`APP_KEY` also protects customer identities** (Phase 09): phone and email blind indexes, verification and visit
  codes are HMACs with `APP_KEY` and the contacts are encrypted with it. Rotating the key makes every customer
  impossible to find and their contacts unreadable.
- **`APP_KEY` protects voucher codes:** codes are stored as an HMAC with `APP_KEY` plus an encrypted copy. Rotating the
  key makes every issued voucher impossible to find or show; do not rotate it while vouchers are outstanding.
- `APP_URL` is the address printed in QR codes (`/q/{token}`). Changing it later does not change printed codes;
  codes printed with a temporary host keep pointing there.
- `throttle:uploads`: 20 image uploads a minute per user; `throttle:downloads`: 30 QR downloads a minute per user
  (`AppServiceProvider`).
- `config/marketing.php`: SRS §11.3 plans, shown on `/pricing` only before the billing catalogue is seeded.
- `config/features.php`: the SRS §11.3 feature catalogue (codes are fixed) and the proposed plans seeded once.
- `config/billing.php`: the `BILLING_*` values above, the reminder days (`[7, 3, 1]`) and the restricted-state policy
  (`restricted.public_menu_during_grace` true, `restricted.public_menu_when_restricted` false,
  `restricted.redeem_issued_vouchers` true; applied by Phases 07, 08 and 10 — since Phase 08 it keeps the Vouchers
  screen and the holder's voucher page working while restricted).
- `config/operations.php` (Phase 11, ADR-0021): the scheduled tasks watched by the health page (name, expected
  interval in minutes, job class), queue backlog warning 15 minutes, exports (5,000 rows download at once, at most
  200,000 rows, files kept 24 hours on the `local` private disk under `exports/{tenant}/`), feedback retention 24
  months and 10 feedback submissions per IP per hour. Other limits are code constants: comment ≤ 1,000 and reply
  ≤ 2,000 characters, 10 review links per restaurant, 3 pending exports per person, reports up to 366 days
  (90 without `analytics.advanced`), support messages ≤ 5,000 characters and 10 new tickets per restaurant per hour.
- Rate limiters (Phase 11): `portal-beacon` 60/min per IP, `feedback` (above), `exports` and `support` 10/min per
  user (`AppServiceProvider`).
- `config/navigation.php`: workspace navigation items with required abilities.
- `config/livewire.php`: class-based components, brand progress-bar colour.

## Fixed security and backup values (Phase 12)
- Two-step sign-in: 6-digit codes, 30-second steps, ±1 step, 10 recovery codes, pending sign-in 5 minutes, 5 wrong
  codes end it, `throttle:two-factor` 5 per minute; changes need a password confirmed within 15 minutes.
- `throttle:csp-report` 20 reports per minute per IP.
- Backups: daily 01:40, restore check Sundays 05:10, "stale" after 26 hours (`config/backup.php`); `sessions`, `cache`,
  `cache_locks`, `jobs` and `job_batches` are saved without rows.
- The private `local` disk is not served by URL (`config/filesystems.php`, `serve => false`).

