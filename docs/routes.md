# Routes

Generated from `php artisan route:list --except-vendor` (Phase 02). Files: `routes/web.php`, `routes/auth.php`,
`routes/platform.php`, `routes/tenant.php`, `routes/customer.php` (empty), `routes/console.php`.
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

## Platform (`web`, `auth`, `active`, `verified`, `platform`; prefix `/platform`, names `platform.*`)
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

Platform routes bind tenants by ULID `public_id` (never by slug or numeric id). Other SRS §09.1 platform routes
(plans, subscriptions, invoices, payments, analytics, audit-logs) are added by the phases that implement them.

## Restaurant workspace (SRS §09.2; prefix `/app/{tenant}`, names `tenant.*`)
Group middleware (`bootstrap/app.php`): `web`, `auth`, `active`, `verified`, `tenant.resolve`, `tenant.membership`.
`{tenant}` is the restaurant slug. `tenant.resolve` runs before route-model binding (priority list), so child models
bind inside the tenant.

| Method | URI | Name | Route middleware |
|---|---|---|---|
| GET | `/app/{tenant}` | `tenant.home` | redirects to the dashboard |
| GET | `/app/{tenant}/dashboard` | `tenant.dashboard` | `tenant.active:setup`, `tenant.permission:dashboard.view` |

Phase 03 routes (all `tenant.active`; `{membership}`, `{role}`, `{branch}` are ULID `public_id`s bound inside the
tenant, so another restaurant's ids give 404):

| Method | URI (after `/app/{tenant}`) | Name | Route middleware / policy |
|---|---|---|---|
| GET | `/employees` | `tenant.employees.index` | `employees.view` (Livewire `tenant.employee-table`, `tenant.invitation-table`) |
| GET | `/employees/create` | `tenant.employees.create` | `employees.create` |
| POST | `/employees` | `tenant.employees.store` | `employees.create`, `throttle:invitations` (30/h/user); `method=invite|add` |
| GET | `/employees/{membership}` | `tenant.employees.show` | `employees.view` + policy `view` |
| PUT | `/employees/{membership}/access` | `tenant.employees.access.update` | `employees.update` + policy `update` (authority) |
| PUT | `/employees/{membership}/details` | `tenant.employees.details.update` | `employees.update` + policy `update` |
| PATCH | `/employees/{membership}/status` | `tenant.employees.status` | `employees.deactivate` + policy `deactivate` |
| POST | `/employees/{membership}/ownership` | `tenant.employees.ownership` | `throttle:auth`; owner only; `password`, `confirm_slug` |
| GET | `/roles`, `/roles/{role}` | `tenant.roles.index`, `.show` | `roles.view` |
| GET/POST | `/roles/create` (`?from={role}` clones), `/roles` | `tenant.roles.create`, `.store` | `roles.manage` |
| GET/PUT/DELETE | `/roles/{role}/edit`, `/roles/{role}` | `tenant.roles.edit`, `.update`, `.destroy` | `roles.manage`; custom roles only |
| GET | `/branches` | `tenant.branches.index` | `branches.view` (list filtered to the member's branches) |
| GET/POST | `/branches/create`, `/branches` | `tenant.branches.create`, `.store` | `branches.create`; all-branch members only |
| GET/PUT | `/branches/{branch}/edit`, `/branches/{branch}` | `tenant.branches.edit`, `.update` | `branches.update`, `tenant.branch` |
| PATCH | `/branches/{branch}/status` | `tenant.branches.status` | `branches.update`, `tenant.branch` |
| POST | `/branches/{branch}/primary` | `tenant.branches.primary` | `branches.update`, `tenant.branch`; all-branch members only |
| DELETE | `/branches/{branch}` | `tenant.branches.destroy` | `branches.delete`, `tenant.branch`; non-primary, no staff assigned |

Responses: unknown slug or non-member → 404; pending (non-owner), suspended, archived → 403 page explaining the
status. Further §09.2 routes arrive with their modules (Phases 03–11).

## System
| GET | `/up` | Laravel health check |
| any | Livewire endpoints (`/livewire-*/update`, assets) | registered by Livewire |
| GET | `{fallback}` | 404 through the web stack (localized, themed error page) |

## Not yet registered (by design)
`/q/{token}`, `/r/{tenant}/…` (SRS §09.3, Phase 07) return 404 — draft menus and pending restaurants are never
public. Tests assert no `customer.*` route exists yet and that every `tenant.*` route carries the tenant middleware.
