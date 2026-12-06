# ADR-0007: Tabler + Livewire/Alpine integration and theme persistence

**Status:** Accepted.

## Decision
- Tabler CSS/JS and Tabler Icons are bundled by Vite (`resources/css/app.css`, `resources/js/app.js`); Tailwind
  from the skeleton was removed.
- Alpine comes only from Livewire's `@livewireScripts`; app code registers components on `alpine:init`.
- Theme preference (`light`/`dark`/`auto`) is stored in an encrypted, HTTP-only cookie for everyone and in
  `users.theme` for signed-in users; the server renders `data-bs-theme`, a small inline script resolves `auto`.
- Platform layout sets `data-bs-navbar-position="vertical"` (required by Tabler 1.8 for a sidebar plus top bar).
- Livewire components are class-based (`config/livewire.php` `make_command.type = class`).

## Consequences
The CSS bundle is ~147 kB gzip, mostly the full icon font. Before the public customer portal (Phase 07), subset
icons or ship a lighter customer bundle to meet SRS §12 mobile performance.
