# Pilot readiness report

Date: 2026-12-09 · Code: `main` (Phase 12 merged in PR #16, `766772c`; static-analysis follow-up after it) · Prepared by the
development agent for the MezaPlus owner.

## Verdict
**The software is ready for a pilot once it is deployed to the real host. The pilot itself is not ready to start.**
The MVP features of SRS v1.0 are built and tested. The security and operations controls from SRS §12 are in place,
and the deployment was rehearsed in production mode. Before the first restaurant goes live, the owner must:
- provide the hosting account, domain and SMTP (B1–B3);
- decide on data protection and promotions (B4–B5);
- choose the pilot restaurants (B14).

Pilot acceptance can only be given by real restaurant owners. Nothing in this report certifies legal compliance.

## Evidence by area
| Area | Status | Evidence |
|---|---|---|
| Functional scope (SRS §03–§11) | Ready | 690 automated tests on MariaDB 10.11 locally; CI on MySQL 8.0/PHP 8.3 and MariaDB 10.11/PHP 8.4 after push; traceability matrix |
| Tenant isolation | Ready | `TenantIsolationTest`, `TenantLivewireTest`, `TenantJobContextTest`, cross-tenant sweep of 54 record routes (all 403/404), portal sweep |
| Money, vouchers, loyalty under concurrency | Ready | concurrency tests on the real database engine for coupons, campaigns, loyalty, billing, feedback and two-step codes |
| Authentication and MFA | Ready | throttling, secure cookies (seen on staging), two-step sign-in required for platform users, audited resets |
| Web security | Ready | CSP enforced on every area without violations in a 175-page browser pass; HSTS; CSRF; private uploads; private disk not served; `.env` etc. not reachable |
| Backups and restore | Ready locally; **real host pending** | daily backup, weekly restore check, tested restore (tests and staging), restore-based rollback rehearsed |
| Monitoring | Ready | health page: scheduled tasks, queue, failed jobs, backups, errors of the last 24 hours; redacted logs |
| Deployment | Rehearsed; **real host pending** | cPanel runbook; staging install, upgrade (2 s window), rollback and roll-forward |
| Accessibility and mobile | Ready for Chromium; **real phones pending** | axe WCAG 2.1 AA: 18 pages clean; Pixel 7 walkthrough; EN and SW |
| Performance | Acceptable | portal pages under 0.8 s locally; 5–51 queries per page; assets compressed and cached (145 KB CSS gzip; trimming is a follow-up) |
| Documentation | Ready | runbook, operations guides, EN/SW quick guides (SW pending native review), training plan, checklist, sign-off sheet, release notes |
| Static analysis | Ready | Larastan level 5 in CI, 0 errors (follow-up after Phase 12; ADR-0022 §9) |
| Legal and commercial | **Open** | data protection, promotions, tax, payment gateway, SMS, pricing (B4–B9) |

## Recommended path to the pilot
1. ~~Merge Phase 12 after review (Gate B).~~ Done: PR #16, merge `766772c`.
2. The owner approves and provides the hosting, domain and SMTP. Deploy with the runbook and run the smoke check.
   Restore one real backup on the host.
3. Get legal advice on B4/B5 and publish the privacy notice. Until then, run the pilot with menus, QR codes and
   feedback only (no customer sign-in, offers or loyalty).
4. Have a native speaker review the Swahili.
5. Select 3 restaurants first, then 5. Train them (training.md) and run the checklist (pilot-checklist.md) for
   4–6 weeks.
6. At the end of the pilot, collect a signed acceptance sheet from each owner and decide on pricing from the
   willingness-to-pay answers.
