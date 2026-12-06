# Phase 02 plan — Multi-tenancy and onboarding

- **SRS scope:** §02 (tenant isolation, middleware), §03 (onboarding, tenant administration), §07.1–07.3
  (tenancy, identity/access, minimum branches), §09 (routes), §10 (services, events, Livewire), §12 (security).
- **Base:** `main` @ `7c41166ccee5b3d1a380cc37413b3b69a5d88577` (Phase 01 merged). **Branch:** `phase/02-tenancy`.

## Owner decisions (approved 2026-12-06, "approved all")
| # | Decision | Recorded in |
|---|---|---|
| 1 | Self-service registration; new restaurants start **pending** (`TENANCY_REQUIRES_APPROVAL=true`); the owner may prepare a pending restaurant (dashboard only) | ADR-0012 |
| 2 | Verified email required before `/app/{tenant}` | ADR-0012 |
| 3 | Archive is final; suspension blocks restaurant staff only | ADR-0012 |
| 4 | Slugs 3–50 chars `[a-z0-9-]`, no leading/trailing/double hyphen; reserved words | `config/tenancy.php`, ADR-0011 |
| 5 | Platform roles Owner/Administrator/Support replace the env allow-list; env list becomes a one-off bootstrap | ADR-0010 (supersedes ADR-0005) |
| 6 | Seed the permission catalogue and 9 system restaurant roles; only Owner assigned at onboarding; custom roles in Phase 03 | docs/permissions.md |
| 7 | Trial recorded as setting `onboarding.plan_intent = trial`; plans in Phase 04 | ADR-0012 |
| 8 | Defaults "Main Branch" / "Tawi Kuu", "Main Menu" / "Menyu Kuu" (by restaurant language) | `TenantRegistrationService` |
| 9 | Platform-created restaurants: existing user → owner; new email → account + set-password link | ADR-0012 |
| 10 | Marketing "Register" CTA → `/register` | views |
| 11 | ADR-0005 superseded, ADR-0006 accepted | ADRs |
| 12 | SRS stays out of the public repository | ADR-0009 |
| 13 | Delete merged remote branch `phase/01-foundation` | blocked by session proxy — see handover |

## Work breakdown
1. Migrations (9, additive) + enums + models with fail-closed tenant scope.
2. `TenantContext`, `TenantResolver`, middleware (`ResolveTenant`, `EnsureTenantMembership`, `EnsureTenantActive`),
   priority before `SubstituteBindings`; context cleared per request and per queued job.
3. Access: `PermissionCatalog`, `AccessCatalogSeeder`, `PlatformAccessService`, `TenantAccessService`, `Gate::before`.
4. Onboarding: `TenantRegistrationData`, `TenantRegistrationService` (one transaction), `TenantRegistered` after commit,
   queued platform notification; `/register` UI with slug suggestion.
5. Platform: `/platform/tenants` (Livewire `TenantTable`, show, create, status) with `TenantStatusService` (row lock).
6. Workspace: `/app/{tenant}` dashboard, setup checklist, restaurant switcher, `/account/restaurants`.
7. Tenant-aware Livewire concern, job trait + middleware, `TenantCache`.
8. Audit foundation (`activity_logs`, `AuditService`).
9. Tests: positive, negative, authorization, two-tenant isolation, Livewire, jobs, concurrency (second MySQL connection).
10. Documentation, ADR-0010/0011/0012, screenshots, phase records.

## Out of scope (later phases)
Employees/invitations/branch access/custom roles (03), plans and billing (04), restaurant profile/hours/tables (05),
menu content and publishing (06), public `/r/{tenant}` and QR (07).
