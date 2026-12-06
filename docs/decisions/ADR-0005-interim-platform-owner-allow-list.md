# ADR-0005: Interim platform owner allow-list

**Status:** Superseded by [ADR-0010](ADR-0010-platform-roles.md) in Phase 02 (owner approved 2026-12-06). Kept for history.

## Context
The owner asked that the platform owner can modify the public contact details. SRS platform roles
(`roles`, `platform_user_roles`, permissions) are Phase 03 scope and depend on Phase 02 tables.

## Decision
Define gates `platform.access` and `platform.settings.manage`, granted to an **active, email-verified** user whose
email appears in `MEZAPLUS_PLATFORM_OWNER_EMAILS` (server-controlled `.env`). All `/platform` routes require
`auth`, `active`, `verified` and the `platform` middleware; the Livewire settings component re-checks the gate in
`mount()` and `save()`. An empty list grants nobody. A console fallback (`mezaplus:platform:contact`) exists.

## Consequences
- No schema that Phase 03 must undo. Phase 03 re-implements the same gate names on top of platform roles and
  migrates the allow-listed users to the Owner role.
- Changing owners requires editing `.env` and refreshing config cache — acceptable for a single owner pre-launch.
