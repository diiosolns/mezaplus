# MezaPlus

Multi-tenant restaurant SaaS for **digital menus, permanent QR codes, promotional offers and customer loyalty**,
built for restaurants in Tanzania (English/Swahili, TZS, Africa/Dar_es_Salaam). A mobile app may follow later;
this repository is the web application.

> Status: **Phases 01–12 merged** — the MVP of the SRS plan is complete in code (latest: Phase 12 — QA, deployment
> and pilot readiness, PR #16, `766772c`). Not deployed to production; the pilot has not started (see
> [docs/pilot/readiness-report.md](docs/pilot/readiness-report.md)).
> See [docs/PROJECT_STATUS.md](docs/PROJECT_STATUS.md).
> Restaurants register on a plan with a 14-day trial; owners run a workspace at `/app/{slug}` (staff, roles,
> branches with opening hours and tables, restaurant profile, branding, **menus with categories, an item library,
> sizes, modifiers, dietary tags, allergens, photos, branch prices, schedules and a draft → published → archived
> lifecycle with a staff-only preview**, **permanent QR codes for the restaurant, branches, tables and offers with
> PNG/SVG/PDF exports**, **promotional campaigns (percentage, amount off, free item, buy one get one; happy hours and
> minimum spend; welcome, returning-customer, birthday and members-only offers) with vouchers that cashiers check and
> redeem against the receipt**, **customers and verified visits recorded with the receipt**, **a loyalty programme with points or visit stamps,
> rewards, reward vouchers redeemed at the counter, staff adjustments and an immutable ledger**, **reports with
> clearly defined figures, branch and offer filters and CSV/Excel/PDF exports**, **customer feedback with replies
> and review links**, support tickets, an audit log, subscription and invoices).
> Customers scan a code and browse the published menu at `/r/{slug}` on their phone, in English or Swahili, without an
> account, and claim offer vouchers; scans are counted without storing IP addresses. Customers who want offers for
> members or personal offers sign in with a one-time code sent by email (SMS once a provider is approved), manage
> their consent, and can download or delete their data. Members see their points or stamps and claim rewards on the
> *Loyalty* page. Anyone can rate a visit and leave a comment from the portal or a feedback QR code. The platform
> manages plans, subscriptions, invoices and manually confirmed payments, announcements, support tickets, the audit
> log and job health; plan limits are enforced. There is **no payment gateway** and **no ordering**. Phase 12 adds
> two-step sign-in (required for platform users), nightly backups with a weekly restore check, redacted logs, a
> strict Content-Security-Policy, a cPanel runbook rehearsed in production mode, and a pilot kit; the pilot itself
> needs the owner's hosting, legal and restaurant decisions ([blockers](docs/pilot/blockers.md)).

## Stack

| Component | Version (pinned in lockfiles) |
|---|---|
| PHP | 8.3+ (tested on 8.3 and 8.4) |
| Laravel | 13.45.0 |
| Livewire (bundles Alpine.js) | 4.4.11 |
| Tabler (Bootstrap 5.3) | @tabler/core 1.8.1, @tabler/icons-webfont 3.55.0 |
| Vite | 8.4.1 (build-time only; no Node process in production) |
| Database | MySQL 8.0+ or MariaDB 10.6+ (InnoDB, utf8mb4) |
| Sessions / cache / queue | Database drivers (no Redis required) |

Why these versions: [ADR-0001](docs/decisions/ADR-0001-laravel-13-and-stack-versions.md).

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
# create the database named in .env (utf8mb4), then:
php artisan migrate
php artisan db:seed
php artisan serve
```

Node.js is **not** needed: the built CSS, JavaScript and icon fonts are committed in `public/build`. Only if you change
files in `resources/css` or `resources/js`, rebuild and commit the result (CI fails when `public/build` is out of date):

```bash
npm ci && npm run build
git add public/build
```

Create a platform administrator (you type the password; nothing is hard-coded):

```bash
php artisan mezaplus:create-platform-admin
```

The account receives the platform Owner role and can open `/platform`. Restaurant owners register at `/register`;
new restaurants wait for approval under **Platform administration → Restaurants** (see the
[administrator guide](docs/guides/admin-guide.md)). Each restaurant's workspace is at `/app/{slug}`; staff are
invited from **Employees** and accept at `/invitations/{token}`. Emails are queued: run `php artisan queue:work`
locally (with `MAIL_MAILER=log` they are written to `storage/logs`).

Billing runs on the scheduler (`php artisan schedule:work` locally; `* * * * * php artisan schedule:run` in cron).
After upgrading an existing installation, give existing restaurants a subscription once:

```bash
php artisan mezaplus:billing:backfill --dry-run
php artisan mezaplus:billing:backfill
```

## Tests

Tests run against real MySQL/MariaDB (database `mezaplus_testing`). The QR export tests also need `pdftoppm` and `rsvg-convert`
(`sudo apt-get install poppler-utils librsvg2-bin`); without them those checks are skipped with a message. Run:

```bash
DB_USERNAME=... DB_PASSWORD=... php artisan test
vendor/bin/pint --test
vendor/bin/phpstan analyse        # Larastan level 5 (phpstan.neon)
# the backup restore tests need an empty database named mezaplus_backup_verify (CI creates it); otherwise they skip
npm run build                     # only after changing resources/css or resources/js; commit public/build
```

## Documentation

- [Architecture](docs/architecture.md) · [Database schema](docs/database/schema.md) · [Routes](docs/routes.md)
- [Permissions](docs/permissions.md) · [Configuration](docs/configuration.md) · [Deployment (cPanel)](docs/deployment.md)
- [Requirements traceability](docs/requirements-traceability.md) · [Decisions (ADRs)](docs/decisions/)
- [Administrator guide](docs/guides/admin-guide.md) · quick guides for [restaurant staff](docs/guides/restaurant-quick-guide.en.md)
  ([Kiswahili](docs/guides/restaurant-quick-guide.sw.md)) and [platform administrators](docs/guides/platform-quick-guide.en.md)
  ([Kiswahili](docs/guides/platform-quick-guide.sw.md)) · [Changelog](CHANGELOG.md)
- Operations: [backups](docs/operations/backups.md) · [monitoring](docs/operations/monitoring.md) ·
  [retention](docs/operations/retention.md) · [incident response](docs/operations/incident-response.md)
- Pilot: [readiness report](docs/pilot/readiness-report.md) · [blockers](docs/pilot/blockers.md) ·
  [checklist](docs/pilot/pilot-checklist.md) · [training](docs/pilot/training.md) ·
  [acceptance sign-off](docs/pilot/acceptance-signoff.md) · [release notes](docs/pilot/release-notes.md)
- Phase records: [docs/phases/](docs/phases/)
- Specification reference: [docs/specifications/](docs/specifications/README.md)
