# Phase 03 handover

- **Base:** `main` @ `ea5a236c413b5d90b49e7e30020d57a793672ef9` (Phase 02 merged, PR #2)
- **Branch:** `phase/03-access` (head SHA reported at Gate A and in the PR)
- **Status:** ready for review, not merged.

## Completed
- **Employees:** invite or add, edit access and details, deactivate or reactivate. Access is revoked on the member's
  next request.
- **Invitations:** hashed, expiring, single-use tokens bound to the invited email. They work for people who already
  have an account, including at another restaurant.
- **Roles:** custom roles and cloning of system roles.
- **Branch access:** all or selected branches, enforced by the `tenant.permission` and `tenant.branch` middleware.
- **No privilege escalation:** enforced in the services and the policies.
- **Ownership:** single owner, transfer, and last-owner protection.
- **Branches:** basic branch management.
- **Platform Users:** a list and detail screen with suspend/reactivate and platform-role grant/revoke.
- **Audit:** every access change is written to the activity log.
- **Language:** Swahili for every new screen and email.

Details are in implementation.md and ADR-0013.

## Dependencies introduced
None. No new Composer or npm packages.

## Migration and rollback
**Upgrade:**
1. Back up the database.
2. Deploy the code.
3. Run `php artisan migrate --force`. It applies 5 additive migrations and backfills `public_id` on memberships and
   roles; existing memberships get `branch_scope = all`.
4. Run `php artisan db:seed --class=ProductionSeeder --force`. It adds the 3 new platform permissions (idempotent).
5. Run `php artisan optimize`.
6. Make sure the queue cron is running: invitation emails are queued.

See docs/deployment.md.

**Rollback:**
- **Code:** redeploy the Phase 02 release. It ignores the new tables and columns, so leaving the schema in place is
  safe.
- **Schema:** only where no real data exists, run `php artisan migrate:rollback --step=5`. This drops the invitations,
  profiles and branch assignments and removes the new membership and role columns. On production, restore the
  pre-deployment backup instead.
- **Permissions:** the 3 new rows in `permissions` are harmless to Phase 02.

## Local verification
```bash
git checkout phase/03-access
composer install && npm ci && npm run build
php artisan migrate && php artisan db:seed
DB_USERNAME=... DB_PASSWORD=... php vendor/bin/phpunit            # expect OK (344 tests)
php vendor/bin/phpunit tests/Feature/Access tests/Feature/Platform/PlatformUsersTest.php tests/Feature/Database/AccessSchemaTest.php
vendor/bin/pint --test
php artisan serve   # plus `php artisan queue:work` and MAIL_MAILER=log to see invitation links in storage/logs
```

To try it manually:
1. Register a restaurant and approve it in **Platform → Restaurants**.
2. In the workspace, open **Employees → Add employee → Send an invitation**.
3. Copy the link from `storage/logs/laravel.log`, open it in a private window, register, and check what the new
   waiter can see.
4. Limit a manager to one branch and confirm the other branch's edit page returns 403.

## Known issues and follow-ups
1. **Merged remote branches** `phase/01-foundation` and `phase/02-tenancy` still exist. The session's GitHub proxy
   refuses branch deletion, so delete them in the GitHub UI.
2. **Phone-only staff:** not supported. An email is required for invitations and accounts.
3. **Owner MFA:** deferred to Phase 12.
4. **Audit-log viewer:** none yet. The employee page shows recent access changes, and the platform user page shows
   recent account activity.
5. **Plan limits:** there is no limit on the number of employees or branches until Phase 04.
6. **Slug changes:** branch slugs can be changed freely because nothing public uses them yet. Phase 07 public URLs
   will need redirects if a slug changes.
7. **Inherited:** no Content-Security-Policy yet; trusted proxies still need to be configured for production.

## Phase 04 (Subscription plans, billing and features) prerequisites (not implemented)
- **Merge:** Phase 03 merged to `main`, with CI green on MySQL 8.0 and MariaDB 10.11.
- **Tables (additive, SRS §07.1):**
  - `subscription_plans`, `subscription_plan_prices` (DECIMAL(18,2), TZS);
  - `features`, `plan_features` (limits such as `employees.max`, `branches.max`, `menus.max`);
  - `tenant_subscriptions` (tenant_id, plan, status trial/active/past_due/cancelled/expired, period dates; one
    current subscription per tenant via a generated-column unique key, following the `branches_one_primary_uq`
    pattern);
  - `invoices`, `invoice_items`, `payments` (tenant-owned; composite FKs `(tenant_id, id)`).
- **Starting point:** onboarding already records `tenant_settings.onboarding.plan_intent = trial`. Phase 04 should
  convert it into a trial subscription, as an idempotent backfill for existing tenants.
- **Middleware:** `EnsureSubscriptionActive` and `EnsureFeatureEnabled`.
  - Add them to the `/app/{tenant}` group after `tenant.active` and before `tenant.permission`.
  - Register them as Livewire persistent middleware, like `tenant.permission`.
  - Keep `subscription.*` routes reachable while a subscription is lapsed, so owners can renew.
- **Permissions:**
  - `subscription.view` and `subscription.manage` already exist. `subscription.manage` is owner-only
    (`PermissionCatalog::OWNER_ONLY`) and must stay excluded from custom roles.
  - Platform billing screens need new `platform.plans.*` and `platform.billing.*` codes in `PermissionCatalog`,
    seeded for Owner and Administrator, with Support given view access only.
- **Limits to enforce in services:**
  - Inside the same transactions, check limits in `EmployeeService::invite/add` (count active memberships plus open
    invitations) and in `BranchService::create`, under the tenant row lock already used for ownership.
  - Reactivation must also respect limits.
- **Payments:** no live charges or messages without separate approval. Integrations such as Snippe mobile money must
  have sandbox credentials supplied by the owner through the environment, never committed. Webhooks must be
  signature-verified and idempotent.
- **Use these existing pieces:**
  - `AuditService` for plan and subscription changes;
  - `TenantStatusService` if non-payment should suspend restaurants (owner decision needed);
  - `Jobs\Concerns\TenantAware` for invoice mail;
  - `AccessAuthority` unchanged.
- **Owner decisions needed:**
  - trial length;
  - grace period;
  - what is blocked when a subscription lapses (read-only workspace vs. full block);
  - which plan limits apply to existing restaurants;
  - VAT and invoice numbering format;
  - the payment provider.
