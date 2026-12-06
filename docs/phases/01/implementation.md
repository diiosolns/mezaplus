# Phase 01 implementation

## Files (by area)
| Area | Files |
|---|---|
| Bootstrap/config | `bootstrap/app.php`, `config/{mezaplus,restaurant,marketing,navigation,livewire}.php`, `config/{app,database}.php` (name, InnoDB, UTC), `.env.example`, `phpunit.xml` |
| Migrations | `database/migrations/0001_01_01_000000_create_users_table.php`, `2026_12_06_000100_create_platform_settings_table.php`, `2026_12_06_000200_create_contact_inquiries_table.php` (+ Laravel cache/jobs) |
| Seeders/factories | `DatabaseSeeder`, `ProductionSeeder`, `PlatformSettingsSeeder`, `UserFactory`, `Platform/ContactInquiryFactory` |
| Models/enums | `Models/User`, `Models/Platform/{PlatformSetting,ContactInquiry}`, `Enums/{UserStatus,ThemePreference,ContactInquiryType,ContactInquiryStatus}` |
| Services/DTOs | `Services/Access/{AuthenticationService,ProfileService,UserProvisioningService}`, `Services/Platform/{PlatformSettingsService,ContactInquiryService}`, `DTOs/Access/LoginData`, `DTOs/Platform/{ContactDetails,ContactInquiryData}`, `Exceptions/Domain/AuthenticationFailed` |
| Events/notifications | `Events/Platform/ContactInquirySubmitted` (after commit), `Listeners/Platform/NotifySupportOfContactInquiry` (queued), `Notifications/Platform/ContactInquiryReceived` |
| Middleware | `SetLocale`, `EnsureUserIsActive`, `EnsurePlatformUser`, `SecurityHeaders`, `TrackRequestContext` |
| Controllers | `Auth/{Login,PasswordResetLink,NewPassword,EmailVerification,ConfirmPassword}Controller`, `Marketing/PageController`, `Account/{Dashboard,Profile}Controller`, `Platform/{Dashboard,Settings}Controller`, `Preferences/{Locale,Theme}Controller` |
| Livewire | `Account/{UpdateProfileInformation,UpdatePassword,UpdatePreferences}`, `Platform/ContactSettings`, `Marketing/InquiryForm` |
| Support | `Money`, `DisplayTime`, `Locales`, `ThemeResolver`, `ErrorContext`, `PlatformAccess`, `Navigation/NavigationBuilder` |
| Console | `mezaplus:create-platform-admin`, `mezaplus:platform:contact` |
| Routes | `routes/{web,auth,platform,tenant,customer,console}.php` — see `docs/routes.md` |
| Views | `layouts/{marketing,platform,tenant,customer}`, `partials/*`, `marketing/*`, `auth/*`, `account/*`, `platform/*`, `livewire/*`, `errors/{layout,401,403,404,419,429,500,503}` |
| Front end | `resources/css/app.css`, `resources/js/{app,theme}.js`, `vite.config.js`, `package.json` |
| Translations | `lang/sw.json` (184 strings), `lang/{en,sw}/{auth,passwords,pagination,validation}.php` |
| CI | `.github/workflows/ci.yml` |

## Schema changes
See `docs/database/schema.md` (5 migrations, 11 tables).

## Services
- `AuthenticationService::attempt(LoginData): User` — throttle, credential check, inactive refusal, login, `last_login_at`.
- `ProfileService` — update information (email change → re-verification after commit), password, preferences.
- `PlatformSettingsService` — cached get/set (cache cleared after commit), `seedDefault` (idempotent), contact details.
- `ContactInquiryService::submit(ContactInquiryData)` — transactional insert + after-commit event.

## UI evidence
Screenshots in `docs/phases/01/screenshots/` taken with Playwright/Chromium against `php artisan serve` + MariaDB:

| Screenshot | Shows |
|---|---|
| `home-desktop.png`, `home-dark-desktop.png` | Marketing home, light and dark |
| `home-mobile.png`, `home-mobile-nav-open.png` | iPhone 13 viewport, collapsed and open navigation |
| `features-desktop.png` | "Coming soon" labels, development notice |
| `pricing-desktop.png`, `pricing-sw-dark-desktop.png` | Indicative TZS plans; Swahili + dark |
| `contact-desktop.png` | Contact details from platform settings + form |
| `demo-mobile-validation.png` | Demo form validation on mobile |
| `login-desktop.png`, `login-mobile.png` | Sign-in |
| `account-dashboard-desktop.png`, `account-profile-desktop.png` | Tenant (workspace) layout, profile saved |
| `platform-settings-validation-desktop.png`, `platform-settings-desktop.png` | Platform sidebar layout, contact settings validation and save |
| `error-404-desktop.png`, `error-404-platform-desktop.png` | Error page with home / platform return links |

Browser checks in the same run: `window.Alpine` and `window.Livewire` present with one Livewire script (no duplicate
Alpine); theme persisted across reload; language switch to Swahili via the real form; login redirect to `/account`;
no horizontal overflow on mobile; no failed asset requests (only intentional 404 page loads).

## User/admin instructions
`docs/guides/admin-guide.md`.
