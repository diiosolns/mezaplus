# Phase 03 test report

## Environment
- Ubuntu 24.04 container, PHP 8.3.6, Composer 2.8.12, Node 22.23 / npm 10.
- MariaDB 10.11.14 (local), with these databases:
  - `mezaplus_testing` for the test suite;
  - throwaway `mezaplus_migcheck` for the clean-install and upgrade checks (dropped afterwards);
  - `mezaplus` for local development, with demo data for the screenshots.
- Chromium and Playwright for the UI walkthrough.
- Date: 2026-12-07.

## Commands and results
| # | Command | Exit | Result |
|---|---|---|---|
| 1 | `PAO_DISABLE=1 php vendor/bin/phpunit` (DB_HOST=127.0.0.1, MariaDB) | 0 | **OK (344 tests, 2577 assertions)** |
| 2 | `php vendor/bin/phpunit --order-by=random` ×3 (seeds 1796626913, 1796627310, 1796627358) | 0 | OK (344 tests, 2577 assertions) on each run (the first before the formatting-only `pint` fixes, the other two after) |
| 3 | `vendor/bin/pint --test` | 0 | clean (after running `pint` on the new files) |
| 4 | `composer validate --strict` | 0 | valid |
| 5 | `composer audit` | 0 | no advisories |
| 6 | `npm audit --omit=dev` | 0 | 0 vulnerabilities |
| 7 | `npm run build` | 0 | CSS 1,024.85 kB / 147.25 kB gzip; JS 206.38 kB / 61.48 kB gzip (unchanged) |
| 8 | Throwaway DB: `migrate --force`, then `db:seed --force` | 0 / 0 | 19 migrations; the catalogue seeded with 56 permissions (9 + 47) |
| 9 | Throwaway DB: `migrate:rollback --step=5 --force` | 0 | all 5 Phase 03 migrations reverted cleanly |
| 10 | **Upgrade path**: on the Phase 02 schema, insert legacy rows (owner and non-owner memberships, a custom role), then `migrate --force` and seed ×2 | 0 | memberships backfilled with 26-char `public_id` and `branch_scope = all`; all roles got unique `public_id`s; seeder idempotent (56 permissions) |
| 11 | `php artisan route:cache` and `config:cache` (then cleared) | 0 | both cache (no closures) |
| 12 | Playwright walkthrough (desktop 1280×900; mobile 390×844 in Swahili) | 0 | 16 screenshots in `screenshots/`; only console error: the intended 403 for a branch manager on `/roles` |

**Not run here:**
- MySQL 8.0 and PHP 8.4. The CI matrix runs them after push.
- Real SMTP. Only the log and array mailers were used.

