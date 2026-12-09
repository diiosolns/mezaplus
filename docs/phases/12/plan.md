# Phase 12 plan: QA, deployment and pilot readiness

- **Base:** `main` @ `50a6bd0` (Phase 11 merged, PR #13; status recorded by PR #14; QR test fix PR #15).
- **Branch:** `phase/12-qa-pilot`.
- **SRS:** §12 security and operations, §13 deployment and jobs, §14 acceptance testing, §15 pilot, §16 open decisions.
- **Scope rule:** fix gaps inside the MVP only; no ordering, POS, inventory, payments or reservations.

## Work items
1. Review the SRS against the code and the traceability matrix; list gaps.
2. Close the §12 gaps: optional owner MFA, backups with restore tests, error monitoring with redaction, a
   Content-Security-Policy, trusted proxies, no overlapping queue workers.
3. Regression: full suite, concurrency tests on the real engine, a cross-tenant sweep of every record route,
   tenant isolation in controllers, Livewire, jobs, cache, exports, media and route binding.
4. Migrations: fresh install and idempotent seed, upgrades from older phases, rollback, on disposable databases.
5. Front end: build, browser walkthrough with the policy enforced, accessibility (axe), page weight and query counts.
6. Audits: `composer audit`, `npm audit`, Pint, static analysis (Larastan, decision 1).
7. Production-mode staging rehearsal (decision 6): install, upgrade, smoke, scheduler and worker, backup and restore
   check, rollback, roll-forward.
8. Documents: cPanel runbook, operations (backups, monitoring, retention, incidents), EN/SW guides, training, pilot
   checklist, acceptance sign-off sheet, release notes, readiness report, blockers; ADR-0022; contract documents.

## Owner decisions (approved 2026-12-08, "approved all")
| # | Decision |
|---|---|
| 1 | Larastan as a dev dependency in CI at level 5, fix everything, no baseline |
| 2 | TOTP two-step sign-in with 10 recovery codes; optional for restaurant staff; required for platform users (enrol at next sign-in); audited admin reset |
| 3 | Daily database dump (mysqldump, PHP fallback) plus media archive in private storage, kept 14 days, shown on the health page, weekly restore check; off-site = host backups + monthly manual download; `APP_KEY` stored separately |
| 4 | Daily logs kept 14 days with redaction; error count on the health page; no external service |
| 5 | CSP enforced on the portal and marketing pages; staff pages report-only first, enforced if clean in the browser |
| 6 | Local production-mode rehearsal now; real cPanel staging at the separately approved deployment |
| 7 | Swahili guides written by the development agent, marked "pending native-speaker review" |
| 8 | Keep existing job names; record the SRS name differences in ADR-0022 |

## Blockers known at the start
SMS provider, payment gateway, legal verification (PDPA 2022, promotions, tax), hosting account, domain, SMTP, real
pilot restaurants. Tracked in docs/pilot/blockers.md; none is resolved by code.
