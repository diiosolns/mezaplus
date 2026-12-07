# Configuration

All values come from `.env` (template: `.env.example`) through `config/*.php`. Never commit `.env`.

## Required production values (SRS §13)
```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
DB_CONNECTION=mysql        # MySQL 8.0+/MariaDB 10.6+
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
MAIL_MAILER=smtp           # with MAIL_HOST/PORT/USERNAME/PASSWORD/FROM_ADDRESS
```

## MezaPlus settings
| Variable | Default | Meaning |
|---|---|---|
| `MEZAPLUS_DISPLAY_TIMEZONE` | `Africa/Dar_es_Salaam` | Time zone for displaying dates (storage is always UTC) |
| `MEZAPLUS_PLATFORM_OWNER_EMAILS` | empty | **Legacy.** Read only by the one-off `mezaplus:platform:bootstrap-owners` upgrade command; grants no access by itself (ADR-0010) |
| `TENANCY_REGISTRATION_ENABLED` | `true` | Show and accept the public `/register` restaurant form |
| `TENANCY_REQUIRES_APPROVAL` | `true` | New self-service restaurants start `pending` until a platform user approves them; `false` makes them `active` immediately |
| `TENANCY_INVITATION_TTL_DAYS` | `7` | Days an employee invitation link stays valid (ADR-0013). Re-send cool-down (60 s) and limit (5 sends) are fixed in `config/tenancy.php` |
| `MEZAPLUS_CONTACT_PHONE` | `+255752194092` | Seed value for the public phone (only used if not yet in DB) |
| `MEZAPLUS_CONTACT_EMAIL` | `support@mezaplus.nizybit.pw` | Seed value for the public support email |
| `MEZAPLUS_PASSWORD_CHECK_COMPROMISED` | `false` | Check new passwords against Have I Been Pwned (needs outbound HTTPS) |
| `MEZAPLUS_HSTS` | `false` | Send `Strict-Transport-Security` on HTTPS responses |
| `RESTAURANT_DEFAULT_CURRENCY` | `TZS` | Default currency for new restaurants (`config/restaurant.php`) |
| `RESTAURANT_DEFAULT_TIMEZONE` | `Africa/Dar_es_Salaam` | Default restaurant time zone |
| `RESTAURANT_DEFAULT_LOCALE` | `en` | Default restaurant language |

After changing `.env` on a server with cached config, run `php artisan config:cache` (or `config:clear`).

## Runtime-editable settings (database)
`platform_settings` keys `contact.phone`, `contact.email`: edited by the platform owner at **/platform/settings**
or with `php artisan mezaplus:platform:contact --phone=… --email=…`. Seeders never overwrite them.

## Fixed application settings
- `config/tenancy.php`: slug length/pattern and the reserved slug list, business types, default plan intent (`trial`).
- `config/app.php` `timezone` = `UTC` (do not change).
- `config/database.php` mysql/mariadb: `engine=InnoDB`, `timezone=+00:00`, `utf8mb4_unicode_ci`.
- `config/marketing.php`: indicative plans shown on `/pricing` (SRS §11.3).
- `config/navigation.php`: workspace navigation items with required abilities.
- `config/livewire.php`: class-based components, brand progress-bar colour.