## New test classes (89 tests)
| Class | Tests | Covers |
|---|---|---|
| `Access\RoleCapabilitiesTest` | 20 | **All default role capabilities**: each of the 9 roles checked against all 47 codes plus a platform code, and over HTTP on 7 screens (allowed or 403). The seeded roles match the catalogue. Owner-only codes appear in no other role. |
| `Access\EmployeeInvitationTest` | 16 | Covers: hashed storage, encrypted mail, audit, no access before acceptance; a new person registering (auto-verified, correct role); an existing member of another restaurant accepting; **replay**; recipient binding; an existing account cannot register; expiry; revocation and unknown tokens (410, malformed token 404); re-send replacing the token with cool-down; one open invitation per email; inviting active members refused; inviter demoted or deactivated before acceptance; suspended restaurant; former employee re-joining; tenant-isolated invitation lists. |
| `Access\EmployeeManagementTest` | 9 | Add with a new account (reset link) or an existing one (notified, password untouched); validation; employee number unique per restaurant only; access and details updates; **deactivation revokes access on the next request** (404) and reactivation restores it; **suspended employee** loses access; search and filters; a branch-limited manager sees only overlapping staff. |
| `Access\PrivilegeEscalationTest` | 14 | Owner role never assignable; manager cannot assign a role with permissions they lack; no raising others or oneself; owner membership untouchable; cannot manage a superior; branch-limited actor cannot grant all or other branches, nor manage an all-branch member; **cross-tenant role and branch ids rejected** (validation or 404); custom roles only from held permissions and never owner-only; system roles immutable; a role in use cannot be deleted; **direct HTTP** without permission → 403 on all 7 mutating endpoints; **Livewire**: owner or self deactivation → 403, unknown id → 404, locked tenant id cannot be changed, waiter cannot mount, demoted manager's stale component → 403, owner control case succeeds; invitation revoke by a deactivated member → 403. |
| `Access\BranchAccessTest` | 9 | **Unauthorized branch access** → 403 (edit, update, status); `selected` with no branches gives no access; list filtered to the member's branches; other restaurant's branch → 404; CRUD with audit; primary branch protected and movable; inactive branch cannot become primary; a branch with staff cannot be deleted; branch-limited members cannot create, delete or move the primary; waiter refused. |
| `Access\OwnershipTransferTest` | 7 | Transfer succeeds (single owner, roles swapped, scope `all`, audited, billing permission moves); wrong password or slug (exact match) refused; only the owner may transfer; target must be an active, verified, unsuspended member of this restaurant; **last owner** cannot be deactivated or have access rewritten; rate limit (429 after 10). |
| `Access\AccessConcurrencyTest` | 2 | Second InnoDB connection. Acceptance waits on the locked invitation row (1205), then fails once it has been used. Transfer waits on the locked tenant row (1205), then succeeds once. A repeated transfer by the former owner is refused. |
| `Platform\PlatformUsersTest` | 7 | Support can view only; administrator suspends (reason required, audited; the user is signed out) and reactivates; no one suspends themselves or a platform Owner; only Owners grant or revoke roles (validation and unknown codes handled); last Owner protected; restaurant staff get 403; Livewire search. |
| `Database\AccessSchemaTest` | 5 | New columns; composite FKs and their delete rules; unique keys; a cross-restaurant branch link is rejected by the database; `pending_email` counts only open invitations. |

Changed: `Database\TenancySchemaTest` (permission count 53 → 56).

## Acceptance criteria → evidence
| Criterion | Tests |
|---|---|
| All default role capabilities | `RoleCapabilitiesTest` (both data providers) |
| Unauthorized branch access | `BranchAccessTest::test_member_limited_to_one_branch_cannot_open_another`, `…selected_scope_with_no_branches…` |
| Invitation replay | `EmployeeInvitationTest::test_invitation_cannot_be_replayed`, `AccessConcurrencyTest` |
| Suspended employee | `EmployeeManagementTest::test_suspended_account_loses_access_everywhere`, `…deactivation_revokes_access…`, `OwnershipTransferTest` (suspended target) |
| Role escalation | `PrivilegeEscalationTest` (8 tests) |
| Last owner | `OwnershipTransferTest::test_the_last_owner_cannot_be_deactivated_demoted_or_removed`, `PrivilegeEscalationTest::test_nobody_changes_the_owner_membership`, `PlatformUsersTest::test_the_last_platform_owner_cannot_be_removed` |
| Cross-tenant role assignment | `PrivilegeEscalationTest::test_roles_and_branches_from_another_restaurant_are_rejected`, `AccessSchemaTest` |
| Direct HTTP and Livewire bypass | `PrivilegeEscalationTest::test_requests_without_the_permission_are_refused_over_http`, `…livewire_actions_reauthorize_every_call`, `…livewire_invitation_actions_reauthorize` |

## Screenshots (`screenshots/`)
- **Owner:** `employees-index-owner`, `employees-create`, `employee-show-access`,
  `employee-show-ownership-transfer`, `roles-index`, `role-edit-custom`, `branches-index-owner`.
- **Branch manager:** `branches-index-branch-limited`, `employees-index-branch-manager`,
  `roles-forbidden-branch-manager` (403).
- **Invitations:** `invitation-register`, `invitation-register-mobile` (Swahili, 390 px), `invitation-invalid` (410).
- **Platform:** `platform-users-index`, `platform-user-show-owner`, `platform-user-show-support`.

The screenshots use fictitious local demo data (`*.demo.test`, `example.com`).
