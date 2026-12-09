# Routes

Generated from `php artisan route:list --except-vendor` (Phase 02). Files: `routes/web.php`, `routes/auth.php`,
`routes/platform.php`, `routes/tenant.php`, `routes/customer.php`, `routes/console.php`.
Registration and middleware groups: `bootstrap/app.php`.

## Marketing (public, `web`)
| Method | URI | Name |
|---|---|---|
| GET | `/` | `home` |
| GET | `/features` | `marketing.features` |
| GET | `/pricing` | `marketing.pricing` |
| GET | `/demo` | `marketing.demo` (Livewire inquiry form, type `demo`) |
| GET | `/faq` | `marketing.faq` |
| GET | `/contact` | `marketing.contact` (Livewire inquiry form, type `contact`) |

## Preferences (`web`, `throttle:preferences` 30/min)
| POST | `/locale` | `preferences.locale` — body `locale=en|sw` |
| POST | `/theme` | `preferences.theme` — body `theme=light|dark|auto`; JSON or redirect |

## Authentication (`routes/auth.php`)
| Method | URI | Name | Middleware |
|---|---|---|---|
| GET | `/login` | `login` | guest |
| POST | `/login` | `login.store` | guest, `throttle:auth` (10/min/IP) + service lockout (5/min per email+IP) |
| GET | `/forgot-password` | `password.request` | guest |
| POST | `/forgot-password` | `password.email` | guest, `throttle:password-reset` (5/min/IP) |
| GET | `/reset-password/{token}` | `password.reset` | guest |
| POST | `/reset-password` | `password.store` | guest, `throttle:password-reset` |
| POST | `/logout` | `logout` | auth, active |
| GET | `/verify-email` | `verification.notice` | auth, active |
| GET | `/verify-email/{id}/{hash}` | `verification.verify` | auth, active, signed, throttle:6,1 |
| POST | `/email/verification-notification` | `verification.send` | auth, active, throttle:6,1 |
| GET/POST | `/confirm-password` | `password.confirm` / `password.confirm.store` | auth, active (POST throttled) |
| GET | `/two-factor-challenge` | `two-factor.challenge` | guest; only with a pending sign-in (password already checked, 5 minutes) — Phase 12 |
| POST | `/two-factor-challenge` | `two-factor.challenge.store` | guest, `throttle:two-factor` (5/min per pending account and IP); 5 wrong codes end the pending sign-in |

## Onboarding (`web`, `active`)
| Method | URI | Name | Notes |
|---|---|---|---|
| GET | `/register` | `register` | guests and signed-in users; 404 when `TENANCY_REGISTRATION_ENABLED=false` |
| POST | `/register` | `register.store` | `throttle:registration` (10/hour/IP); honeypot; atomic onboarding |

## Invitations (`web`, `active`, `throttle:invitation-accept` 10/min)
| Method | URI | Name | Notes |
|---|---|---|---|
| GET | `/invitations/{token}` | `invitations.show` | `{token}` = 64 hex chars; unusable/unknown → 410 page; `Referrer-Policy: no-referrer`, `Cache-Control: no-store` |
| POST | `/invitations/{token}/accept` | `invitations.accept` | `auth`; signed-in email must match |
| POST | `/invitations/{token}/register` | `invitations.register` | `guest`; creates a verified account for the invited email and accepts |

## Account (`web`, `auth`, `active`)
| GET | `/account` | `account.dashboard` | + `verified`; lists the user's restaurants |
| GET | `/account/profile` | `account.profile` | (unverified users may open it to fix their email) |
| GET | `/account/restaurants` | `account.restaurants.index` | + `verified`; membership list / switcher |
| POST | `/account/restaurants/{tenant}/switch` | `account.restaurants.switch` | + `verified`; `{tenant}` = slug, active membership required (404) |
| GET | `/account/security` | `account.security` | + `password.confirm`; two-step sign-in status, set up, recovery codes (Phase 12) |
| POST | `/account/security/two-factor` | `account.security.two-factor.start` | `throttle:auth`; password confirmed within 15 min; new secret kept in the session until confirmed |
| POST | `/account/security/two-factor/confirm` | `account.security.two-factor.confirm` | as above; first code turns it on and shows 10 recovery codes once |
| POST | `/account/security/two-factor/cancel` | `account.security.two-factor.cancel` | as above |
| POST | `/account/security/two-factor/recovery-codes` | `account.security.two-factor.recovery-codes` | as above; replaces all recovery codes |
| DELETE | `/account/security/two-factor` | `account.security.two-factor.disable` | as above; refused for platform users (required) |

## Platform (`web`, `auth`, `active`, `verified`, `platform`, `two-factor`; prefix `/platform`, names `platform.*`)
Since Phase 12 the `two-factor` middleware sends platform users without two-step sign-in to `/account/security`
(also on Livewire requests).
| GET | `/platform/dashboard` | `platform.dashboard` |
| GET | `/platform/settings` | `platform.settings.index` (Livewire `platform.contact-settings`) — `platform.settings.manage` |
| GET | `/platform/tenants` | `platform.tenants.index` (Livewire `platform.tenant-table`) — `platform.tenants.view` |
| GET | `/platform/tenants/create` | `platform.tenants.create` — `platform.tenants.create` |
| POST | `/platform/tenants` | `platform.tenants.store` — `platform.tenants.create` |
| GET | `/platform/tenants/{tenant:public_id}` | `platform.tenants.show` — `platform.tenants.view` |
| PATCH | `/platform/tenants/{tenant:public_id}/status` | `platform.tenants.status` — `platform.tenants.status`; body `status=active|suspended|archived`, `reason` (required for suspend/archive) |

