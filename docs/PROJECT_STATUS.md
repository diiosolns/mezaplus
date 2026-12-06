# Project status

| Phase | Title | Branch | Status |
|---|---|---|---|
| 01 | Application foundation | `phase/01-foundation` | **Ready for review** (not merged) |
| 02 | Multi-tenancy and onboarding | — | Not started (prerequisite: Phase 01 merged) |
| 03 | Access: employees, roles, branches | — | Not started |
| 04 | Billing: plans, subscriptions, invoices, limits | — | Not started |
| 05 | Restaurant setup | — | Not started |
| 06 | Digital menu | — | Not started |
| 07 | QR and customer portal | — | Not started |
| 08 | Campaigns and coupons | — | Not started |
| 09 | Customers and verification | — | Not started |
| 10 | Loyalty | — | Not started |
| 11 | Analytics, exports, feedback | — | Not started |
| 12 | QA, security, deployment, pilot | — | Not started |

Baseline: `main` @ `87695c9` (initial repository baseline, approved bootstrap 2026-12-06).

Merge metadata (PR URL, merge SHA) is recorded after the owner approves and the merge is verified on `origin/main`.

## Open owner decisions
- ADR-0005 interim platform owner allow-list — confirm.
- ADR-0006 `contact_inquiries` table (SRS addition) — confirm.
- ADR-0009 commit the SRS PDF to a public repository? — decide.
- Production hosting: confirm PHP 8.3+/MySQL 8 or MariaDB 10.6+ on the cPanel account.
