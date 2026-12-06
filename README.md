# MezaPlus

Multi-tenant restaurant SaaS for **digital menus, permanent QR codes, promotional offers and customer loyalty**,
built for restaurants in Tanzania (English/Swahili, TZS, Africa/Dar_es_Salaam). A mobile app may follow later;
this repository is the web application.

> Status: **Phase 01 — Application foundation** (ready for review). See [docs/PROJECT_STATUS.md](docs/PROJECT_STATUS.md).
> Restaurant features (tenancy, menus, QR, offers, loyalty, billing) arrive in Phases 02–12 and are **not implemented yet**.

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
npm ci
cp .env.example .env
php artisan key:generate
# create the database named in .env (utf8mb4), then:
php artisan migrate
php artisan db:seed
npm run build
php artisan serve
```

Create a platform administrator (you type the password; nothing is hard-coded):

```bash
php artisan mezaplus:create-platform-admin
```

Then add that email to `MEZAPLUS_PLATFORM_OWNER_EMAILS` in `.env` to open `/platform`.

## Tests

Tests run against real MySQL/MariaDB (database `mezaplus_testing`):

```bash
DB_USERNAME=... DB_PASSWORD=... php artisan test
vendor/bin/pint --test
npm run build
```

## Documentation

- [Architecture](docs/architecture.md) · [Database schema](docs/database/schema.md) · [Routes](docs/routes.md)
- [Permissions](docs/permissions.md) · [Configuration](docs/configuration.md) · [Deployment (cPanel)](docs/deployment.md)
- [Requirements traceability](docs/requirements-traceability.md) · [Decisions (ADRs)](docs/decisions/)
- [Administrator guide](docs/guides/admin-guide.md) · [Changelog](CHANGELOG.md)
- Phase records: [docs/phases/](docs/phases/)
- Specification reference: [docs/specifications/](docs/specifications/README.md)
