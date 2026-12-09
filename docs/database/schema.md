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
| 15 | `2026_12_07_100100_add_access_columns_to_tenant_memberships_table` | `tenant_memberships` (+ `public_id`, `branch_scope`, `deactivated_at/by`; backfill) |
| 16 | `2026_12_07_100200_add_public_id_to_roles_table` | `roles` (+ `public_id`; backfill) |
| 17 | `2026_12_07_100300_create_membership_branches_table` | `membership_branches` |
| 18 | `2026_12_07_100400_create_employee_profiles_table` | `employee_profiles` |
| 19 | `2026_12_07_100500_create_employee_invitations_table` | `employee_invitations` |
| 20 | `2026_12_08_100100_create_subscription_plan_tables` | `subscription_plans`, `subscription_plan_prices`, `features`, `plan_features` |
| 21 | `2026_12_08_100200_create_tenant_subscriptions_table` | `tenant_subscriptions` |
| 22 | `2026_12_08_100300_create_invoices_tables` | `invoices`, `invoice_items` |
| 23 | `2026_12_08_100400_create_payments_table` | `payments` |
| 24 | `2026_12_09_100100_create_media_assets_table` | `media_assets` |
| 25 | `2026_12_09_100200_create_restaurant_profile_tables` | `restaurant_profiles`, `restaurant_branding`, `restaurant_social_links` |
| 26 | `2026_12_09_100300_create_branch_hours_tables` | `branch_hours`, `branch_hour_exceptions` |
| 27 | `2026_12_09_100400_create_restaurant_tables_table` | `restaurant_tables` |
| 28 | `2026_12_10_100100_create_menu_structure_tables` | `menus` (+ `archived_at`), `menu_translations`, `menu_branches`, `menu_schedules` |
| 29 | `2026_12_10_100200_create_menu_categories_tables` | `menu_categories`, `category_translations` |
| 30 | `2026_12_10_100300_create_menu_items_tables` | `menu_items`, `menu_item_categories`, `menu_item_translations`, `menu_item_images`, `menu_item_variants`, `menu_item_branches`, `variant_branch_prices` |
| 31 | `2026_12_10_100400_create_menu_modifier_tables` | `modifier_groups`, `modifier_options`, `menu_item_modifier_groups` |
| 32 | `2026_12_10_100500_create_dietary_and_allergen_tables` | `dietary_tags`, `menu_item_dietary_tags`, `allergens` (global), `menu_item_allergens` |
| 33 | `2026_12_11_100100_create_qr_codes_table` | `qr_codes`; unique index `restaurant_tables_branch_id_uq (tenant_id, branch_id, id)` |
| 34 | `2026_12_11_100200_create_visitor_sessions_table` | `visitor_sessions` |
| 35 | `2026_12_11_100300_create_tracking_events_tables` | `qr_scan_events`, `engagement_events` |
| 36 | `2026_12_12_100100_create_campaigns_tables` | `campaigns`, `campaign_rewards`, `campaign_rules`, `campaign_branches`, `campaign_menu_items`, `campaign_categories`, `campaign_schedules`, `campaign_limits` |
| 37 | `2026_12_12_100200_create_coupons_tables` | `coupons`, `coupon_redemptions`, `coupon_redemption_reversals` |
| 38 | `2026_12_12_100300_add_campaign_foreign_key_to_qr_codes` | FK `qr_codes_campaign_fk` |
| 39 | `2026_12_13_100100_create_customers_tables` | `customers`, `customer_consents`, `customer_visits` |
| 40 | `2026_12_13_100200_create_customer_verification_tables` | `customer_verification_challenges`, `customer_sessions`, `notification_logs` |
| 41 | `2026_12_13_100300_add_customer_foreign_keys` | `customer_id` FKs on `visitor_sessions`, `qr_scan_events`, `engagement_events`, `coupons`, `coupon_redemptions` |
| 42 | `2026_12_14_100100_create_loyalty_programs_tables` | `loyalty_programs`, `loyalty_program_branches`, `loyalty_rewards` |
| 43 | `2026_12_14_100200_create_loyalty_ledger_tables` | `loyalty_accounts`, `loyalty_transactions`, `loyalty_point_lots`, `loyalty_point_allocations` |
| 44 | `2026_12_14_100300_create_loyalty_reward_claims_tables` | `loyalty_reward_claims`, `loyalty_reward_redemptions` |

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
| two_factor_* | — | four nullable columns since Phase 12, see *Phase 12 columns* |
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
`menus_tenant_status_sort_ix`. Onboarding creates one draft menu. Phase 06 adds `archived_at` (see below).

### activity_logs (SRS §07.8) — append-only
`id`, `tenant_id` NULL (platform events) FK, `actor_type` VARCHAR(20) (`user`/`system`), `actor_id` NULL,
`action` VARCHAR(100), `subject_type` VARCHAR(50) (table name), `subject_id` NULL, `metadata` JSON NULL,
`ip_address` VARCHAR(45) NULL, `request_id` VARCHAR(64) NULL (additions), `occurred_at` TIMESTAMP.
Indexes: `activity_logs_tenant_time_ix`, `activity_logs_subject_ix`, `activity_logs_actor_ix`, `activity_logs_action_time_ix`.
The model refuses updates and deletes; secret-looking metadata keys are stripped.
Actions so far: `tenant.registered`, `tenant.status_changed`, `tenant.ownership_transferred`,
`platform.role.granted`, `platform.role.revoked`, `platform.user.status_changed`, `employee.invited`,
`employee.invitation_resent`, `employee.invitation_revoked`, `employee.invitation_accepted`, `employee.added`,
`employee.access_updated`, `employee.details_updated`, `employee.deactivated`, `employee.reactivated`,
`role.created`, `role.updated`, `role.deleted`, `branch.created`, `branch.updated`, `branch.status_changed`,
`branch.primary_changed`, `branch.deleted`. Metadata stores ids and codes, never tokens or passwords.

## Phase 03 tables and columns (employees, roles, branch access — ADR-0013)
All additive. The two `ALTER` migrations add nullable `public_id` columns, backfill a ULID for each existing row,
then add the unique index. Existing memberships get `branch_scope = all`, so their access does not change.

### tenant_memberships — added columns
| Column | Type | Notes |
|---|---|---|
| public_id | CHAR(26) | unique `tenant_memberships_public_id_uq`; used in `/employees/{membership}` URLs |
| branch_scope | VARCHAR(20) default `all` | `all` (every branch, including future ones) / `selected` (only `membership_branches`); owners are always `all` |
| deactivated_at | TIMESTAMP NULL | set with `status = inactive` |
| deactivated_by | FK users NULL (`tenant_memberships_deactivated_by_fk`, set null) | |

### roles — added column
`public_id` CHAR(26), unique `roles_public_id_uq`. Custom restaurant roles have `tenant_id` set, `scope = tenant`,
`is_system = false`, code `custom_<slug>`.

