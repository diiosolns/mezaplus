# Phase 04 handover

- **Base:** `main` @ `20de7dc9f6b007d212cb272d89c1081bd29165db` (Phase 03 merged, PR #3)
- **Branch:** `phase/04-billing` (head SHA reported at Gate A and in the PR)
- **Status:** ready for review, not pushed, not merged.

## Completed
- **Plans and features:** 13 features, 3 proposed plans (seeded, editable in the platform plan builder).
- **Subscriptions:** one per restaurant; trial (14 days), active, grace (7 days), restricted; renew, cancel at period
  end and resume, upgrade with pro-rated invoice, downgrade at period end, platform plan change and extension.
- **Invoices and manual payments:** numbered invoices; payment notices confirmed or rejected by the platform;
  platform-recorded payments; void; duplicate references and double submits refused.
- **Limits and features:** `FeatureAccessService::reserve()` on branches and employees; `subscription.active` and
  `feature:` middleware; recovery screens stay reachable while restricted.
- **Jobs:** hourly status/renewal processing, daily reminders (7/3/1 days, expiry).
- **Onboarding:** plan choice on `/register` and on platform-created restaurants (trial or paid start).
- **UI:** restaurant Subscription and invoice pages; platform Plans, Subscriptions, Invoices, Payments, payment
  instructions; live `/pricing`. Swahili for every new screen and email.
- **Audit:** every plan, subscription, invoice and payment change is in the activity log.

Details: implementation.md and ADR-0014.

## Dependencies introduced
None. No new Composer or npm packages.

## Migration and rollback
**Upgrade** (see docs/deployment.md):
1. Back up the database.
2. Deploy the code.
3. `php artisan migrate --force` — 4 additive migrations (8 new tables); no existing table is changed.
4. `php artisan db:seed --class=ProductionSeeder --force` — adds 4 platform permissions, 13 features and the 3
   proposed plans (idempotent; never overwrites values edited in the plan builder).
5. `php artisan mezaplus:billing:backfill --dry-run`, check the list, then `php artisan mezaplus:billing:backfill`
   — gives every existing restaurant a trial on `BILLING_DEFAULT_PLAN` (idempotent; `--plan=` to choose).
6. Set the payment instructions in **Platform → Settings** before restaurants need to pay.
7. `php artisan optimize`.
8. Make sure the cron runs `php artisan schedule:run` every minute and the queue worker runs (reminders are queued).

**Rollback:**
- **Code:** redeploy the Phase 03 release. It ignores the new tables; no restaurant is restricted by Phase 03 code.
- **Schema:** only where no real billing data exists, `php artisan migrate:rollback --step=4` drops the 8 billing
  tables. With real invoices or payments, keep the tables (or restore the pre-deployment backup) — they are
  financial records.
- **Permissions:** the 4 new rows in `permissions` are harmless to Phase 03.

## Local verification
```bash
git checkout phase/04-billing
composer install && npm ci && npm run build
php artisan migrate && php artisan db:seed && php artisan mezaplus:billing:backfill
DB_USERNAME=... DB_PASSWORD=... php vendor/bin/phpunit            # expect OK (395 tests)
php vendor/bin/phpunit tests/Feature/Billing
vendor/bin/pint --test
php artisan schedule:list                                          # both billing jobs listed
php artisan serve   # plus `php artisan queue:work`, MAIL_MAILER=log
```

To try it manually:
1. Register a restaurant at `/register` choosing **Starter**; approve it in **Platform → Restaurants**.
2. As the owner, open **Subscription**: trial, usage 1 / 1 branches. Try **Branches → New branch**: refused by the limit.
3. Choose **Business** → **Change** (immediate during the trial), then create the second branch.
4. **Renew now**, then on the invoice fill **I have paid** with any reference.
5. As the platform owner, **Payments → Confirm**: the invoice is paid and the period extended.
6. To see restriction: `php artisan tinker` and move `tenant_subscriptions.ends_at` and `grace_ends_at` into the past,
   then `php artisan mezaplus:billing:process`; the workspace redirects to **Subscription**.

## Known issues and follow-ups
1. **Payment gateway:** none. Snippe is proposed; integrate against its sandbox with owner-supplied credentials in
   the environment, signed and idempotent webhooks, and no live charges without separate approval.
2. **Pricing:** TZS 20,000 / 50,000 / 100,000 are unvalidated SRS proposals; confirm or edit in the plan builder.
3. **VAT/TRA:** `BILLING_TAX_RATE` is 0; registration, rate and invoice wording need the owner's decision.
4. **Monthly only:** other cycles need prices and UI (the columns already allow them).
5. **Invoices are HTML pages** (printable); no PDF or emailed invoice yet.
6. **Counters for menu items, QR codes and campaigns** are not registered; Phases 06–08 must call
   `registerCounter()` and `reserve()` (see docs/permissions.md conventions).
7. **Public menu** visibility under restriction is decided by `SubscriptionService::publicMenuVisible()`; Phase 07
   must use it.
8. **Merged remote branches** `phase/01-foundation`, `phase/02-tenancy`, `phase/03-access` still exist; delete them in
   the GitHub UI (the session's proxy refuses branch deletion).
9. **Inherited:** no Content-Security-Policy yet; trusted proxies still need configuring for production; owner MFA in
   Phase 12.

## Phase 05 (Restaurant profiles, branding, branches and tables) prerequisites (not implemented)
- **Merge:** Phase 04 merged to `main`, with CI green on MySQL 8.0 and MariaDB 10.11.
- **Tables (additive, SRS §07.3):** restaurant profile and branding fields (logo, cover, colours, description,
  contacts, social links), branch details (opening hours, address/location, contact, photos), `tables` / dining
  areas per branch (tenant-owned, composite FKs `(tenant_id, id)`, public ids). Branch slugs exist already; public
  URLs arrive in Phase 07.
- **Routes:** put new workspace routes in the `['tenant.active', 'subscription.active']` group of `routes/tenant.php`;
  use `tenant.permission:` with the existing `settings.manage`, `branding.manage` and `branches.*` codes; tables have
  no code yet (add e.g. `tables.view/manage` to `PermissionCatalog` and the role matrix, or reuse `branches.update`
  — owner decision); `tenant.branch` for branch-scoped pages.
- **Plan features:** gate advanced branding with `feature:branding.advanced` / `FeatureAccessService::enabled()`;
  `custom_domain.enabled` is off on every plan. Branch creation already calls `reserve('branches.limit')`; if tables
  get a limit, add a feature to `config/features.php`, a counter and a `reserve()` call.
- **Uploads:** logos and photos need validated image types and sizes, stored outside the web root or on the public
  disk with random names; no SVG unless sanitised. Storage quota and image processing are owner decisions.
- **Use these existing pieces:** `BranchService` (extend, keep the reserve and primary-branch rules), `AuditService`,
  `TenantContext`, `AccessAuthority`, `SetupChecklist` (onboarding steps).
- **Owner decisions needed:** which profile and branding fields are required; image limits; whether tables count
  against a plan limit; table naming/numbering rules; map/location provider (if any).
