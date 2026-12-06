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
| 6 | `2026_12_06_100100_create_tenants_table` | `tenants` |
| 7 | `2026_12_06_100200_create_tenant_settings_table` | `tenant_settings` |
| 8 | `2026_12_06_100300_create_roles_and_permissions_tables` | `permissions`, `roles`, `role_permissions` |
| 9 | `2026_12_06_100400_create_platform_user_roles_table` | `platform_user_roles` |
| 10 | `2026_12_06_100500_create_tenant_memberships_table` | `tenant_memberships` |
| 11 | `2026_12_06_100600_create_membership_roles_table` | `membership_roles` |
| 12 | `2026_12_06_100700_create_branches_table` | `branches` |
| 13 | `2026_12_06_100800_create_menus_table` | `menus` |
| 14 | `2026_12_06_100900_create_activity_logs_table` | `activity_logs` |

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

## Phase 02 tables (multi-tenancy and onboarding)

Tenant-owned tables (marked **T**) carry `tenant_id` and are read through the fail-closed tenant scope
(ADR-0011). All foreign keys to `tenants` are `RESTRICT` on delete: restaurants are archived, never deleted.

### tenants (SRS §07.1) — not tenant-owned
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| public_id | CHAR(26) | ULID, unique `tenants_public_id_uq`; used by platform URLs |
| name | VARCHAR(150) | |
| slug | VARCHAR(50) | unique `tenants_slug_uq`; `/app/{slug}`, `/r/{slug}`; rules in `config/tenancy.php` |
| business_type | VARCHAR(30) default `restaurant` | one of `tenancy.business_types` |
| status | VARCHAR(20) default `pending` | `pending`/`active`/`suspended`/`archived` (ADR-0012); index `tenants_status_created_ix (status, created_at)` |
| timezone | VARCHAR(64) default `Africa/Dar_es_Salaam` | |
| currency | CHAR(3) default `TZS` | |
| locale | VARCHAR(5) default `en` | |
| approved_at, activated_at, suspended_at, archived_at | TIMESTAMP NULL | `approved_at`, `archived_at` are additions to the SRS list |
| created_at, updated_at | TIMESTAMP NULL | |

### tenant_settings (SRS §07.1) — T
`id`, `tenant_id` FK `tenant_settings_tenant_fk`, `setting_key` VARCHAR(100), `setting_value` JSON NULL, timestamps.
Unique `tenant_settings_key_uq (tenant_id, setting_key)`. Onboarding writes `onboarding.plan_intent` (`trial`),
`onboarding.source` (`self_service`/`platform`), `onboarding.registered_by` (user id or null),
`onboarding.checklist_dismissed` (bool).

### permissions (SRS §07.2)
`id`, `code` VARCHAR(100) unique `permissions_code_uq`, `name` VARCHAR(150), `module` VARCHAR(50), `scope` VARCHAR(20)
(`platform`/`tenant`), timestamps; index `permissions_scope_module_ix`.

### roles (SRS §07.2)
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| tenant_id | BIGINT UNSIGNED NULL | FK `roles_tenant_fk`; NULL = platform role or shared system restaurant role |
| tenant_key | BIGINT UNSIGNED, stored generated `COALESCE(tenant_id, 0)` | lets the unique key cover NULL tenants |
| name | VARCHAR(100) | |
| code | VARCHAR(50) | |
| scope | VARCHAR(20) | `platform`/`tenant` |
| is_system | BOOLEAN default false | system roles are code-defined and not editable |
| description | VARCHAR(255) NULL | addition |
| timestamps | | unique `roles_scope_tenant_code_uq (scope, tenant_key, code)` |

### role_permissions (SRS §07.2)
`id`, `role_id` FK (cascade), `permission_id` FK (cascade), timestamps; unique `role_permissions_uq`.

### platform_user_roles (SRS §07.2)
`id`, `user_id` FK (cascade), `role_id` FK (restrict), `granted_by` FK users NULL (set null), timestamps;
unique `platform_user_roles_uq (user_id, role_id)`. Only platform-scoped roles are granted (service-enforced).