### membership_branches (SRS §07.2) — T
`id`, `tenant_id` FK (restrict), `membership_id`, `branch_id`, timestamps. Unique `membership_branches_uq
(membership_id, branch_id)`; indexes `membership_branches_tenant_membership_ix`, `membership_branches_tenant_branch_ix`.
**Composite FKs:** `membership_branches_membership_fk (tenant_id, membership_id) → tenant_memberships (tenant_id, id)`
(cascade) and `membership_branches_branch_fk (tenant_id, branch_id) → branches (tenant_id, id)` (restrict, so a branch
with assigned staff cannot be deleted). A membership can never be linked to another restaurant's branch.

### employee_profiles (SRS §07.2) — T
`id`, `tenant_id` FK, `membership_id` (unique `employee_profiles_membership_uq`), `employee_number` VARCHAR(30) NULL
(unique per restaurant: `employee_profiles_tenant_number_uq (tenant_id, employee_number)`), `job_title` VARCHAR(100)
NULL, `phone` VARCHAR(20) NULL (addition), `employment_status` VARCHAR(20) default `active` (index
`employee_profiles_tenant_status_ix`), timestamps. Composite FK `employee_profiles_membership_fk` (cascade).

### employee_invitations (SRS §07.2) — T
| Column | Type | Notes |
|---|---|---|
| id, tenant_id | | FK `employee_invitations_tenant_fk` |
| public_id | CHAR(26) | unique; used by the re-send and revoke actions |
| email | VARCHAR(191) | lower-cased; index `employee_invitations_email_ix` |
| phone, name, job_title | NULL | prefill the new employee's profile and registration form |
| token_hash | CHAR(64) | **SHA-256** of the emailed token, unique `employee_invitations_token_uq`; the plain token is never stored |
| branch_scope, role_ids (JSON), branch_ids (JSON) | | the access to grant; checked again against the inviter's authority at acceptance |
| invited_by, accepted_by, revoked_by | FK users NULL (set null) | |
| expires_at | TIMESTAMP | `now + TENANCY_INVITATION_TTL_DAYS` (replaced on re-send) |
| last_sent_at, send_count | | re-send cool-down (60 s) and limit (5) |
| accepted_at, membership_id | NULL | composite FK `employee_invitations_membership_fk (tenant_id, membership_id)` (restrict) |
| revoked_at | NULL | |
| pending_email | stored generated: `email` while neither accepted nor revoked, else NULL | unique `employee_invitations_open_uq (tenant_id, pending_email)` allows one open invitation per email |
| timestamps | | index `employee_invitations_tenant_created_ix` |


## Phase 04 tables (subscriptions and billing — ADR-0014)

All four migrations are additive and change no existing table. Money columns are `DECIMAL(18,2)`, currency is `CHAR(3)` (TZS), and timestamps are UTC.

### subscription_plans (SRS §07.1) — platform catalogue, not tenant-owned
| Column | Type | Notes |
|---|---|---|
| id, public_id | | `public_id` unique `subscription_plans_public_id_uq` (platform URLs) |
| code | VARCHAR(50) | unique `subscription_plans_code_uq`; permanent (`starter`, `business`, `premium`) |
| name, description | VARCHAR(100), VARCHAR(255) NULL | |
| status | VARCHAR(20) default `active` | `active` / `archived` (plans are never deleted) |
| is_public | BOOLEAN default true | offered on the pricing page, at registration and on the plan choice (addition) |
| trial_days | SMALLINT UNSIGNED default 14 | |
| sort_order | SMALLINT UNSIGNED default 0 | index `subscription_plans_status_sort_ix (status, sort_order)` |

### subscription_plan_prices (SRS §07.1)
`id`, `plan_id` FK cascade, `currency` CHAR(3), `billing_cycle` VARCHAR(20) default `monthly`, `price` DECIMAL(18,2),
`is_active` (addition), timestamps. Unique `subscription_plan_prices_uq (plan_id, currency, billing_cycle)`.
Editing a price changes only future invoices.

### features (SRS §07.1)
`id`, `code` VARCHAR(100) unique `features_code_uq` (the 13 SRS §11.3 codes), `name`, `description`, `type` (`boolean`
or `limit`, an addition), timestamps.

### plan_features (SRS §07.1)
`id`, `plan_id` FK cascade, `feature_id` FK restrict, `is_enabled`, `usage_limit` INT UNSIGNED NULL (**NULL = unlimited**
for `*.limit` features), timestamps. Unique `plan_features_uq (plan_id, feature_id)`.

### tenant_subscriptions (SRS §07.1) — T, one per restaurant
| Column | Type | Notes |
|---|---|---|
| id, public_id, tenant_id | | unique `tenant_subscriptions_tenant_uq (tenant_id)`, unique `tenant_subscriptions_tenant_id_uq (tenant_id, id)` for composite FKs |
| plan_id | FK restrict | the current plan |
| status | VARCHAR(20) | `trialing` / `active` / `grace` / `restricted`. This is the **stored** status from the hourly job; access uses the status computed from the dates |
| is_trial | BOOLEAN | |
| billing_cycle, currency, price | | snapshot of the current plan price, used for the upgrade credit |
| starts_at, ends_at | TIMESTAMP NULL | current period; index `tenant_subscriptions_status_ends_ix (status, ends_at)` |
| trial_ends_at, grace_ends_at | TIMESTAMP NULL | `grace_ends_at = ends_at + BILLING_GRACE_DAYS` (= `ends_at` after cancellation); index `tenant_subscriptions_grace_ix` |
| cancelled_at, cancel_at_period_end | | cancellation at the end of the period |
| pending_plan_id, pending_plan_starts_at | FK restrict NULL | scheduled downgrade |
| restricted_at | TIMESTAMP NULL | when the job recorded the restriction |
| reminders_sent | JSON NULL | `"<kind>@<ends_at timestamp>" → sent at`; one email per kind per period |

### invoices (SRS §07.1) — T
| Column | Type | Notes |
|---|---|---|
| id, public_id, tenant_id | | unique `invoices_tenant_id_uq (tenant_id, id)` |
| subscription_id | | composite FK `invoices_subscription_fk (tenant_id, subscription_id) → tenant_subscriptions (tenant_id, id)` (restrict) |
| invoice_number | VARCHAR(30) | unique `invoices_number_uq`; `MP-YYYY-000001` from one global sequence |
| type | VARCHAR(20) | `initial` / `renewal` / `upgrade` |
| status | VARCHAR(20) | `issued` (unpaid) / `paid` / `void` |
| plan_id, plan_code, plan_name, billing_cycle, period_starts_at, period_ends_at | | **snapshot**, never recomputed |
| subtotal, tax_rate DECIMAL(5,2), tax, total, amount_paid, currency | | balance = total − amount_paid |
| issued_at, due_at, paid_at, voided_at, void_reason | | index `invoices_tenant_status_due_ix`, `invoices_status_issued_ix` |
| created_by | FK users NULL (set null) | |
| open_subscription_id | stored generated: `subscription_id` while `issued`, else NULL | unique `invoices_one_open_uq` allows **one open invoice per subscription** |

