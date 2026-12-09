# Project status

| Phase | Title | Branch | Status |
|---|---|---|---|
| 01 | Application foundation | `phase/01-foundation` | **Merged** — PR [#1](https://github.com/diiosolns/mezaplus/pull/1), merge `7c41166` |
| 02 | Multi-tenancy and onboarding | `phase/02-tenancy` | **Merged** — PR [#2](https://github.com/diiosolns/mezaplus/pull/2), merge `ea5a236` |
| 03 | Access: employees, roles, branches | `phase/03-access` | **Merged** — PR [#3](https://github.com/diiosolns/mezaplus/pull/3), merge `20de7dc` |
| 04 | Billing: plans, subscriptions, invoices, limits | `phase/04-billing` | **Merged** — PR [#4](https://github.com/diiosolns/mezaplus/pull/4), merge `acf2219` |
| 05 | Restaurant profiles, branding, branches and tables | `phase/05-restaurant-setup` | **Merged** — PR [#5](https://github.com/diiosolns/mezaplus/pull/5), merge `28d12e2` |
| 06 | Digital menu management | `phase/06-digital-menu` | **Merged** — PR [#6](https://github.com/diiosolns/mezaplus/pull/6), merge `a70327d` |
| 07 | Dynamic QR codes and mobile customer portal | `phase/07-qr-portal` | **Merged** — PR [#7](https://github.com/diiosolns/mezaplus/pull/7), merge `0a04eb4` |
| 08 | Promotional campaigns, coupons and redemption | `phase/08-campaigns` | **Merged** — PR [#8](https://github.com/diiosolns/mezaplus/pull/8), merge `f016b73` |
| 09 | Customer identity, verification and verified visits | `phase/09-customers` | **Merged** — PR [#10](https://github.com/diiosolns/mezaplus/pull/10), merge `86dca48` |
| 10 | Points, visit stamps and rewards | `phase/10-loyalty` | **Merged** — PR [#12](https://github.com/diiosolns/mezaplus/pull/12), merge `6ed61cf` |
| 11 | Analytics, feedback and platform operations | `phase/11-analytics` | **Merged** — PR [#13](https://github.com/diiosolns/mezaplus/pull/13), merge `2ab348e` |
| 12 | QA, security, deployment, pilot readiness | `phase/12-qa-pilot` | **Merged** — PR [#16](https://github.com/diiosolns/mezaplus/pull/16), merge `766772c` |

Latest merge: `main` @ `2ab348e` (Phase 11, PR #13, merged 2026-12-08 with CI green on MySQL 8.0 and MariaDB 10.11).
Since then `main` @ `50a6bd0` also holds PR #14 (Phase 11 status) and PR #15 (QR export test fix).
Phase 12, the last phase of the SRS plan, merged on 2026-12-09: `main` @ `766772c` (PR #16, CI green on MySQL 8.0
and MariaDB 10.11). A follow-up adds Larastan (decision 1) and records the owner's approvals; see CHANGELOG.md.
The MVP is complete in code. Not deployed to production; the pilot has not started (docs/pilot/readiness-report.md).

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
- Recorded for Phase 06 (approved 2026-12-07): ADR-0016 — the 14 digital menu decisions (restaurant item library,
  two-level categories, base language plus optional translation, JSON translations for short names, TZS prices with
  branch and size overrides, availability chain, menus without branches offered everywhere, schedules in the
  restaurant timezone, draft/published/archived without versioning, all-branch scope for shared menu changes,
  `menu_items.limit` on non-archived items, 4 photos per item, global allergens and per-restaurant dietary tags, no
  ordering).
- Recorded for Phase 07 (approved 2026-12-07): ADR-0017 — the 22 QR and portal decisions (chillerlan/php-qrcode,
  own PDF writer with decode tests, permanent 20-character random tokens, restaurant/branch/table types only,
  deactivate instead of delete with the `qr_codes.limit` on active codes, destination checks in service and database,
  identical 404 for unknown or inactive codes and 503 when restricted, slug and public-id addresses, a session-less
  portal, an HMAC visitor cookie without IP or user agent and no cookie under DNT/GPC, scan vs visit, rate limits,
  PNG/SVG/PDF exports with logo and bilingual caption, public image thumbnails, `/q` not indexed, 90-day visitor
  retention, no Livewire on the portal, offers in Phase 08, `table_id` on scans, no staff check-in).
- Recorded for Phase 08 (approved 2026-12-08): ADR-0018 — the 19 campaign and voucher decisions (reward and occasion
  types with identity-based offers disabled until Phase 09, allowlisted rules, lifecycle with settings locked after
  the first voucher, `campaigns.limit` on scheduled/active/paused campaigns, anonymous claims limited by the quota,
  hashed and encrypted 10-character codes, private voucher links, signed claim tokens with an Origin check, validate
  vs redeem with server-computed discounts and idempotency, one non-stackable voucher per receipt, reversal by
  managers within 7 days, expiry by job and on every use, restricted plans still redeem issued vouchers, all-branch
  scope for campaign management, no rewards for reviews, offer QR codes, banners, engagement events, schema
  deviations).
- Housekeeping: delete the merged remote branches `phase/01-foundation`, `phase/02-tenancy`, `phase/03-access`, `phase/04-billing`, `phase/05-restaurant-setup`, `phase/06-digital-menu`, `phase/07-qr-portal`, `phase/08-campaigns`, `phase/09-customers`, `phase/10-loyalty` and `phase/11-analytics` (and the docs branches `docs/phase-08-merged` and, once merged, `docs/phase-11-merged`)
  in the GitHub UI (the session's GitHub proxy refuses branch deletion).
- Open: final pricing (the seeded TZS 20,000 / 50,000 / 100,000 monthly prices are SRS proposals, not validated).
- Open: VAT/TRA — `BILLING_TAX_RATE` is 0; registration status, rate and invoice wording need the owner's
  confirmation.
- Open: payment gateway — Snippe proposed; integrate against its sandbox first; any live charge needs separate
  approval. Until then payments are recorded manually.
- Open: data protection — a compliance check against the Tanzania Personal Data Protection Act 2022 (visitor
  cookie, privacy note, retention) before launch (ADR-0017 §18).
- Recorded for Phase 09 (approved 2026-12-08): ADR-0019 — the 17 customer decisions (email codes only with a real
  mailer, SMS adapter with no provider, 6-digit codes and throttles, generic answers, password-less accounts,
  per-restaurant sessions, encrypted contacts with blind indexes, versioned consent, export/erasure/24-month
  retention, restricting FKs, masked staff views, `visits.record` and receipt-based visits, per-customer limits,
  welcome/returning/birthday/exclusive offers, `notification_logs` only, all plans).
- Recorded for Phase 10 (approved 2026-12-08): ADR-0020 — the 20 loyalty decisions (one live programme, plan
  features per type, verified members only, earning only from verified visits in the visit transaction, integer
  rounding and minimum spend, welcome/birthday bonuses, lots with earliest-expiry-first allocation, expiry of unused
  units once, visit reversal refused when spent, claims deduct at once with hashed/encrypted vouchers, refunds to the
  original lots or a new 30-day lot, redemption reversal within 7 days, reward types, audited adjustments,
  paused/archived rules, programme branches, loyalty QR and members-only offers, privacy export/forfeit,
  report-only reconciliation, no transfers).
- Recorded for Phase 11 (approved 2026-12-08): ADR-0021 — the 22 analytics, feedback and operations decisions
  (metric catalogue with definitions, live unique visitors up to 90 days and visitor-days beyond, repeat = 2+
  verified visits, local-day aggregation rebuilt in one transaction by hourly/daily jobs and `analytics:rebuild`,
  "verified purchase value" and "discounts given" instead of revenue, Starter 90 days without export and
  `analytics.advanced` for more, branch-scoped figures, own CSV/XLSX/PDF writers with formula protection, queued
  private exports kept 24 hours, safe anonymous or signed-in feedback, moderation and consented reply e-mails,
  https review links shown to everyone, feedback QR, six platform permissions, platform dashboard without customer
  data, announcements, text-only support with audited access, audit log screens, job heartbeat and failed jobs,
  EN/SW e-mail templates, staff activity, retention, screens).
- Recorded for Phase 12 (approved 2026-12-08): ADR-0022 — the 8 QA and operations decisions (Larastan in CI,
  TOTP two-step sign-in required for platform users, daily backups with weekly restore checks and monthly off-site
  download, redacted 14-day logs, CSP enforced after a clean browser pass, local production-mode staging now and real
  cPanel staging at deployment, Swahili guides pending native review, SRS job-name differences recorded). Decision 1
  (Larastan level 5 in CI) was added in a follow-up after the merge (ADR-0022 §9).
- Backups and their monitoring: delivered in Phase 12 (was open from ADR-0021 §18).
- Approved 2026-12-09: the traceability exceptions (privacy compliance not certified without legal advice; real
  iPhone/Android testing at the first pilot site).
- Open: pilot blockers in docs/pilot/blockers.md (hosting, SMTP, domain, legal, tax, gateway, SMS, pricing, Swahili
  review, real devices, off-site backups, pilot restaurants); B11 (Larastan) is resolved. Production deployment and
  any live charges or messages need separate approval.
- Open: loyalty honesty at the till depends on staff checking the receipt, as for visits (ADR-0020 Consequences).
- Open: fraud at the till still depends on staff checking receipts (ADR-0018 Consequences); "one voucher per person"
  holds for verified-only offers (Phase 09), not for offers open to anyone.
- Open: SMS provider — none integrated; phone sign-in stays off until the owner approves a provider and its cost
  (ADR-0019 §1). Production needs working SMTP for email sign-in.
- Open: production hosting — confirm PHP 8.3+/MySQL 8 or MariaDB 10.6+ on the cPanel account.
