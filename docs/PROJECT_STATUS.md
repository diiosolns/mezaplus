# Project status

| Phase | Title | Branch | Status |
|---|---|---|---|
| 01 | Application foundation | `phase/01-foundation` | **Merged** — PR [#1](https://github.com/diiosolns/mezaplus/pull/1), merge `7c41166` |
| 02 | Multi-tenancy and onboarding | `phase/02-tenancy` | **Merged** — PR [#2](https://github.com/diiosolns/mezaplus/pull/2), merge `ea5a236` |
| 03 | Access: employees, roles, branches | `phase/03-access` | **Merged** — PR [#3](https://github.com/diiosolns/mezaplus/pull/3), merge `20de7dc` |
| 04 | Billing: plans, subscriptions, invoices, limits | `phase/04-billing` | **Merged** — PR [#4](https://github.com/diiosolns/mezaplus/pull/4), merge `acf2219` |
| 05 | Restaurant profiles, branding, branches and tables | `phase/05-restaurant-setup` | **Ready for review** (not pushed, not merged) |
| 06 | Digital menu | — | Not started (prerequisites: docs/phases/05/handover.md) |
| 07 | QR and customer portal | — | Not started |
| 08 | Campaigns and coupons | — | Not started |
| 09 | Customers and verification | — | Not started |
| 10 | Loyalty | — | Not started |
| 11 | Analytics, exports, feedback | — | Not started |
| 12 | QA, security, deployment, pilot | — | Not started |

Baseline for Phase 05: `main` @ `acf2219`.

Merge metadata (PR URL, merge SHA) is recorded after the owner approves and the merge is verified on `origin/main`.

## Owner decisions
- Recorded for Phase 02 (approved 2026-12-06): ADR-0005 superseded by ADR-0010 (platform roles); ADR-0006 accepted;
  ADR-0009 accepted (SRS stays out of the public repository); ADR-0011 tenancy model; ADR-0012 onboarding and
  lifecycle (pending by default, archive final, email verification required).
- Recorded for Phase 03 (approved 2026-12-07): ADR-0013 access model — single owner with transfer, branch scope
  all/selected, no-escalation rules, hashed single-use invitations, direct add, deactivation, basic branches, custom
  roles, platform users screen; owner MFA deferred to Phase 12.
- Recorded for Phase 04 (approved 2026-12-07): ADR-0014 — the 16 billing decisions (one subscription per restaurant,
  14-day trial, 7-day grace, restricted mode, manual payments only, pro-rated upgrades, period-end downgrades, limits
  never delete data, proposed pricing as seed data).
- Recorded for Phase 05 (approved 2026-12-07): ADR-0015 — the 12 restaurant setup decisions (existing permission
  codes for tables and settings, basic vs advanced branding, allowlisted colours/themes/layouts/system fonts, safe
  WebP uploads in private storage, local-time hours with overnight periods and exceptions, tables unique per branch
  without a plan limit, publish readiness, https social links, hand-entered coordinates, media ids instead of paths).
- Housekeeping: delete the merged remote branches `phase/01-foundation`, `phase/02-tenancy`, `phase/03-access` and `phase/04-billing` in
  the GitHub UI (the session's GitHub proxy refuses branch deletion).
- Open: final pricing (the seeded TZS 20,000 / 50,000 / 100,000 monthly prices are SRS proposals, not validated).
- Open: VAT/TRA — `BILLING_TAX_RATE` is 0; registration status, rate and invoice wording need the owner's
  confirmation.
- Open: payment gateway — Snippe proposed; integrate against its sandbox first; any live charge needs separate
  approval. Until then payments are recorded manually.
- Open: production hosting — confirm PHP 8.3+/MySQL 8 or MariaDB 10.6+ on the cPanel account.
