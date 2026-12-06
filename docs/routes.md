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

Platform routes bind tenants by ULID `public_id` (never by slug or numeric id). Other SRS §09.1 platform routes
(plans, subscriptions, invoices, payments, analytics, audit-logs) are added by the phases that implement them.

## Restaurant workspace (SRS §09.2; prefix `/app/{tenant}`, names `tenant.*`)
Group middleware (`bootstrap/app.php`): `web`, `auth`, `active`, `verified`, `tenant.resolve`, `tenant.membership`.
`{tenant}` is the restaurant slug. `tenant.resolve` runs before route-model binding (priority list), so child models
bind inside the tenant.

| Method | URI | Name | Route middleware |
|---|---|---|---|
| GET | `/app/{tenant}` | `tenant.home` | redirects to the dashboard |
| GET | `/app/{tenant}/dashboard` | `tenant.dashboard` | `tenant.active:setup`, `can:dashboard.view` |

Responses: unknown slug or non-member → 404; pending (non-owner), suspended, archived → 403 page explaining the
status. Further §09.2 routes arrive with their modules (Phases 03–11).

## System
| GET | `/up` | Laravel health check |
| any | Livewire endpoints (`/livewire-*/update`, assets) | registered by Livewire |
| GET | `{fallback}` | 404 through the web stack (localized, themed error page) |

## Not yet registered (by design)
`/q/{token}`, `/r/{tenant}/…` (SRS §09.3, Phase 07) return 404 — draft menus and pending restaurants are never
public. Tests assert no `customer.*` route exists yet and that every `tenant.*` route carries the tenant middleware.