| GET | `/platform/users` | `platform.users.index` (Livewire `platform.user-table`) — `platform.users.view` |
| GET | `/platform/users/{user:public_id}` | `platform.users.show` — `platform.users.view` |
| PATCH | `/platform/users/{user}/status` | `platform.users.status` — `platform.users.manage`; `status=active|suspended`, `reason` required to suspend; never self or a platform Owner |
| POST | `/platform/users/{user}/roles` | `platform.users.roles.grant` — `platform.roles.manage`; `role=owner|administrator|support` |
| DELETE | `/platform/users/{user}/roles/{roleCode}` | `platform.users.roles.revoke` — `platform.roles.manage`; last Owner refused |
| DELETE | `/platform/users/{user}/two-factor` | `platform.users.two-factor.reset` — `platform.users.manage`; `two_factor_reason` required; never self; only an owner resets an owner; audited (Phase 12) |

Phase 04 billing routes (ADR-0014). `{plan}` binds `subscription_plans.public_id`. `{billingSubscription}`, `{billingInvoice}` and `{billingPayment}` bind tenant-owned rows across restaurants by `public_id` (`AppServiceProvider`). Mutations use `throttle:billing` (10/min per user).

| Method | URI | Name | Permission |
|---|---|---|---|
| GET | `/platform/plans` | `platform.plans.index` | `platform.plans.view` |
| GET | `/platform/plans/create` | `platform.plans.create` (Livewire `platform.subscription-plan-builder`) | `platform.plans.manage` |
| GET | `/platform/plans/{plan:public_id}` | `platform.plans.edit` (same component; read-only without manage) | `platform.plans.view`; saving needs `platform.plans.manage` |
| GET | `/platform/subscriptions` | `platform.subscriptions.index` (`q`, `status`, `plan` filters) | `platform.billing.view` |
| GET | `/platform/subscriptions/{billingSubscription}` | `platform.subscriptions.show` | `platform.billing.view` |
| POST | `/platform/subscriptions/{billingSubscription}/plan` | `platform.subscriptions.plan` (switch now, no invoice) | `platform.billing.manage` |
| POST | `/platform/subscriptions/{billingSubscription}/extend` | `platform.subscriptions.extend` (`days` 1–365) | `platform.billing.manage` |
| POST | `/platform/subscriptions/{billingSubscription}/renewal` | `platform.subscriptions.renewal` (open or issue the renewal invoice) | `platform.billing.manage` |
| GET | `/platform/invoices` | `platform.invoices.index` (`q`, `status`) | `platform.billing.view` |
| GET | `/platform/invoices/{billingInvoice}` | `platform.invoices.show` | `platform.billing.view` |
| POST | `/platform/invoices/{billingInvoice}/payments` | `platform.invoices.payments.store` (record a verified payment; `idempotency_key` ULID) | `platform.billing.manage` |
| POST | `/platform/invoices/{billingInvoice}/void` | `platform.invoices.void` (`reason`; unpaid only) | `platform.billing.manage` |
| GET | `/platform/payments` | `platform.payments.index` (`status`, default pending) | `platform.billing.view` |
| POST | `/platform/payments/{billingPayment}/confirm` | `platform.payments.confirm` | `platform.billing.manage` |
| POST | `/platform/payments/{billingPayment}/reject` | `platform.payments.reject` (`reason`) | `platform.billing.manage` |
| PUT | `/platform/settings/billing` | `platform.settings.billing` (`payment_instructions`) | `platform.settings.manage` |

Phase 11 platform routes (ADR-0021 §13–19). Each controller action checks its platform permission again
(`Gate::authorize`); `{announcement}` and `{ticket}` are ULID `public_id`s.

| Method | URI | Name | Requirement / notes |
|---|---|---|---|
| GET | `/platform/dashboard` | `platform.dashboard` | `platform.access`; figures only with `platform.analytics.view` |
| GET | `/platform/analytics` | `platform.analytics` | `platform.analytics.view`; restaurants, subscriptions, contracted value, confirmed payments, 30-day usage |
| GET | `/platform/audit-logs` | `platform.audit-logs.index` | `platform.audit.view`; `tenant` (slug), `action` (prefix), `actor`, `from`, `to` |
| GET | `/platform/health` | `platform.health` | `platform.health.view`; scheduled tasks, backlog, failed jobs (no payloads) |
| POST | `/platform/health/failed-jobs/{uuid}/retry` | `platform.health.retry` | `platform.jobs.manage`; audited `platform.job_retried` |
| DELETE | `/platform/health/failed-jobs/{uuid}` | `platform.health.forget` | `platform.jobs.manage`; audited `platform.job_deleted` |
| GET | `/platform/announcements` | `platform.announcements.index` | `platform.announcements.manage` |
| GET | `/platform/announcements/create`, `/{announcement}` | `platform.announcements.create` / `.edit` | `platform.announcements.manage` |
| POST, PUT | `/platform/announcements`, `/{announcement}` | `platform.announcements.store` / `.update` | `platform.announcements.manage`; `title` ≤ 120, `content` ≤ 2,000 plain text, `audience` (`all`/`owners`/`plans`), `plans[]`, `starts_at`, `ends_at` (display time zone) |
| POST | `/platform/announcements/{announcement}/publish`, `/archive` | `platform.announcements.publish` / `.archive` | `platform.announcements.manage`; drafts only are published |
| GET | `/platform/support` | `platform.support.index` | `platform.support.view`; `status`, `mine=1` |
| GET | `/platform/support/{ticket}` | `platform.support.show` | `platform.support.view`; audited in the restaurant as `support.ticket_viewed` |
| POST | `/platform/support/{ticket}` | `platform.support.update` | `platform.support.manage`, `throttle:support`; `message`, `status`, `priority`, `assign` (platform support user) |
| GET | `/platform/settings/notifications` | `platform.settings.notifications` | `platform.settings.manage` |
| PUT | `/platform/settings/notifications/{event}/{locale}` | `platform.settings.notifications.update` | `platform.settings.manage`; `subject`, `content` or `reset=1`; locale `en`/`sw` |

