# Permissions

SRS §08 defines platform roles (Owner, Administrator, Support), restaurant roles and a `module.action`
permission catalogue. Phase 01 only establishes the **convention** and the minimum platform gate.

## Implemented in Phase 01

| Ability | Granted to | Enforced at |
|---|---|---|
| `platform.access` | Platform owner (ADR-0005) | `platform` middleware on every `/platform/*` route; navigation |
| `platform.settings.manage` | Platform owner | `SettingsController@index`, `ContactSettings::mount()` **and** `ContactSettings::save()` |

Platform owner = an **active**, **email-verified** user whose email (case-insensitive) is listed in
`MEZAPLUS_PLATFORM_OWNER_EMAILS`. Platform access never grants restaurant privileges (SRS §02).

Account-level rules: every signed-in user may view/edit only their own profile (components always act on
`Auth::user()`, never on an id from the request). Suspended/deactivated users are signed out on their next request.

## Conventions for later phases
- Ability/permission codes: `module.action` (e.g. `menus.publish`), matching SRS §08 catalogue.
- Check on **every** controller action, Livewire action and API endpoint — not only in navigation.
- Navigation items declare an `ability` in `config/navigation.php`; hidden items are still enforced server-side.
- Tenant permissions resolve through membership roles and branch scope (Phase 03).

## Pending
Platform roles table and Administrator/Support roles (Phase 03, replaces ADR-0005 allow-list), restaurant
roles and branch restrictions (Phase 03), subscription feature checks (Phase 04).
