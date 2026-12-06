# ADR-0004: Localization, UTC storage and money handling

**Status:** Accepted.

## Decision
- Locales `en` (default/fallback) and `sw`. Resolution order: session choice → user preference → browser
  `Accept-Language` → `APP_LOCALE`. UI strings use English JSON keys with `lang/sw.json`; a unit test enforces
  Swahili coverage of every literal `__()` string. Validation/auth/password files exist in both languages.
- Application and database sessions run in UTC; display uses `Africa/Dar_es_Salaam` via `DisplayTime`. Restaurant
  defaults (TZS, Africa/Dar_es_Salaam, en) live in `config/restaurant.php` (SRS §13).
- Money is `DECIMAL(18,2)`, handled as strings and formatted by `Money::format()` (e.g. `TZS 15,000`), never floats.

## Consequences
New features must add Swahili strings with their English ones or CI fails.
