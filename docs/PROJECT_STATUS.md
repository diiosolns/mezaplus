# Project status

| Phase | Title | Branch | Status |
|---|---|---|---|
| 01 | Application foundation | `phase/01-foundation` | **Merged** — PR [#1](https://github.com/diiosolns/mezaplus/pull/1), merge `7c41166` |
| 02 | Multi-tenancy and onboarding | `phase/02-tenancy` | **Ready for review** (not merged) |
| 03 | Access: employees, roles, branches | — | Not started (prerequisites: docs/phases/02/handover.md) |
| 04 | Billing: plans, subscriptions, invoices, limits | — | Not started |
| 05 | Restaurant setup | — | Not started |
| 06 | Digital menu | — | Not started |
| 07 | QR and customer portal | — | Not started |
| 08 | Campaigns and coupons | — | Not started |
| 09 | Customers and verification | — | Not started |
| 10 | Loyalty | — | Not started |
| 11 | Analytics, exports, feedback | — | Not started |
| 12 | QA, security, deployment, pilot | — | Not started |

Baseline for Phase 02: `main` @ `7c41166`.

Merge metadata (PR URL, merge SHA) is recorded after the owner approves and the merge is verified on `origin/main`.

## Owner decisions
- Recorded for Phase 02 (approved 2026-12-06): ADR-0005 superseded by ADR-0010 (platform roles); ADR-0006 accepted;
  ADR-0009 accepted (SRS stays out of the public repository); ADR-0011 tenancy model; ADR-0012 onboarding and
  lifecycle (pending by default, archive final, email verification required).
- Housekeeping: delete the merged remote branch `phase/01-foundation` (approved; the session's GitHub proxy refused
  the deletion, so it must be done in the GitHub UI).
- Open: production hosting — confirm PHP 8.3+/MySQL 8 or MariaDB 10.6+ on the cPanel account.
