# Database schema (physical)

Engine InnoDB, charset `utf8mb4`, collation `utf8mb4_unicode_ci`, connection time zone `+00:00` (UTC).
Conventions (SRS §07): unsigned BIGINT `id`; ULID `public_id` (CHAR 26) for anything exposed in URLs;
`DECIMAL(18,2)` money; signed BIGINT loyalty units; indexed strings carry explicit lengths (≤191 chars =
764 bytes, valid on every supported host); short explicit index/FK names (`<table>_<cols>_{uq|ix|fk}`).
Migrations are additive; never `migrate:fresh`/`reset` on real data.

## Migration order

| # | Migration | Tables |
|---|---|---|
| 1 | `0001_01_01_000000_create_users_table` | `users`, `password_reset_tokens`, `sessions` |
| 2 | `0001_01_01_000001_create_cache_table` (Laravel) | `cache`, `cache_locks` |
| 3 | `0001_01_01_000002_create_jobs_table` (Laravel) | `jobs`, `job_batches`, `failed_jobs` |
| 4 | `2026_12_06_000100_create_platform_settings_table` | `platform_settings` |
| 5 | `2026_12_06_000200_create_contact_inquiries_table` | `contact_inquiries` |

Migration 1 replaces the Laravel skeleton's users migration before any deployment (no data existed).

## Tables

### users (SRS §07.2) — global identity, not tenant-owned
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED PK AI | |
| public_id | CHAR(26) | ULID, unique `users_public_id_uq`; route key |
| name | VARCHAR(120) | |
| email | VARCHAR(191) | unique `users_email_uq`, stored lower-case |
| phone | VARCHAR(20) NULL | E.164-style `+255…`, unique `users_phone_uq` |
| password | VARCHAR(255) | bcrypt |
| status | VARCHAR(20) default `active` | `active`/`suspended`/`deactivated`; index `users_status_ix`; not mass-assignable |
| locale | VARCHAR(5) NULL | `en`/`sw` |
| theme | VARCHAR(10) NULL | `light`/`dark`/`auto` |
| email_verified_at, phone_verified_at, last_login_at | TIMESTAMP NULL | UTC |
| remember_token | VARCHAR(100) NULL | |
| created_at, updated_at | TIMESTAMP NULL | |

### password_reset_tokens
`email` VARCHAR(191) PK, `token` VARCHAR(255) (hashed), `created_at`. Tokens expire after 60 minutes.

### sessions
`id` VARCHAR(128) PK, `user_id` BIGINT NULL (`sessions_user_ix`), `ip_address` VARCHAR(45), `user_agent` TEXT,
`payload` LONGTEXT, `last_activity` INT (`sessions_activity_ix`).

### cache, cache_locks, jobs, job_batches, failed_jobs
Laravel 13 standard infrastructure tables (SRS §07.8). Database cache/queue per SRS §13.

### platform_settings (SRS §07.1)
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| setting_key | VARCHAR(100) | unique `platform_settings_key_uq` (e.g. `contact.phone`, `contact.email`) |
| setting_value | JSON NULL | typed value |
| updated_by | BIGINT UNSIGNED NULL | FK `platform_settings_updated_by_fk` → `users.id` ON DELETE SET NULL |
| created_at, updated_at | TIMESTAMP NULL | |

### contact_inquiries (ADR-0006; not in SRS §07)
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| public_id | CHAR(26) | ULID, unique `contact_inq_public_id_uq` |
| type | VARCHAR(20) | `contact` / `demo` |
| name | VARCHAR(120) | |
| email | VARCHAR(191) | index `contact_inq_email_ix` |
| phone | VARCHAR(20) NULL | |
| business_name | VARCHAR(150) NULL | |
| message | TEXT | |
| locale | VARCHAR(5) | language used on the form |
| status | VARCHAR(20) default `new` | `new`/`handled`; index `contact_inq_status_created_ix (status, created_at)` |
| created_at, updated_at | TIMESTAMP NULL | |

No IP address or user agent is stored (data minimisation, SRS §12).

## Pending (later phases)

All other SRS §07 tables (tenants, memberships, roles/permissions, branches, menus, QR, campaigns, coupons,
customers, loyalty, feedback, notifications, activity logs) are **not created yet**. Tenant-owned tables will use
composite `(tenant_id, id)` unique keys and tenant-aware composite foreign keys where practical (Phase 02 onward).
