# ADR-0003: Modular monolith layering conventions

**Status:** Accepted.

## Decision
Follow SRS §09.4/§10: module sub-namespaces under `app/Http/Controllers`, `app/Livewire`, `app/Services`,
`app/DTOs`, `app/Events`, `app/Listeners`, `app/Models`. Controllers and Livewire components are thin;
services own transactions and accept/return typed DTOs or models; events fired inside transactions implement
`ShouldDispatchAfterCommit`; side effects are queued listeners; authorization uses `module.action` gates/policies
checked in every action. Route files: `web.php`, `auth.php`, `platform.php`, `tenant.php`, `customer.php`,
`console.php` (+ `api.php` when the API is introduced). Details: `docs/architecture.md`.

## Consequences
Every later phase extends the same structure; reviews reject business logic in controllers/components.
