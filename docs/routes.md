# Routes

Generated from `php artisan route:list --except-vendor` (Phase 01). Files: `routes/web.php`, `routes/auth.php`,
`routes/platform.php`, `routes/tenant.php` (empty), `routes/customer.php` (empty), `routes/console.php`.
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

## Account (`web`, `auth`, `active`)
| GET | `/account` | `account.dashboard` | + `verified` |
| GET | `/account/profile` | `account.profile` | (unverified users may open it to fix their email) |

## Platform (`web`, `auth`, `active`, `verified`, `platform`; prefix `/platform`, names `platform.*`)
| GET | `/platform/dashboard` | `platform.dashboard` |
| GET | `/platform/settings` | `platform.settings.index` (Livewire `platform.contact-settings`) |

Other SRS §09.1 platform routes are added by the phases that implement them.

## System
| GET | `/up` | Laravel health check |
| any | Livewire endpoints (`/livewire-*/update`, assets) | registered by Livewire |
| GET | `{fallback}` | 404 through the web stack (localized, themed error page) |

## Not yet registered (by design)
`/app/{tenant}/…` (SRS §09.2, Phases 02–11) and `/q/{token}`, `/r/{tenant}/…` (SRS §09.3, Phase 07+) return 404.
A test asserts no `tenant.*` or `customer.*` route exists before tenancy.
