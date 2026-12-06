# Changelog

All notable changes are recorded here. Versions follow the phase delivery plan (SRS §15).

## [Unreleased] — Phase 01: Application foundation

### Added
- Laravel 13.45.0 application with Livewire 4.4.11 (Alpine bundled once), Tabler 1.8.1 / Bootstrap 5, Vite 8.
- Four layouts: marketing, platform, tenant (workspace), customer; responsive navigation; light/dark/system theme
  persisted in cookie and user profile.
- Marketing site: home, features (marked "coming soon"), indicative pricing (TZS), demo request, FAQ, contact.
- Contact/demo inquiry form (Livewire) stored in `contact_inquiries`, emailed to the support address after commit;
  honeypot and per-IP rate limit.
- Authentication: login/logout, throttling, password reset (enumeration-safe), email verification, password
  confirmation, suspended-user handling; profile (details, password, language/theme preferences).
- English and Swahili translations (UI, validation, auth, password reset and verification emails).
- Platform area (`/platform`) with interim owner allow-list (ADR-0005) and editable public contact details
  (`platform_settings`), plus `mezaplus:platform:contact` command.
- `mezaplus:create-platform-admin` command (interactive password, no hard-coded credentials).
- Custom 401/403/404/419/429/500/503 pages with context-aware, safe return links.
- Security headers, request IDs, UTC storage with Africa/Dar_es_Salaam display, TZS money formatting.
- Idempotent `ProductionSeeder`; CI on MySQL 8.0 and MariaDB 10.11, Pint, Vite build, Composer/npm audit.
- Project documentation, ADRs and phase records.