### invoice_items (SRS §07.1) — T
`id`, `tenant_id`, `invoice_id` (composite FK `invoice_items_invoice_fk`, cascade), `description` VARCHAR(255),
`quantity`, `unit_price`, `amount` (negative for an upgrade credit), timestamps.

### payments (SRS §07.1) — T
| Column | Type | Notes |
|---|---|---|
| id, public_id, tenant_id | | |
| invoice_id | | composite FK `payments_invoice_fk (tenant_id, invoice_id) → invoices (tenant_id, id)` (restrict) |
| amount, currency | | never above the invoice balance |
| method | VARCHAR(20) | `bank_transfer` / `mobile_money` / `cash` / `other` |
| reference | VARCHAR(100) | normalised: trimmed, upper case, single spaces |
| status | VARCHAR(20) | `pending` (restaurant notice) / `confirmed` / `rejected` |
| paid_at, confirmed_at, rejected_at, rejection_reason, notes VARCHAR(255) | | |
| submitted_by, recorded_by | FK users NULL (set null) | |
| idempotency_key | CHAR(26) NULL | unique `payments_idempotency_uq`; the form's ULID |
| reference_key | stored generated: `method:reference` unless rejected | unique `payments_reference_uq`: **one non-rejected payment per method and reference**, across all restaurants |

Indexes `payments_tenant_invoice_ix`, `payments_status_created_ix`.

`platform_settings` gains two keys, both rows with no new columns:
- `billing.invoice_sequence`, the invoice counter, locked `FOR UPDATE`;
- `billing.payment_instructions`.


## Phase 05 tables (restaurant profile, branding, hours, tables — ADR-0015)

All are tenant-owned (T): `tenant_id` FK to `tenants` (restrict) and the `BelongsToTenant` scope. References between
tenant-owned rows use composite keys `(tenant_id, id)`, so a row can never point at another restaurant's row.
Phase 05 changes no existing table; `branches` already had `address`, `latitude`, `longitude` and `phone`.

### media_assets (SRS §07.3 / §12 uploads) — T
| Column | Type | Notes |
|---|---|---|
| id, tenant_id | | FK `media_assets_tenant_fk`; unique `media_assets_tenant_id_uq (tenant_id, id)` |
| public_id | CHAR(26) | ULID, unique `media_assets_public_id_uq`; used in URLs (addition) |
| purpose | VARCHAR(20) | `logo`, `cover`, `menu_item`, `category` (addition; the last two since Phase 06), `loyalty_reward` (since Phase 10); index `media_assets_tenant_purpose_ix (tenant_id, purpose, created_at)` |
| disk | VARCHAR(20) | private disk (`MEDIA_DISK`) |
| path | VARCHAR(191) | `tenants/{tenant public_id}/media/{ulid}.webp`, unique `media_assets_path_uq` |
| mime_type | VARCHAR(50) | always `image/webp` (re-encoded) |
| size | INT UNSIGNED | bytes stored |
| width, height | SMALLINT UNSIGNED | stored dimensions (addition) |
| checksum | CHAR(64) | SHA-256 of the stored file (addition) |
| alt_text | VARCHAR(255) NULL | description for screen readers |
| uploaded_by | FK users NULL | `nullOnDelete` |
| timestamps | | |

### restaurant_profiles (SRS §07.3) — T, one per restaurant
| Column | Type | Notes |
|---|---|---|
| id, tenant_id | | unique `restaurant_profiles_tenant_uq` |
| display_name | VARCHAR(150) | name shown to customers; starts as the restaurant name |
| description | TEXT NULL | up to 1,000 characters (validated) |
| logo_media_id, cover_media_id | BIGINT NULL | composite FKs `restaurant_profiles_logo_fk` / `_cover_fk` `(tenant_id, x)` → `media_assets (tenant_id, id)`, restrict. **Replace** the SRS `logo_path` / `cover_path` (ADR-0015) |
| phone | VARCHAR(20) NULL | |
| email | VARCHAR(191) NULL | stored lower-case |
| website | VARCHAR(255) NULL | https only (validated) |
| timestamps | | |

Created at registration; restaurants registered before Phase 05 get one on first use (no backfill needed).

### restaurant_branding (SRS §07.3) — T, one per restaurant
`id`, `tenant_id` unique `restaurant_branding_tenant_uq`, `primary_color` CHAR(7) default `#206bc4`,
`secondary_color` CHAR(7) NULL, `theme` VARCHAR(10) default `auto` (`auto/light/dark`), `layout` VARCHAR(10)
default `list` (`list/grid/compact`), `font` VARCHAR(20) default `system` (`system/serif/rounded/condensed`),
timestamps. Values are allowlisted in the service (`#rrggbb` colours, enums); `secondary_color`, `layout` and `font`
need `branding.advanced`.