Opening a restaurant (`platform.tenants.show`) is audited in that restaurant as `support.tenant_viewed`.
Platform routes bind tenants by ULID `public_id` (never by slug or numeric id).

## Restaurant workspace (SRS §09.2; prefix `/app/{tenant}`, names `tenant.*`)
Group middleware (`bootstrap/app.php`): `web`, `auth`, `active`, `verified`, `tenant.resolve`, `tenant.membership`.
`{tenant}` is the restaurant slug. `tenant.resolve` runs before route-model binding (priority list), so child models
bind inside the tenant.

| Method | URI | Name | Route middleware |
|---|---|---|---|
| GET | `/app/{tenant}` | `tenant.home` | redirects to the dashboard |
| GET | `/app/{tenant}/dashboard` | `tenant.dashboard` | `tenant.active:setup`, `tenant.permission:dashboard.view` |

Phase 03 and 04 routes (all `tenant.active`; `{membership}`, `{role}`, `{branch}`, `{invoice}` are ULID `public_id`s bound
inside the tenant, so another restaurant's ids give 404). Since Phase 04 every route **without** a ✱ also has
`subscription.active`. When the subscription is restricted, it redirects to the subscription page (or to the dashboard for members without
`subscription.view`), and Livewire requests get 403. The ✱ routes stay reachable for recovery (ADR-0014).

| Method | URI (after `/app/{tenant}`) | Name | Route middleware / policy |
|---|---|---|---|
| GET | `/subscription` ✱ | `tenant.subscription.show` | `subscription.view` |
| POST | `/subscription/renew` ✱ | `tenant.subscription.renew` | `subscription.manage` (owner) |
| POST | `/subscription/plan` ✱ | `tenant.subscription.plan` | `subscription.manage`; `plan` = a public, active plan code |
| POST | `/subscription/cancel` ✱ | `tenant.subscription.cancel` | `subscription.manage`, `throttle:auth`; `confirm_slug` |
| POST | `/subscription/resume` ✱ | `tenant.subscription.resume` | `subscription.manage` |
| GET | `/subscription/invoices/{invoice}` ✱ | `tenant.subscription.invoice` | `subscription.view` |
| POST | `/subscription/invoices/{invoice}/payments` ✱ | `tenant.subscription.payments.store` | `subscription.view`, `throttle:billing`; payment notice (`amount`, `method`, `reference`, `paid_at`, `notes`, `idempotency_key`) |


| GET | `/employees` ✱ | `tenant.employees.index` | `employees.view` (Livewire `tenant.employee-table`, `tenant.invitation-table`) |
| GET | `/employees/create` | `tenant.employees.create` | `employees.create` |
| POST | `/employees` | `tenant.employees.store` | `employees.create`, `throttle:invitations` (30/h/user); `method=invite|add` |
| GET | `/employees/{membership}` ✱ | `tenant.employees.show` | `employees.view` + policy `view` |
| PUT | `/employees/{membership}/access` | `tenant.employees.access.update` | `employees.update` + policy `update` (authority) |
| PUT | `/employees/{membership}/details` | `tenant.employees.details.update` | `employees.update` + policy `update` |
| PATCH | `/employees/{membership}/status` ✱ | `tenant.employees.status` | `employees.deactivate` + policy `deactivate` |
| POST | `/employees/{membership}/ownership` | `tenant.employees.ownership` | `throttle:auth`; owner only; `password`, `confirm_slug` |
| GET | `/roles`, `/roles/{role}` | `tenant.roles.index`, `.show` | `roles.view` |
| GET/POST | `/roles/create` (`?from={role}` clones), `/roles` | `tenant.roles.create`, `.store` | `roles.manage` |
| GET/PUT/DELETE | `/roles/{role}/edit`, `/roles/{role}` | `tenant.roles.edit`, `.update`, `.destroy` | `roles.manage`; custom roles only |
| GET | `/branches` ✱ | `tenant.branches.index` | `branches.view` (list filtered to the member's branches) |
| GET/POST | `/branches/create`, `/branches` | `tenant.branches.create`, `.store` | `branches.create`; all-branch members only |
| GET/PUT | `/branches/{branch}/edit`, `/branches/{branch}` | `tenant.branches.edit`, `.update` | `branches.update`, `tenant.branch` |
| PATCH | `/branches/{branch}/status` ✱ | `tenant.branches.status` | `branches.update`, `tenant.branch` |
| POST | `/branches/{branch}/primary` | `tenant.branches.primary` | `branches.update`, `tenant.branch`; all-branch members only |
| DELETE | `/branches/{branch}` | `tenant.branches.destroy` | `branches.delete`, `tenant.branch`; non-primary, no staff assigned, no tables |

Phase 05 routes (ADR-0015). `{hourException}` and `{table}` are ULID `public_id`s bound through the branch
(`scopeBindings()`), so a table of another branch or restaurant gives 404. `{media}` is the asset's `public_id`.

| Method | URI (after `/app/{tenant}`) | Name | Route middleware |
|---|---|---|---|
| GET | `/media/{media}` ✱ | `tenant.media.show` | any member of the restaurant; private WebP with `nosniff`, `sandbox` CSP, ETag |
| GET | `/setup` | `tenant.setup` | `dashboard.view`; readiness checklist |
| GET | `/settings` | `tenant.settings.edit` | `settings.manage` |
| PUT | `/settings/profile` | `tenant.settings.profile` | `settings.manage`; `display_name`, `description`, `phone`, `email`, `website`, `timezone` |
| PUT | `/settings/social` | `tenant.settings.social` | `settings.manage`; `social[platform] = https URL` |
| GET | `/branding` | `tenant.branding.edit` | `branding.manage` (Livewire `tenant.branding-editor`) |
| POST | `/branding/{purpose}` | `tenant.branding.image.store` | `branding.manage`, `throttle:uploads` (20/min/user); `purpose` = `logo` or `cover`; `image`, `alt_text` |
| DELETE | `/branding/{purpose}` | `tenant.branding.image.destroy` | `branding.manage` |
| GET/PUT | `/branches/{branch}/hours` | `tenant.branches.hours.edit`, `.update` | `branches.update`, `tenant.branch`; `open[day]`, `days[day][][opens,closes]` |
| POST | `/branches/{branch}/hour-exceptions` | `tenant.branches.hours.exceptions.store` | `branches.update`, `tenant.branch`; `date`, `closed`, `opens`, `closes`, `note` |
| DELETE | `/branches/{branch}/hour-exceptions/{hourException}` | `tenant.branches.hours.exceptions.destroy` | `branches.update`, `tenant.branch` |
| GET | `/branches/{branch}/tables` | `tenant.branches.tables.index` | `branches.view`, `tenant.branch` |
| POST | `/branches/{branch}/tables` | `tenant.branches.tables.store` | `branches.update`, `tenant.branch`; `table_number`, `name`, `capacity` |
| POST | `/branches/{branch}/tables/range` | `tenant.branches.tables.range` | `branches.update`, `tenant.branch`; `prefix`, `from`, `to` (≤ 100 tables), `capacity` |
| GET/PUT | `/branches/{branch}/tables/{table}/edit`, `/branches/{branch}/tables/{table}` | `tenant.branches.tables.edit`, `.update` | `branches.update`, `tenant.branch` |
| PATCH | `/branches/{branch}/tables/{table}/status` | `tenant.branches.tables.status` | `branches.update`, `tenant.branch`; `active` / `inactive` |
| DELETE | `/branches/{branch}/tables/{table}` | `tenant.branches.tables.destroy` | `branches.update`, `tenant.branch` |

Phase 06 routes (ADR-0016), all with `subscription.active`. `{menu}`, `{item}`, `{group}` and `{category}` are ULID
`public_id`s bound inside the tenant; `{category}` is bound through the menu (`scopeBindings()`); `{image}` (a
`menu_item_images` id) and `{tag}` (a `dietary_tags` id) are bound inside the tenant and the controller checks the image
belongs to the item (404 otherwise). Policies (`MenuPolicy`, `MenuItemPolicy`) additionally require **all-branch scope**
for every change except branch availability.

| Method | URI (after `/app/{tenant}`) | Name | Route middleware / policy |
|---|---|---|---|
| GET | `/menus` | `tenant.menus.index` | `menus.view` |
| POST | `/menus` | `tenant.menus.store` | `menus.create`; `name`, `description`, `translations[locale][name,description]` |
| GET | `/menus/{menu}` | `tenant.menus.show` | `menus.view`; builder (Livewire `tenant.menu.category-sorter`, `tenant.menu.menu-builder`) |
| GET | `/menus/{menu}/preview` | `tenant.menus.preview` | `menus.view`; staff preview, drafts included; `?branch=`, `?lang=` |
| PUT | `/menus/{menu}` | `tenant.menus.update` | `menus.update` |
| PUT | `/menus/{menu}/branches` | `tenant.menus.branches` | `menus.update`; `branches[]` (empty = all branches) |
| PUT | `/menus/{menu}/schedule` | `tenant.menus.schedule` | `menus.update`; `week[1-7][][starts,ends]` (≤ 3 per day) |
| POST | `/menus/{menu}/move` | `tenant.menus.move` | `menus.update`; `direction` = `up`/`down` |
| POST | `/menus/{menu}/publish` | `tenant.menus.publish` | `menus.publish`; publish checks (ADR-0016 §8) |
| POST | `/menus/{menu}/{action}` | `tenant.menus.transition` | `menus.publish`; `action` = `unpublish`, `archive`, `restore` |
| DELETE | `/menus/{menu}` | `tenant.menus.destroy` | `menus.delete`; draft or archived, not the last menu |
| POST/DELETE | `/menus/{menu}/categories/{category}/image` | `tenant.menus.categories.image.store`, `.destroy` | `menus.update` (store also `throttle:uploads`); `image` |
| GET | `/menu-items` | `tenant.menu-items.index` | `menus.view`; `?q=`, `?status=`; dietary tags panel |
| GET | `/menu-items/create`, `/menu-items/{item}/edit` | `tenant.menu-items.create`, `.edit` | `menus.create` / `menus.update` (Livewire `tenant.menu.menu-item-form`) |
| PATCH | `/menu-items/{item}/status` | `tenant.menu-items.status` | `menus.update`; `active`/`hidden`/`archived` (restore is quota-checked) |
| POST | `/menu-items/{item}/duplicate` | `tenant.menu-items.duplicate` | `menus.create`; quota-checked |
| DELETE | `/menu-items/{item}` | `tenant.menu-items.destroy` | `menus.delete`; archived items only |
| POST | `/menu-items/{item}/images` | `tenant.menu-items.images.store` | `menus.update`, `throttle:uploads`; `image`, `alt_text` (≤ 4 per item) |
| POST | `/menu-items/{item}/images/{image}/primary` | `tenant.menu-items.images.primary` | `menus.update` |
| DELETE | `/menu-items/{item}/images/{image}` | `tenant.menu-items.images.destroy` | `menus.update` |
| GET | `/menu-availability` | `tenant.menu-availability` | `menus.update`; Livewire `tenant.menu.availability-manager` (branch prices and sold-out switches, limited to the member's branches) |
| GET | `/modifier-groups` | `tenant.modifier-groups.index` | `menus.view` |
| GET/POST | `/modifier-groups/create`, `/modifier-groups` | `tenant.modifier-groups.create`, `.store` | `menus.update` |
| GET/PUT/DELETE | `/modifier-groups/{group}/edit`, `/modifier-groups/{group}` | `tenant.modifier-groups.edit`, `.update`, `.destroy` | `menus.update`; delete refused while items use the group |
| POST | `/dietary-tags` | `tenant.dietary-tags.store` | `menus.update`; `tag_name`, `tag_translations[locale]` |
| DELETE | `/dietary-tags/{tag}` | `tenant.dietary-tags.destroy` | `menus.update`; custom tags only |

Phase 07 routes (ADR-0017), all with `subscription.active`. `{qr}` is the code's ULID `public_id` (never the token),
bound inside the tenant. `QrCodePolicy` adds branch scope: restaurant-wide codes need all-branch scope; staff limited
to some branches see and manage only those branches' codes.

| Method | URI (after `/app/{tenant}`) | Name | Route middleware / policy |
|---|---|---|---|
| GET | `/qr-codes` | `tenant.qr-codes.index` | `qr_codes.view`; `?search=`, `?branch=`, `?status=`; scans in total and in 30 days |
| GET | `/qr-codes/create` | `tenant.qr-codes.create` | `qr_codes.create`; Livewire `tenant.qr.qr-code-generator` |
| POST | `/qr-codes/tables` | `tenant.qr-codes.tables` | `qr_codes.create`; `branch`; a code for every active table without one (all or nothing, quota-checked) |
| GET | `/qr-codes/{qr}/edit` | `tenant.qr-codes.edit` | `qr_codes.update`; name and design only |
| GET | `/qr-codes/{qr}/download` | `tenant.qr-codes.download` | `qr_codes.download`, `throttle:downloads` (30/min); `format` = `png` (`size` 512/1024/2048), `svg`, `pdf` (`paper` a6/a5) |
| PATCH | `/qr-codes/{qr}/status` | `tenant.qr-codes.status` | `qr_codes.deactivate`; `active` 0/1 (reactivation is quota-checked) |
| GET | `/branches/{branch}/qr-sheet` | `tenant.qr-codes.sheet` | `qr_codes.download`, `tenant.branch`, `throttle:downloads`; A4 PDF, 6 active table codes per page |

Phase 08 campaign routes (ADR-0018), with `subscription.active` and `feature:campaigns.enabled`. `{campaign}` is the
campaign's ULID `public_id`, bound inside the tenant. `CampaignPolicy` also requires all-branch scope for everything
except viewing.

| Method | URI (after `/app/{tenant}`) | Name | Route middleware / policy |
|---|---|---|---|
| GET | `/campaigns` | `tenant.campaigns.index` | `campaigns.view`; `?status=`; shows `campaigns.limit` usage |
| GET | `/campaigns/create` | `tenant.campaigns.create` | `campaigns.create`; Livewire `CampaignBuilder` (saves a draft) |
| GET | `/campaigns/{campaign}` | `tenant.campaigns.show` | `campaigns.view`; settings, what blocks publishing, counts, discounts given, QR codes, recent redemptions |
| GET | `/campaigns/{campaign}/edit` | `tenant.campaigns.edit` | `campaigns.update`; locked fields once vouchers exist; not for ended or archived |
| POST | `/campaigns/{campaign}/publish` | `tenant.campaigns.publish` | `campaigns.publish`; draft → scheduled or active; reserves `campaigns.limit` |
| POST | `/campaigns/{campaign}/pause` | `tenant.campaigns.pause` | `campaigns.pause`; active or scheduled → paused |
| POST | `/campaigns/{campaign}/resume` | `tenant.campaigns.resume` | `campaigns.pause`; paused → active or scheduled |
| POST | `/campaigns/{campaign}/end` | `tenant.campaigns.end` | `campaigns.pause`; → ended (claimed vouchers stay usable) |
| POST | `/campaigns/{campaign}/archive` | `tenant.campaigns.archive` | `campaigns.update`; draft or ended → archived |
| POST | `/campaigns/{campaign}/banner` | `tenant.campaigns.banner.store` | `campaigns.update`, `throttle:uploads`; `banner` image ≥ 800×300 |
| DELETE | `/campaigns/{campaign}/banner` | `tenant.campaigns.banner.destroy` | `campaigns.update` |

Phase 08 voucher routes sit in the `tenant.active` group **without** `subscription.active` (issued vouchers stay
redeemable while restricted, ADR-0018 §13); the service checks `coupons.enabled` or the restricted-mode policy.
`{redemption}` is the redemption's ULID `public_id`.

| Method | URI (after `/app/{tenant}`) | Name | Route middleware / notes |
|---|---|---|---|
| GET | `/coupons` | `tenant.coupons.index` | `coupons.view`; **Vouchers** screen: Livewire `CouponValidator`, masked voucher list, recent redemptions; 403 when vouchers are not available |
| POST | `/coupons/validate` | `tenant.coupons.validate` | `coupons.validate`, `throttle:coupon-check` (30/min per user); `code`, `branch`; JSON, read-only |
| POST | `/coupons/redeem` | `tenant.coupons.redeem` | `coupons.redeem`, `throttle:coupon-check`; `code`, `branch`, `receipt`, `amount`, `items[public_id]=qty`, `Idempotency-Key` header or `idempotency_key`; JSON 201 (new), 200 (replay), 403, 404, 409 (used, conflict, quota, stacking), 422 |
| POST | `/coupons/redemptions/{redemption}/reverse` | `tenant.coupons.reverse` | `coupons.reverse`; `reason` 5–255 characters; within 7 days |

Phase 09 customer routes (ADR-0019) sit in the `tenant.active` group **without** `subscription.active` (data rights
must keep working while restricted); `/visits` is inside `subscription.active`. `{customer}` and `{visit}` are ULID
`public_id`s bound inside the tenant. `CustomerPolicy` repeats the permission checks.

| Method | URI (after `/app/{tenant}`) | Name | Route middleware / notes |
|---|---|---|---|
| GET | `/customers` | `tenant.customers.index` | `customers.view`; Livewire `CustomerTable` (search by exact phone or email, or name prefix; status filter); contacts masked without `customers.manage` |
| GET | `/customers/{customer}` | `tenant.customers.show` | `customers.view`; details, consent history, vouchers, visits at the member's branches |
| PATCH | `/customers/{customer}` | `tenant.customers.update` | `customers.manage`; `name`, `birth_month`, `birth_day` |
| POST | `/customers/{customer}/block` | `tenant.customers.block` | `customers.manage`; ends the customer's sessions |
| POST | `/customers/{customer}/unblock` | `tenant.customers.unblock` | `customers.manage` |
| POST | `/customers/{customer}/erase` | `tenant.customers.erase` | `customers.manage`; `confirm=1`; empties the personal fields for good |
| GET | `/customers/{customer}/export` | `tenant.customers.export` | `customers.export`, `throttle:downloads`; JSON download, audited |
| GET | `/visits` | `tenant.visits.index` | `visits.record`; Livewire `VisitRecorder` (visit code, receipt, amount; `throttle` 30 look-ups/min per user) and recent visits of the member's branches |
| POST | `/visits/{visit}/reverse` | `tenant.visits.reverse` | `customers.manage`; `reason` 5–255 characters; within 7 days |

Phase 10 loyalty routes (ADR-0020). Configuration, the member page and the award form sit inside
`subscription.active` and `feature:loyalty.points.enabled,loyalty.visits.enabled` (either feature opens them). The
reward voucher routes sit in `tenant.active` **without** `subscription.active` or the feature middleware, so vouchers
already issued stay redeemable while restricted (ADR-0020 §2); `LoyaltyRewardService::redeemable()` decides.
`{program}`, `{reward}`, `{account}`, `{claim}`, `{redemption}` are ULID `public_id`s bound inside the tenant.
`LoyaltyProgramPolicy` and the services repeat the permission and branch checks; configuration also needs all-branch
scope. Responses of the JSON routes: 200/201, 403 (permission, branch, plan), 404 (unknown code or customer), 409
(used, voided, expired, duplicate receipt, idempotency conflict), 422 (validation, balance, rules).

| Method | URI (after `/app/{tenant}`) | Name | Route middleware / notes |
|---|---|---|---|
| GET | `/loyalty` | `tenant.loyalty.index` | `loyalty.view`; **Loyalty** overview: programme, rewards, recent vouchers and activity |
| GET | `/loyalty/programs/create` | `tenant.loyalty.programs.create` | `loyalty.configure`; Livewire `LoyaltyProgramBuilder` (type, rate, spend unit, min spend, bonuses, expiry, branches; preview) |
| GET | `/loyalty/programs/{program}/edit` | `tenant.loyalty.programs.edit` | `loyalty.configure`; same builder; type locked once a customer joined |
| POST | `/loyalty/programs/{program}/activate` | `tenant.loyalty.programs.activate` | `loyalty.configure`; plan feature checked; one live programme |
| POST | `/loyalty/programs/{program}/pause`, `/resume`, `/archive` | `tenant.loyalty.programs.pause` / `.resume` / `.archive` | `loyalty.configure` |
| GET | `/loyalty/programs/{program}/rewards/create` | `tenant.loyalty.rewards.create` | `loyalty.configure` |
| POST | `/loyalty/programs/{program}/rewards` | `tenant.loyalty.rewards.store` | `loyalty.configure`; `name`, `description`, `required_units`, `reward_type` (`free_item`/`fixed`/`percentage`), `reward_value`, `max_discount_amount`, `reward_item`, `stock_limit`, `per_customer_limit`, `validity_days`, `sort_order` |
| GET | `/loyalty/rewards/{reward}/edit` | `tenant.loyalty.rewards.edit` | `loyalty.configure` |
| PUT | `/loyalty/rewards/{reward}` | `tenant.loyalty.rewards.update` | `loyalty.configure` |
| POST | `/loyalty/rewards/{reward}/status` | `tenant.loyalty.rewards.status` | `loyalty.configure`; `status` = `active`/`inactive`/`archived` |
| POST | `/loyalty/rewards/{reward}/image` | `tenant.loyalty.rewards.image.store` | `loyalty.configure`, `throttle:uploads`; `image` |
| DELETE | `/loyalty/rewards/{reward}/image` | `tenant.loyalty.rewards.image.destroy` | `loyalty.configure` |
| GET | `/loyalty/accounts/{account}` | `tenant.loyalty.accounts.show` | `loyalty.view`; member page: balance, lots, history, vouchers; adjust and void forms with `loyalty.adjust` |
| POST | `/loyalty/accounts/{account}/adjust` | `tenant.loyalty.adjust` | `loyalty.adjust`, `throttle:loyalty-staff` (30/min per user); `direction` (`credit`/`debit`), `units` (1–100,000), `reason` 5–255, `idempotency_key`; audited |
| POST | `/loyalty/claims/{claim}/void` | `tenant.loyalty.claims.void` | `loyalty.adjust`; `reason` 5–255; units back to the member |
| GET | `/loyalty/award` | `tenant.loyalty.award.page` | `loyalty.award`; Livewire `PointsAwardForm` |
| POST | `/loyalty/award` | `tenant.loyalty.award` | `loyalty.award`, `throttle:loyalty-staff`; `visit_code` or `membership_number`, `branch`, `receipt`, `amount`, `Idempotency-Key` header or `idempotency_key`; records the verified visit, which earns; JSON |
| GET | `/loyalty/redeem` | `tenant.loyalty.redeem.page` | `loyalty.redeem`; Livewire `RewardRedeemer` (check, then redeem); outside `subscription.active` |
| POST | `/loyalty/redeem` | `tenant.loyalty.redeem` | `loyalty.redeem`, `throttle:loyalty-staff`; `code`, `branch`, `receipt`, `amount`, idempotency key; JSON; outside `subscription.active` |
| POST | `/loyalty/redemptions/{redemption}/reverse` | `tenant.loyalty.redemptions.reverse` | `loyalty.adjust`; `reason` 5–255; within 7 days; voids the claim and refunds |

Phase 11 routes (ADR-0021). Reports sit in `subscription.active` (restricted restaurants see their old figures
only after reactivation); feedback, support, announcements and the audit log sit in `tenant.active` without it, so
customers keep being heard and a restricted restaurant can reach support. `{feedback}`, `{link}`, `{ticket}`,
`{export}`, `{announcement}` are ULID `public_id`s bound inside the tenant.

| Method | URI (after `/app/{tenant}`) | Name | Route middleware / notes |
|---|---|---|---|
| GET | `/reports` | `tenant.reports.index` | `reports.view`; Livewire `AnalyticsDashboard` (`period`, `from`, `to`, `branch`, `branches[]`, `campaign`, `report` in the query string) |
| POST | `/reports/export` | `tenant.reports.export` | `reports.export`, `throttle:exports` (10/min per user); `report`, `format` (`csv`/`xlsx`/`pdf`) and the filters; file or 303 "being prepared" |
| GET | `/reports/exports/{export}` | `tenant.reports.exports.download` | `reports.export`, `throttle:downloads`; requester only (404 otherwise); `no-store, private` |
| GET | `/feedback` | `tenant.feedback.index` | `feedback.view`; `status`, `rating`, `branch` (public id) filters; hidden and archived only when chosen; branch scope |
| GET | `/feedback/{feedback}` | `tenant.feedback.show` | `feedback.view`; marks new feedback read |
| POST | `/feedback/{feedback}/responses` | `tenant.feedback.respond` | `feedback.respond`; `response` ≤ 2,000; e-mail only with the customer's consent |
| POST | `/feedback/{feedback}/hide`, `/restore`, `/archive` | `tenant.feedback.hide` / `.restore` / `.archive` | `feedback.respond`; `reason` for hide; audited |
| GET | `/feedback/review-links` | `tenant.feedback.links.index` | `settings.manage` |
| POST, PUT, DELETE | `/feedback/review-links`, `/{link}` | `tenant.feedback.links.store` / `.update` / `.destroy` | `settings.manage`; `provider`, `url` (https), `label`, `branch`, `status`, `sort_order`; audited |
| PUT | `/feedback/settings` | `tenant.feedback.settings` | `settings.manage`; `notify` 0/1 |
| GET | `/support` | `tenant.support.index` | any active member |
| POST | `/support` | `tenant.support.store` | owner or `settings.manage`, `throttle:support`; `subject`, `message`, `priority` |
| GET | `/support/{ticket}` | `tenant.support.show` | any active member |
| POST | `/support/{ticket}/messages` | `tenant.support.reply` | owner or `settings.manage`, `throttle:support`; `message` |
| POST | `/announcements/{announcement}/dismiss` | `tenant.announcements.dismiss` | any member; per user |
| GET | `/audit-logs` | `tenant.audit-logs.index` | `audit_logs.view`; this restaurant only; `action`, `actor`, `from`, `to` |

Reactivating an employee or branch, inviting, adding, creating or reactivating a QR code, creating, duplicating or restoring a menu item, and publishing or resuming a campaign are quota-checked (`FeatureAccessService::reserve()`), so they
are refused while restricted or over the plan limit, with an explanatory message. Feature-gated module routes added later
use `feature:<code>` (403 when the plan lacks it).

Responses: unknown slug or non-member → 404; pending (non-owner), suspended, archived → 403 page explaining the
status. Further §09.2 routes arrive with their modules (Phases 03–11).

## System
| GET | `/up` | Laravel health check |
| POST | `/csp-report` | Content-Security-Policy violation reports (`portal` group: no session or CSRF; `throttle:csp-report` 20/min/IP; logged as `csp.violation`; answers 204) — Phase 12 |
| any | Livewire endpoints (`/livewire-*/update`, assets) | registered by Livewire |
| GET | `{fallback}` | 404 through the web stack (localized, themed error page) |

## Customer portal (SRS §09.3, `routes/customer.php`, middleware group `portal`)
Anonymous by default. The `portal` group has only queued cookies and route bindings: **no session, no CSRF token, no
Livewire** (ADR-0017 §10). Every `/r/{restaurant}` route also runs `customer.session` (`ResolveCustomerSession`),
which finds the signed-in customer of this restaurant from the `mezaplus_customer` cookie (ADR-0019 §5). POSTs (the
offer claim and the account forms) are protected by a signed single-use form token bound to a nonce cookie, an
Origin/Referer check and their own rate limits (ADR-0018 §8, ADR-0019 §5). `{restaurant}` is the slug (`[a-z0-9-]{1,50}`); `{menu}`, `{item}`, `{media}` are ULID
`public_id`s looked up inside that restaurant. `?branch={slug}` picks the branch, `?lang=en|sw` the language (kept in
the `mezaplus_lang` cookie).

| Method | URI | Name | Middleware | Notes |
|---|---|---|---|---|
| GET | `/q/{token}` | `customer.qr` | `throttle:qr-scan` (60/min) | Resolves the code, records the scan, redirects (302) to the only available menu or the menu list; `noindex`, `no-store`. Unknown, malformed, inactive or not-active restaurant → identical 404; restricted subscription → 503 |
| GET | `/r/{restaurant}` | `customer.restaurant` | `throttle:portal` (120/min) | Restaurant page: branches, today's hours, available menus |
| GET | `/r/{restaurant}/menu` | `customer.menus` | `throttle:portal` | Menus available now; one menu → redirect to it |
| GET | `/r/{restaurant}/menu/{menu}` | `customer.menu` | `throttle:portal` | Published menu for the branch and language; otherwise 404 |
| GET | `/r/{restaurant}/items/{item}` | `customer.item` | `throttle:portal` | Only items visible in an available menu |
| GET | `/r/{restaurant}/media/{media}/{variant?}` | `customer.media` | `throttle:portal` | Logo, cover, active item photos, active category images, banners of scheduled or active offers; `variant` = `thumb` (480 px WebP) |
| GET | `/r/{restaurant}/offers` | `customer.offers` | `throttle:portal` | Running offers (for the branch); 404 when the plan has no campaigns/vouchers |
| GET | `/r/{restaurant}/offers/{campaign}` | `customer.offers.show` | `throttle:portal` | Offer page with the claim form (sets the `mezaplus_claim` nonce cookie); records `offer_view`; `no-store` |
| POST | `/r/{restaurant}/offers/{campaign}/claim` | `customer.offers.claim` | `throttle:portal`, `throttle:offer-claim` (10/min) | Foreign origin 403; bad, reused or expired token 419; quota/schedule/branch 409; success 303 to the voucher page and the `mezaplus_vouchers` cookie |
| GET | `/r/{restaurant}/voucher/{voucher}?t={token}` | `customer.voucher` | `throttle:portal` | The holder's private page; 404 without the right token; code shown only while usable; `no-store`, `no-referrer`, `noindex`; reachable while the menu is hidden by a restricted plan |
| GET | `/r/{restaurant}/vouchers` | `customer.vouchers` | `throttle:portal` | This browser's vouchers (from the cookie) and, when signed in, the customer's vouchers; `no-store` |
| GET | `/r/{restaurant}/account` | `customer.account` | `throttle:portal` | Signed out: sign-in form (sets `mezaplus_form`); signed in: *My account* (visit code, vouchers, details, personal offers, visits, data). `?return=` back to an offer; `no-store`; reachable while restricted |
| POST | `/r/{restaurant}/customer/verify/request` | `customer.verify.request` | `throttle:customer-verify-request` (10/hour per IP) | `channel` (`email`/`sms`), `address`; generic 303 to the code page and the `mezaplus_verify` cookie; 422 bad address, 429 too soon or too many |
| GET | `/r/{restaurant}/customer/verify` | `customer.verify` | `throttle:portal` | Code form (needs the `mezaplus_verify` cookie, else back to the account page) |
| POST | `/r/{restaurant}/customer/verify/confirm` | `customer.verify.confirm` | `throttle:customer-verify-confirm` (20/hour per IP) | `code`, `privacy` (required), `marketing`, `name`; success 303 to `return` or the account and the `mezaplus_customer` session cookie; 422 wrong, expired or used code |
| POST | `/r/{restaurant}/customer/profile` | `customer.profile` | `throttle:customer-account` (20/min) | Signed in; `name`, `birth_month`, `birth_day` (birthday set once) |
| POST | `/r/{restaurant}/customer/consent` | `customer.consent` | `throttle:customer-account` | Signed in; `marketing` 0/1 (versioned grant or withdrawal) |
| GET | `/r/{restaurant}/customer/export` | `customer.export` | `throttle:customer-account` | Signed in; JSON download of the customer's data |
| POST | `/r/{restaurant}/customer/delete` | `customer.delete` | `throttle:customer-account` | Signed in; `confirm=1`; erases the account and signs out |
| POST | `/r/{restaurant}/customer/logout` | `customer.logout` | `throttle:customer-account` | Ends this session |
| GET | `/r/{restaurant}/loyalty` | `customer.loyalty` | `throttle:portal` | Programme landing: how to earn, rewards; signed in: balance, join and claim buttons; without a live programme (or the plan feature) a short "no programme" notice |
| GET | `/r/{restaurant}/loyalty/rewards` | `customer.loyalty.rewards` | `throttle:portal` | Same page, opened at the rewards |
| GET | `/r/{restaurant}/loyalty/account` | `customer.loyalty.account` | `throttle:portal` | Signed in (else to sign-in with `return=loyalty`): membership number, balance, lots expiring, history, reward vouchers; `no-store`; reachable while restricted |
| POST | `/r/{restaurant}/loyalty/join` | `customer.loyalty.join` | `throttle:loyalty-member` (10/min) | Signed in, form token `loyalty-join`; creates the account |
| POST | `/r/{restaurant}/loyalty/rewards/{reward}/claim` | `customer.loyalty.claim.store` | `throttle:loyalty-member` | Signed in, form token `loyalty-claim`, `idempotency_key`; deducts and issues the voucher; 303 to the voucher page |
| GET | `/r/{restaurant}/loyalty/claims/{claim}` | `customer.loyalty.claim` | `throttle:portal` | The owner's reward voucher (code while usable); 404 for anyone else; `no-store`, `no-referrer`; reachable while restricted |

| POST | `/r/{restaurant}/beacon/category` | `customer.beacon.category` | `throttle:portal-beacon` (60/min per IP) | Same-site Origin (else 403); `category` public id; records a `category_view`; always 204 |
| GET | `/r/{restaurant}/feedback` | `customer.feedback` | `throttle:portal` | Rating, comment, branch, reply-by-e-mail for signed-in customers with a verified address; sets the form nonce; `no-store`, `noindex`; reachable while restricted |
| POST | `/r/{restaurant}/feedback` | `customer.feedback.store` | `throttle:feedback` (10/hour per IP) | Form token `feedback`, same-site Origin; `rating` 1–5, `comment` ≤ 1,000, `branch` (slug), `wants_reply`, `qr`; 303 to the thank-you page (also for a second feedback the same day); 419 token, 403 origin, 422 validation |
| GET | `/r/{restaurant}/feedback/thanks` | `customer.feedback.thanks` | `throttle:portal` | Thank you and the review links, for every rating |

`/q/{token}` of an **offer** code redirects to `customer.offers.show` while the offer is live, otherwise to the menu.
A **loyalty** code redirects to `customer.loyalty` (the plan feature is checked when the code is created).
A **feedback** code redirects to `customer.feedback` (with its branch), also while the menu is hidden.
Tests assert the customer routes are exactly this set (each POST with its own limiter), all throttled, all `/r/` routes with `customer.session`, and without the `web`
group, and that every `tenant.*` route carries the tenant middleware.