### tenant_memberships (SRS §07.2) — T
| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| tenant_id | FK `tenant_memberships_tenant_fk` | |
| user_id | FK `tenant_memberships_user_fk` (restrict) | |
| is_owner | BOOLEAN default false | owners hold every tenant permission |
| status | VARCHAR(20) default `active` | `active`/`inactive` |
| joined_at | TIMESTAMP NULL | |
| timestamps | | unique `tenant_memberships_tenant_user_uq (tenant_id, user_id)`, unique `tenant_memberships_tenant_id_uq (tenant_id, id)` (composite-FK target), index `tenant_memberships_user_status_ix` |

### membership_roles (SRS §07.2) — T
`id`, `tenant_id`, `membership_id`, `role_id` FK (restrict), timestamps. Unique `membership_roles_uq (membership_id, role_id)`.
**Composite FK** `membership_roles_membership_fk (tenant_id, membership_id) → tenant_memberships (tenant_id, id)`
(cascade): a role assignment can never point at another tenant's membership.

### branches (SRS §07.3, minimum for onboarding) — T
| Column | Type | Notes |
|---|---|---|
| id, tenant_id | | FK `branches_tenant_fk` |
| public_id | CHAR(26) | unique `branches_public_id_uq` |
| name | VARCHAR(120) | |
| slug | VARCHAR(60) | unique `branches_tenant_slug_uq (tenant_id, slug)` |
| address | VARCHAR(255) NULL | |
| latitude, longitude | DECIMAL(10,7) NULL | |
| phone | VARCHAR(20) NULL | |
| status | VARCHAR(20) default `active` | index `branches_tenant_status_ix` |
| is_primary | BOOLEAN default false | addition |
| primary_tenant_id | stored generated `CASE WHEN is_primary THEN tenant_id END` | unique `branches_one_primary_uq`: one primary branch per tenant |
| timestamps | | unique `branches_tenant_id_uq (tenant_id, id)` |

### menus (SRS §07.4, minimum for onboarding) — T
`id`, `tenant_id` FK, `public_id` CHAR(26) unique, `name` VARCHAR(120), `slug` VARCHAR(60), `description` TEXT NULL,
`status` VARCHAR(20) default `draft` (`draft`/`published`/`archived`), `sort_order` INT UNSIGNED, `published_at` NULL,
timestamps. Unique `menus_tenant_slug_uq (tenant_id, slug)`, `menus_tenant_id_uq (tenant_id, id)`; index
`menus_tenant_status_sort_ix`. Onboarding creates one draft menu; nothing reads menus publicly yet.

### activity_logs (SRS §07.8) — append-only
`id`, `tenant_id` NULL (platform events) FK, `actor_type` VARCHAR(20) (`user`/`system`), `actor_id` NULL,
`action` VARCHAR(100), `subject_type` VARCHAR(50) (table name), `subject_id` NULL, `metadata` JSON NULL,
`ip_address` VARCHAR(45) NULL, `request_id` VARCHAR(64) NULL (additions), `occurred_at` TIMESTAMP.
Indexes: `activity_logs_tenant_time_ix`, `activity_logs_subject_ix`, `activity_logs_actor_ix`, `activity_logs_action_time_ix`.
The model refuses updates and deletes; secret-looking metadata keys are stripped.
Actions so far: `tenant.registered`, `tenant.status_changed`, `platform.role.granted`, `platform.role.revoked`.

## Coordination with later phases (additive only)
| Phase | Adds | References |
|---|---|---|
| 03 | `employee_profiles`, `employee_invitations`, `membership_branches`, tenant custom roles (`roles.tenant_id` set) | composite FKs to `tenant_memberships (tenant_id, id)` and `branches (tenant_id, id)` |
| 04 | `subscription_plans`, `subscription_plan_prices`, `features`, `plan_features`, `tenant_subscriptions`, invoices, payments | `tenants.id`; reads `onboarding.plan_intent` |
| 05 | `restaurant_profiles`, `restaurant_branding`, `branch_hours`, `branch_hour_exceptions`, `restaurant_tables`, `restaurant_social_links`, `media_assets` | `branches (tenant_id, id)` |
| 06 | `menu_translations`, `menu_branches`, `menu_schedules`, categories, items, variants, modifiers… | `menus (tenant_id, id)` |

## Pending (later phases)

QR, campaigns, coupons, customers, loyalty, feedback and notification tables are **not created yet**.