### restaurant_social_links (SRS §07.3) — T
`id`, `tenant_id`, `platform` VARCHAR(20) (`facebook/instagram/tiktok/x/youtube/whatsapp`), `url` VARCHAR(255)
(https on the platform's own host), `sort_order` TINYINT, timestamps; unique `restaurant_social_links_platform_uq
(tenant_id, platform)`.

### branch_hours (SRS §07.3) — T
| Column | Type | Notes |
|---|---|---|
| id, tenant_id, branch_id | | composite FK `branch_hours_branch_fk (tenant_id, branch_id)` → `branches`, **cascade** |
| day_of_week | TINYINT | ISO 1 = Monday … 7 = Sunday; index `branch_hours_branch_day_ix` |
| opens_at, closes_at | TIME NULL | local time in `tenants.timezone`; `closes_at <= opens_at` runs past midnight |
| is_closed | BOOLEAN | a closed day is one row with `is_closed = 1` |
| timestamps | | |

Up to 3 periods per day, no overlaps (including spill into the next day); enforced by `BranchHoursService`.

### branch_hour_exceptions (SRS §07.3) — T
`id`, `tenant_id`, `branch_id` (composite FK `branch_hour_exceptions_branch_fk`, cascade), `public_id` CHAR(26)
unique, `date` DATE, `opens_at`/`closes_at` TIME NULL, `is_closed` BOOLEAN, `note` VARCHAR(120) NULL, timestamps;
unique `branch_hour_exceptions_branch_date_uq (branch_id, date)`, index `(tenant_id, branch_id, date)`. An exception
replaces that date's regular hours, including the previous day's overnight spill into it.

### restaurant_tables (SRS §07.3) — T
| Column | Type | Notes |
|---|---|---|
| id, tenant_id, branch_id | | composite FK `restaurant_tables_branch_fk` → `branches`, **restrict** (a branch with tables cannot be deleted) |
| public_id | CHAR(26) | unique `restaurant_tables_public_id_uq` |
| table_number | VARCHAR(20) | unique `restaurant_tables_number_uq (tenant_id, branch_id, table_number)`; case-insensitive through the `utf8mb4_unicode_ci` collation |
| name | VARCHAR(60) NULL | e.g. "Garden terrace" |
| capacity | TINYINT UNSIGNED NULL | 1–100 (validated) |
| status | VARCHAR(20) default `active` | `active/inactive`; index `restaurant_tables_branch_status_ix` |
| timestamps | | unique `restaurant_tables_tenant_id_uq (tenant_id, id)`; since Phase 07 also unique `restaurant_tables_branch_id_uq (tenant_id, branch_id, id)`, the target of the QR code table key (a table with QR codes cannot be deleted) |

## Phase 06 tables (digital menu — ADR-0016)

All are tenant-owned (T) except `allergens`: `tenant_id` FK to `tenants` (restrict) and the `BelongsToTenant` scope.
Every link between tenant-owned rows uses a composite foreign key on `(tenant_id, …)`, so a pivot row can never join
two restaurants (tested by inserting cross-tenant rows directly: MySQL error 1452). Prices are `DECIMAL(18,2)`.
Rows owned by a menu, item, variant or group are deleted with it (cascade); media, allergens and modifier groups in
use are protected (restrict). JSON `translations` columns hold `{"sw": "…"}` for short names (ADR-0016 §3).

### menus — added column
`archived_at` TIMESTAMP NULL (set when archived, cleared on restore or publish).

### menu_translations, category_translations, menu_item_translations — T
`id`, `tenant_id`, owner id (`menu_id` / `category_id` / `menu_item_id`, composite FK, cascade), `locale` VARCHAR(5),
`name` (120 / 120 / 150), `description` TEXT NULL (addition), timestamps. Unique `(owner, locale)`. Only languages
other than the restaurant's default are stored; the base fields hold the default language.

### menu_branches (SRS §07.4) — T
`menu_id`, `branch_id` (composite FKs to `menus` and `branches`, cascade); unique `menu_branches_menu_branch_uq`.
No rows = offered at every branch.

### menu_schedules (SRS §07.4) — T
`menu_id` (cascade), `day_of_week` TINYINT (ISO 1 = Monday … 7), `starts_at`, `ends_at` TIME; index
`menu_schedules_menu_day_ix`. End ≤ start runs past midnight. No rows = always available.

### menu_categories (SRS §07.4) — T
| Column | Type | Notes |
|---|---|---|
| id, tenant_id, menu_id | | composite FK → `menus`, cascade; unique `(tenant_id, id)` and `(tenant_id, menu_id, id)` |
| parent_id | BIGINT NULL | composite FK `(tenant_id, menu_id, parent_id)` → `menu_categories (tenant_id, menu_id, id)`, cascade: a parent is always in the same menu |
| public_id | CHAR(26) | unique |
| name, slug | VARCHAR(120), VARCHAR(80) | unique `menu_categories_menu_slug_uq (menu_id, slug)` |
| description | TEXT NULL | |
| image_id | BIGINT NULL | composite FK → `media_assets`, restrict (one image per category) |
| sort_order, status | INT, VARCHAR(20) | `active`/`hidden`; index `menu_categories_tree_ix (tenant_id, menu_id, parent_id, sort_order)` |

### menu_items (SRS §07.4) — T, the item library
| Column | Type | Notes |
|---|---|---|
| id, tenant_id | | unique `(tenant_id, id)` |
| public_id | CHAR(26) | unique |
| name, slug | VARCHAR(150), VARCHAR(160) | unique `menu_items_tenant_slug_uq (tenant_id, slug)` |
| description | TEXT NULL | ≤ 1,000 characters (validated) |
| base_price, currency | DECIMAL(18,2), CHAR(3) | currency copied from the restaurant (TZS) |
| preparation_minutes | SMALLINT NULL | 1–240 |
| is_featured | BOOLEAN | |
| status | VARCHAR(20) | `active`/`hidden`/`archived`; index `menu_items_tenant_status_ix`; non-archived rows count against `menu_items.limit` |

### menu_item_categories (SRS §07.4) — T
`menu_item_id`, `category_id` (composite FKs, cascade), `sort_order`; unique `(category_id, menu_item_id)`.

### menu_item_images (SRS §07.4) — T
`menu_item_id` (cascade), `media_id` (composite FK → `media_assets`, restrict; unique), `sort_order`, `is_primary`.
At most 4 per item, one primary (service rules).

### menu_item_variants (SRS §07.4 "sizes") — T
`menu_item_id` (cascade), `public_id`, `name` VARCHAR(80), `translations` JSON NULL, `price` DECIMAL(18,2), `status`
(`active`/`inactive`), `sort_order`; unique `(tenant_id, id)`. At most 10 per item.

### menu_item_branches, variant_branch_prices (SRS §07.4) — T
`menu_item_branches`: `menu_item_id`, `branch_id`, `price_override` DECIMAL NULL, `is_available`; unique
`(menu_item_id, branch_id)`. `variant_branch_prices`: `variant_id`, `branch_id`, `price` DECIMAL NULL, `is_available`;
unique `(variant_id, branch_id)`. Composite FKs, cascade. A row exists only while it overrides something.

### modifier_groups, modifier_options, menu_item_modifier_groups (SRS §07.4) — T
`modifier_groups`: `public_id`, `name` VARCHAR(80), `translations`, `min_selection`, `max_selection`, `status`.
`modifier_options`: `modifier_group_id` (cascade), `public_id`, `name`, `translations`, `additional_price`
DECIMAL(18,2), `status`, `sort_order`. `menu_item_modifier_groups`: `menu_item_id` (cascade), `modifier_group_id`
(restrict: a group in use cannot be deleted), `sort_order`; unique `(menu_item_id, modifier_group_id)`.

### dietary_tags, menu_item_dietary_tags (SRS §07.4) — T
`dietary_tags`: `code` VARCHAR(30) (default codes or `c-{ulid}`), `name` VARCHAR(60), `translations`, `is_default`,
`sort_order`; unique `(tenant_id, code)`. Pivot `menu_item_dietary_tags` unique `(menu_item_id, dietary_tag_id)`,
cascade both ways.

### allergens (SRS §07.4) — global, not tenant-owned
`code` VARCHAR(30) unique, `name` VARCHAR(60) (English; Swahili through `lang/sw.json`), `sort_order`. The 14 major
allergens, inserted by `MenuReferenceSeeder`. Pivot `menu_item_allergens` (T): `menu_item_id` (cascade),
`allergen_id` (restrict); unique `(menu_item_id, allergen_id)`.

## Phase 07 tables (QR codes and engagement — ADR-0017)

All tenant-owned (T): `tenant_id` FK to `tenants` (restrict) and the `BelongsToTenant` scope.

### qr_codes (SRS §07.5) — T
| Column | Type | Notes |
|---|---|---|
| id, tenant_id | | unique `qr_codes_tenant_id_uq (tenant_id, id)` (target of the scan events key) |
| public_id | CHAR(26) | ULID for staff URLs; unique `qr_codes_public_id_uq` |
| public_token | VARCHAR(32) `ascii_bin` | 20-character base62 random token in `/q/{token}`; **globally** unique `qr_codes_token_uq`, case-sensitive; never changed |
| type | VARCHAR(20) | `restaurant`, `branch`, `table`, `campaign` (since Phase 08), `loyalty` (since Phase 10) enabled; `feedback` reserved |
| branch_id | BIGINT NULL | composite FK `qr_codes_branch_fk (tenant_id, branch_id)` → `branches`, **restrict** |
| table_id | BIGINT NULL | composite FK `qr_codes_table_fk (tenant_id, branch_id, table_id)` → `restaurant_tables (tenant_id, branch_id, id)`, **restrict** |
| campaign_id | BIGINT NULL | composite FK `qr_codes_campaign_fk (tenant_id, campaign_id)` → `campaigns`, **restrict** (Phase 08) |
| name | VARCHAR(80) | staff-facing name |
| status | VARCHAR(20) default `active` | `active/inactive`; index `qr_codes_tenant_status_ix (tenant_id, status, type)` |
| design_settings | JSON NULL | `foreground` (#rrggbb, ≥ 4.5:1 on white), `logo`, `label` (≤ 40), `caption` |
| created_by | BIGINT NULL | FK `users`, null on delete |
| deactivated_at | TIMESTAMP NULL | |
| timestamps | | index `qr_codes_branch_table_ix (tenant_id, branch_id, table_id)` |

CHECK `qr_codes_destination_chk`: restaurant → no branch and no table; branch → branch, no table; table → branch and
table; reserved types → no table.

### visitor_sessions (SRS §07.5) — T
`public_id` CHAR(64) `ascii_bin` = HMAC-SHA256 of the visitor cookie and the tenant id (unique
`visitor_sessions_public_uq (tenant_id, public_id)`); `customer_id` BIGINT NULL (no FK until Phase 09);
`device_type` VARCHAR(10) (`mobile/tablet/desktop`, deviation); `first_seen_at`, `last_seen_at`, `expires_at`
(index; rows past it are deleted daily). Unique `(tenant_id, id)`. No IP address or user agent column.

### qr_scan_events (SRS §07.5) — T
`qr_code_id` (composite FK `(tenant_id, qr_code_id)` → `qr_codes`, restrict), `branch_id` and `table_id` (deviation)
copied from the code at scan time (composite FKs, restrict), `visitor_id` (FK `visitor_sessions`, **set null** on
delete), `customer_id` NULL (no FK yet), `device_type`, `scanned_at`. Indexes by tenant and time, code and time, branch
and time. No `created_at`/`updated_at`.

### engagement_events (SRS §07.5) — T
`visitor_id` (FK, set null), `customer_id` NULL, `branch_id` (composite FK, cascade), `event_type` VARCHAR(30)
(`visit`, `qr_scan`, `menu_view`, `item_view`; since Phase 08 `offer_view`, `coupon_claim`, `coupon_redeem`),
`subject_type` VARCHAR(30) NULL (`menu`, `menu_item`, `campaign`, `coupon`), `subject_id`,
`occurred_at`. Indexes by type and time, subject, branch and time. No search words or other free text.

## Phase 08 tables (campaigns and coupons — ADR-0018)

All tenant-owned (T): `tenant_id` FK to `tenants` (restrict), composite `(tenant_id, …)` FKs to other tenant tables,
and the `BelongsToTenant` scope. Money is DECIMAL(18,2). Campaigns are never deleted (they are archived); the
companion tables cascade only if a campaign row were removed by hand.

### campaigns (SRS §07.6) — T
| Column | Type | Notes |
|---|---|---|
| id, tenant_id | | unique `campaigns_tenant_id_uq (tenant_id, id)` |
| public_id | CHAR(26) | ULID used in URLs; unique |
| name | VARCHAR(80) | internal name |
| title | VARCHAR(120) | what customers see |
| description, terms | TEXT NULL | `terms` is a deviation |
| banner_id | BIGINT NULL | composite FK `campaigns_banner_fk` → `media_assets`, restrict |
| offer_type | VARCHAR(20) | `standard`, `happy_hour`, `spending` enabled; `welcome`, `returning`, `birthday`, `exclusive` (since Phase 09), `loyalty` (since Phase 10) enabled |
| audience | VARCHAR(20) default `anyone` | deviation; `verified` reserved for Phase 09 |
| priority | SMALLINT | 0–100, higher first |
| starts_at, ends_at | TIMESTAMP NULL | UTC; both set when published |
| status | VARCHAR(20) default `draft` | `draft/scheduled/active/paused/ended/archived` |
| is_stackable | BOOLEAN | |
| voucher_validity_minutes | INT default 1440 | deviation; 15–129,600 |
| created_by | BIGINT NULL | FK `users`, null on delete (deviation) |
| published_at, paused_at, ended_at, archived_at | TIMESTAMP NULL | deviation (lifecycle times) |

CHECK `campaigns_values_chk` (status and audience values, `ends_at > starts_at`, validity range). Indexes
`(tenant_id, status, starts_at)`, `(status, starts_at)`, `(status, ends_at)` (scheduler).

### campaign_rewards (SRS §07.6) — T, one per campaign
`reward_type` (`percentage/fixed/free_item/bogo`), `discount_value` DECIMAL NULL, `reward_item_id` (composite FK →
`menu_items`, **restrict**), `quantity`, `max_discount_amount` DECIMAL NULL. CHECK `campaign_rewards_values_chk`: a
percentage is 0 < value ≤ 100; a fixed amount has a value and no cap; a free item has an item and no value; BOGO has
neither.

### campaign_rules (SRS §07.6) — T
`rule_type` VARCHAR(30), `operator` VARCHAR(10), `rule_value` VARCHAR(40); unique `(campaign_id, rule_type)`. CHECK
`campaign_rules_allowlist_chk`: only `min_spend gte` and `min_eligible_quantity gte` (nothing executable is stored).

### campaign_branches, campaign_menu_items, campaign_categories (SRS §07.6) — T
Link rows with composite FKs; unique per campaign. Branches **restrict** (a branch with offers cannot be deleted);
items and categories cascade (deleting an item or category removes it from offers).

### campaign_schedules (SRS §07.6) — T
`day_of_week` 1–7 (ISO), `starts_at`, `ends_at` TIME in the restaurant timezone. CHECK
`campaign_schedules_window_chk` (`ends_at > starts_at`: no window crosses midnight).

### campaign_limits (SRS §07.6) — T, one per campaign
`max_claims` (required to publish), `max_redemptions` NULL, `per_customer_limit` NULL (1–100, used since Phase 09:
non-void vouchers per verified customer, ADR-0019 §13),
`claimed_count`, `redeemed_count` (changed only under the campaign and limits row locks). CHECK
`campaign_limits_counts_chk`: counts never exceed their maxima, `redeemed_count ≤ claimed_count`.

### coupons (SRS §07.6) — T
| Column | Type | Notes |
|---|---|---|
| campaign_id | BIGINT | composite FK → `campaigns`, restrict |
| customer_id | BIGINT NULL | the verified holder; composite FK `coupons_customer_fk` → `customers`, restrict (Phase 09) |
| visitor_id | BIGINT NULL | FK `visitor_sessions`, set null |
| branch_id | BIGINT NULL | where it was claimed; composite FK → `branches`, restrict (deviation) |
| public_id | CHAR(26) | ULID in the holder's link |
| code_hash | CHAR(64) `ascii_bin` | HMAC-SHA256 of the code with `APP_KEY`; unique `(tenant_id, code_hash)` |
| code_suffix | CHAR(4) | last 4 characters, for staff lists |
| code_ciphertext | TEXT | encrypted code for the holder's page (deviation) |
| access_token_hash | CHAR(64) | sha256 of the link token (deviation) |
| status | VARCHAR(20) | `claimed/redeemed/expired/void` |
| claimed_at, expires_at | TIMESTAMP | index `(status, expires_at)` for the expiry job |
| redeemed_at, voided_at | TIMESTAMP NULL | deviation |

CHECK `coupons_status_chk` (status values, `expires_at > claimed_at`, `redeemed_at` set exactly when redeemed). The
plain code is not stored.

### coupon_redemptions (SRS §07.6) — T
`public_id` (deviation), `coupon_id` (**unique**: a voucher is redeemed at most once), `campaign_id` (deviation),
`branch_id`, `customer_id` NULL, `redeemed_by` (FK `users`, set null), `purchase_amount`, `eligible_amount`
(deviation), `discount_amount`, `receipt_reference` VARCHAR(40), `receipt_key` (normalised, deviation; index
`(tenant_id, branch_id, receipt_key)` for the one-voucher-per-receipt check), `qualifying_items` JSON (public id,
quantity, unit price; deviation), `idempotency_key` (unique per restaurant; deviation), `redeemed_at`, `reversed_at`
(deviation). CHECK `coupon_redemptions_amounts_chk` (purchase > 0, eligible ≤ purchase, 0 < discount ≤ purchase).

### coupon_redemption_reversals (SRS §07.6) — T
`redemption_id` (unique, composite FK, restrict), `reason` VARCHAR(255), `reversed_by` (FK `users`, set null),
`reversed_at`.

## Phase 09 tables (customers, verification, visits — ADR-0019)

Migrations `2026_12_13_100100_create_customers_tables`, `..._100200_create_customer_verification_tables`,
`..._100300_add_customer_foreign_keys`. All additive; the last one checks for orphan `customer_id` values before
adding each foreign key and stops with an error if it finds any.

### customers (SRS §07.7) — T
| Column | Type | Notes |
|---|---|---|
| public_id | CHAR(26) | ULID used in staff URLs |
| name | VARCHAR(80) NULL | |
| phone_hash, email_hash | CHAR(64) `ascii_bin` NULL | HMAC blind index per restaurant; unique `(tenant_id, phone_hash)`, `(tenant_id, email_hash)` (deviation) |
| phone_ciphertext, email_ciphertext | TEXT NULL | Laravel encryption of the E.164 number / lower-case email (deviation) |
| phone_verified_at, email_verified_at | TIMESTAMP NULL | |
| birth_month, birth_day | TINYINT NULL | no year (deviation from `birthday`) |
| birthday_set_at | TIMESTAMP NULL | birthday offers need it 30 days old |
| status | VARCHAR(20) | `active/blocked/erased` |
| visit_code_hash, visit_code_expires_at | CHAR(64) / TIMESTAMP NULL | current visit code (HMAC), unique per restaurant |
| registered_at, last_seen_at, erased_at | TIMESTAMP | `last_seen_at` drives retention |

Unique `(tenant_id, id)` for composite FKs. CHECK `customers_state_chk`: status values, month 1–12 and day 1–31 both
set or both empty, a non-erased customer has a phone or email hash, `erased_at` set exactly when erased. Rows are
never deleted (erasure empties them).

### customer_consents (SRS §07.7) — T
`customer_id` (composite FK, restrict), `consent_type` (`service/marketing`), `policy_version` VARCHAR(20), `source`
(`portal/staff/erasure/retention`, deviation), `granted_at`, `revoked_at` NULL, generated `active_type`
(= type while not revoked) with unique `(customer_id, active_type)`: one active consent per type, history kept.

### customer_visits (SRS §07.7) — T
| Column | Type | Notes |
|---|---|---|
| public_id | CHAR(26) | deviation |
| customer_id, branch_id | BIGINT | composite FKs → `customers`, `branches`, restrict |
| verified_by | BIGINT NULL | FK `users`, set null |
| receipt_reference | VARCHAR(40) | as typed |
| receipt_key | VARCHAR(40) `ascii_bin` | normalised (deviation) |
| purchase_amount | DECIMAL(18,2) | > 0 |
| source | VARCHAR(20) | `staff/redemption` (deviation) |
| coupon_redemption_id | BIGINT NULL | unique; composite FK → `coupon_redemptions` (deviation) |
| idempotency_key | VARCHAR(64) | unique per restaurant (deviation) |
| status | VARCHAR(20) | `recorded/reversed` |
| active_receipt_key | generated | `receipt_key` while recorded; unique `(tenant_id, branch_id, active_receipt_key)` |
| visited_at, reversed_at, reversed_by, reversal_reason | | reversal within 7 days (deviation) |

CHECK `customer_visits_chk` (amount > 0, status and source values, `reversed_at` set exactly when reversed).

### customer_verification_challenges (SRS §07.8) — T
`public_id` (deviation), `customer_id` NULL (composite FK, cascade), `channel` (`email/sms`, deviation), `destination_hash` (blind index; deviation from a plain `destination`),
`destination_hint` (masked), `destination_ciphertext` (encrypted, to create the customer on success), `code_hash`
(HMAC with the challenge id), `binding_hash` (sha256 of the browser secret), `attempts` (≤ 20 by CHECK, 5 by
config), `expires_at`, `verified_at`, `invalidated_at`. Deleted 24 hours after creation.

### customer_sessions — T (deviation: new table)
`customer_id` (composite FK, cascade), `token_hash` CHAR(64) unique, `created_at`, `last_used_at`, `expires_at`,
`revoked_at`.

### notification_logs (SRS §07.8)
`tenant_id` NULL (FK, restrict), `recipient_type`, `recipient_id` NULL, `channel`, `purpose`, `destination_hint`
NULL (masked; emptied on erasure), `status` (`sent/failed/skipped`), `provider`, `error` (exception class only),
`sent_at`, `created_at`. CHECK: `sent_at` set exactly when sent. Deleted after 90 days. `notification_templates` is not
created (ADR-0019 §15).

### Customer foreign keys added to earlier tables
`visitor_sessions_customer_fk`, `qr_scan_events_customer_fk`, `engagement_events_customer_fk`,
`coupons_customer_fk`, `coupon_redemptions_customer_fk`: `(tenant_id, customer_id)` → `customers (tenant_id, id)`,
restrict.

## Phase 10 tables (loyalty points, stamps and rewards — ADR-0020)

Migrations `2026_12_14_100100_create_loyalty_programs_tables`, `..._100200_create_loyalty_ledger_tables`,
`..._100300_create_loyalty_reward_claims_tables`. All additive and new. Every table has `tenant_id` and a unique
`(tenant_id, id)`; every reference is a composite FK `(tenant_id, x_id)`, **restrict** unless stated. Units are
whole numbers: signed BIGINT on transactions and allocations, unsigned on lots.

### loyalty_programs (SRS §07.7) — T
| Column | Type | Notes |
|---|---|---|
| public_id | CHAR(26) | ULID (deviation) |
| name, description | VARCHAR(80), TEXT NULL | |
| program_type | VARCHAR(20) | `points` or `visits` (stamps); fixed once a customer has joined |
| earning_rate | INT | 1–10,000 points per spend unit, or stamps per visit |
| spend_unit | DECIMAL(18,2) NULL | TZS per earning step; required for `points`, empty for `visits` |
| min_spend | DECIMAL(18,2) NULL | > 0; nothing earned below it (deviation) |
| welcome_bonus, birthday_bonus | INT | 0–1,000,000 (deviation) |
| expiry_days | SMALLINT NULL | 1–3650; empty = never expire; applies to new lots |
| status | VARCHAR(20) | `draft/active/paused/archived` |
| live_marker | generated, stored | 1 while active or paused; unique `loyalty_programs_live_uq (tenant_id, live_marker)` = one live programme |
| created_by, activated_at, paused_at, archived_at | | deviation |

CHECK `loyalty_programs_chk` (type, status, rate, spend unit per type, min spend, bonus caps, expiry range).

### loyalty_program_branches (SRS §07.7) — T
`program_id` (composite FK, cascade), `branch_id` (composite FK, restrict); unique `(program_id, branch_id)`.

### loyalty_rewards (SRS §07.7) — T
| Column | Type | Notes |
|---|---|---|
| public_id | CHAR(26) | deviation |
| program_id | BIGINT | composite FK, restrict |
| name, description | VARCHAR(80), TEXT NULL | |
| image_id | BIGINT NULL | composite FK → `media_assets` (`loyalty_reward`), deviation |
| required_units | INT | 1–100,000,000 |
| reward_type | VARCHAR(20) | `free_item`, `fixed`, `percentage` |
| reward_value | DECIMAL(18,2) NULL | amount off, or 1–100 % |
| max_discount_amount | DECIMAL(18,2) NULL | cap for percentages (deviation) |
| reward_item_id | BIGINT NULL | composite FK → `menu_items` for free items (deviation) |
| stock_limit, claimed_count | INT NULL, INT | CHECK `claimed_count <= stock_limit` (deviation) |
| per_customer_limit | SMALLINT NULL | 1–1000 (deviation) |
| validity_days | SMALLINT | 1–365, default 30 (deviation) |
| sort_order, status | | `active/inactive/archived` |

CHECK `loyalty_rewards_chk` ties `reward_value`, `reward_item_id` and `max_discount_amount` to the type.

### loyalty_accounts (SRS §07.7) — T
| Column | Type | Notes |
|---|---|---|
| public_id | CHAR(26) | deviation |
| customer_id, program_id | BIGINT | composite FKs; unique `loyalty_accounts_customer_uq (customer_id, program_id)` |
| membership_number | CHAR(8) | random digits; unique per restaurant (deviation) |
| points_balance, stamps_balance | BIGINT | summary balances, written only by `LoyaltyLedgerService`; CHECK ≥ 0 |
| status | VARCHAR(20) | `active/closed`; CHECK closed ⇔ `closed_at` |
| enrolled_at, welcome_bonus_at, birthday_bonus_year, last_activity_at, closed_at | | deviation (bonus markers) |

### loyalty_transactions (SRS §07.7 "ledger") — T, append-only
| Column | Type | Notes |
|---|---|---|
| public_id | CHAR(26) | deviation |
| account_id, branch_id NULL | BIGINT | composite FKs |
| transaction_type | VARCHAR(20) | `earn`, `bonus`, `adjust`, `claim`, `refund`, `reverse`, `expire`, `forfeit` |
| unit_type | VARCHAR(10) | `points/stamps` (deviation) |
| amount | BIGINT | signed, ≠ 0; sign fixed per type by CHECK (adjust either) |
| balance_after | BIGINT | ≥ 0 (deviation) |
| source_type, source_id | VARCHAR(30), BIGINT NULL | `customer_visit`, `reward_claim`, `adjustment`, `point_lot`, `account`, `transaction` (refunds and reversals point at the original) |
| reverses_id | BIGINT NULL | unique; required for `reverse` (deviation) |
| idempotency_key | VARCHAR(80) | unique `(tenant_id, idempotency_key)`: `earn:visit:{id}`, `expire:lot:{id}`, `refund:claim:{id}`, … |
| reason, created_by, occurred_at, created_at | | no `updated_at`; the model refuses updates and deletes |

### loyalty_point_lots — T (SRS §07.7)
`account_id`, `earning_transaction_id` (unique; the credit that created it), `unit_type`, `original_points` > 0,
`remaining_points` ≤ original (unsigned), `expires_at` NULL, `expired_at` NULL. CHECK `expired_at IS NULL OR
remaining_points = 0`. Index `(expires_at, remaining_points)` for the expiry job.

### loyalty_point_allocations — T (SRS §07.7), append-only
`transaction_id`, `point_lot_id`, `points` (signed, ≠ 0: negative takes from a lot, positive gives back); unique
`(transaction_id, point_lot_id)`.

### loyalty_reward_claims (SRS §07.7) — T
| Column | Type | Notes |
|---|---|---|
| public_id | CHAR(26) | voucher page address |
| account_id, reward_id | BIGINT | composite FKs |
| code_hash | CHAR(64) | HMAC of the 10-character code; unique per restaurant (deviation) |
| code_suffix, code_ciphertext | CHAR(4), TEXT | last 4 for staff lists; encrypted copy for the owner (deviation) |
| unit_type, units_spent | | units_spent > 0 |
| status | VARCHAR(20) | `issued/redeemed/expired/void` |
| claim_transaction_id, refund_transaction_id NULL | BIGINT | both unique; an expired claim must have its refund |
| idempotency_key | VARCHAR(64) | unique per restaurant |
| claimed_at, expires_at, redeemed_at, voided_at, voided_by, void_reason | | CHECK `expires_at > claimed_at`; void ⇔ `voided_at` |

### loyalty_reward_redemptions (SRS §07.7) — T
`public_id`, `claim_id` (**unique**: one redemption per voucher), `branch_id`, `redeemed_by`, `receipt_reference`,
`receipt_key` (normalised), `purchase_amount` NULL (> 0), `idempotency_key` (unique per restaurant), `redeemed_at`,
`reversed_at`, `reversed_by`, `reversal_reason` (CHECK both or neither).

## Phase 11 tables (analytics, feedback and platform operations — ADR-0021)

Migrations `2026_12_15_100100_create_analytics_tables`, `..._100200_create_feedback_tables`,
`..._100300_create_platform_operations_tables`. All additive and new. Restaurant tables have `tenant_id` and composite
FKs `(tenant_id, x_id)` (restrict unless stated). Values are DECIMAL(18,2); times UTC.

### analytics_daily (SRS §07.8) — T, rebuilt by jobs
| Column | Type | Notes |
|---|---|---|
| branch_id | BIGINT NULL | composite FK to branches; NULL = whole-restaurant row |
| branch_key | BIGINT, generated | `IFNULL(branch_id, 0)` (deviation, for the unique key) |
| metric_date | DATE | restaurant's local day |
| metric_code | VARCHAR(40) ascii | `MetricCatalog` code, e.g. `qr.scans`, `purchase.verified` |
| dimension_key | VARCHAR(40) ascii | `''`, `qr:{id}`, `menu:{id}`, `category:{id}`, `item:{id}`, `campaign:{id}`, `reward:{id}`, `points`, `stamps` |
| metric_value | DECIMAL(18,2) | only non-zero values are stored |
| computed_at | TIMESTAMP | (deviation) |
Unique `(tenant_id, metric_date, metric_code, branch_key, dimension_key)`; indexes `(tenant_id, metric_code,
metric_date)` and `(metric_code, metric_date)` for platform usage.

### report_exports — T (deviation: queued exports)
`public_id`, `user_id` (cascade), `report`, `format` (csv/xlsx/pdf), `filters` JSON (dates, branch ids, campaign id),
`status` (queued/running/ready/failed/expired), `row_count`, `file_path` (private disk), `file_size`, `error`,
`completed_at`, `expires_at` (24 h). CHECK: a ready export has a file and a completion time.

### scheduled_task_runs — platform (deviation: job heartbeat)
`task` (unique), `expected_every_minutes`, `last_started_at` (queued by the scheduler), `last_finished_at`,
`last_status` (success/failed), `last_duration_ms`, `last_error` (short, no payload), `last_success_at`.

### customer_feedback (SRS §07.8) — T
| Column | Type | Notes |
|---|---|---|
| public_id | CHAR(26) | ULID |
| branch_id, customer_id | BIGINT NULL | composite FKs; NULL = whole restaurant / anonymous |
| visitor_id, qr_code_id | BIGINT NULL | FK, null on delete |
| rating | TINYINT | CHECK 1–5 |
| comment | TEXT NULL | ≤ 1,000 characters; emptied on erasure and after 24 months |
| wants_reply | BOOLEAN | CHECK only with a customer |
| locale | VARCHAR(5) | `en`/`sw` |
| status | VARCHAR(20) | new, read, responded, hidden, archived; CHECK hidden ⇔ `hidden_at` |
| dedupe_key | CHAR(64) NULL | HMAC of restaurant, branch, local day and customer/browser; unique per restaurant |
| submitted_at, read_at, responded_at, hidden_at, hidden_by, hidden_reason, comment_erased_at | | |

### feedback_responses (SRS §07.8) — T
`public_id`, `feedback_id` (composite FK), `user_id` (null on delete), `response` (≤ 2,000), `notified_at` (set when
the reply was queued by e-mail).

### review_links (SRS §07.8) — T
`public_id`, `branch_id` NULL (composite FK), `provider` (google/tripadvisor/facebook/other), `label`, `url`
(VARCHAR(500), CHECK `https://%`), `status` (active/inactive), `sort_order`.

### platform_settings (SRS §07.5) — platform
Unchanged since Phase 01 (`setting_key`, JSON `setting_value`).

### platform_announcements (SRS §07.5) — platform
`public_id`, `title` (120), `content` (plain text), `audience` (all/owners/plans), `plan_codes` JSON, `starts_at`,
`ends_at` NULL (CHECK after start), `status` (draft/published/archived; published needs `published_at`),
`created_by`. **platform_announcement_dismissals** (deviation): unique `(announcement_id, user_id)`, cascade.

### support_tickets (SRS §07.5) — T
`public_id`, `created_by`, `subject` (150), `priority` (low/normal/high/urgent), `status` (open, in_progress,
waiting_on_restaurant, resolved, closed; CHECK closed ⇔ `closed_at`), `assigned_to` (platform user),
`last_message_at`. **support_ticket_messages** (SRS §07.5): `ticket_id` (composite FK), `user_id`, `author_side`
(restaurant/platform), `message`.

### notification_templates (SRS §07.8)
`tenant_id` NULL (platform template; per-restaurant templates postponed), `tenant_key` generated, `channel` (`mail`),
`event_code`, `locale` (en/sw), `subject`, `content`, `updated_by`. Unique `(tenant_key, channel, event_code,
locale)`.

## Coordination with later phases (additive only)
| Phase | Adds | References |
|---|---|---|
| 12 | two-step sign-in columns on `users`; backups read every table | — |

## Phase 12 columns (two-step sign-in — ADR-0022 §1)
Migration `2026_12_16_100100_add_two_factor_to_users` (additive; `down()` drops the four columns):

| Column on `users` | Type | Notes |
|---|---|---|
| two_factor_secret | TEXT NULL | TOTP secret, encrypted with `APP_KEY` (cast `encrypted`); hidden from serialisation |
| two_factor_recovery_codes | TEXT NULL | encrypted JSON list of HMAC-SHA256 hashes (keyed with `APP_KEY`) of the unused recovery codes |
| two_factor_confirmed_at | TIMESTAMP NULL | set when the first code is confirmed; two-step sign-in counts only from then |
| two_factor_last_step | BIGINT UNSIGNED NULL | last accepted 30-second step, so a code cannot be used twice (updated under a row lock) |

Backups (`storage/backups`, not a table) save every table; `sessions`, `cache`, `cache_locks`, `jobs` and
`job_batches` without rows (ADR-0022 §2). 48 migrations and 100 tables in total.

## Pending (later phases)

No further SRS tables are pending. Phase 12 is the last phase of the SRS plan.
