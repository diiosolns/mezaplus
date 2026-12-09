# Blockers and open decisions before and during the pilot

Status on 2026-12-09. Nothing here is certified or resolved by the Phase 12 work unless the "Evidence" column says so.
The owner decides each item; record the decision and date in this table.

| # | Item | Why it matters | What is ready | Owner action needed | Blocks pilot? |
|---|---|---|---|---|---|
| B1 | **Hosting** — the real cPanel account | Every SRS §13 check must pass on the actual host | Runbook (docs/deployment.md) rehearsed on Apache + PHP-FPM + HTTPS with MariaDB 10.11 | Provide the account; confirm PHP 8.3/8.4, extensions, MySQL 8/MariaDB 10.6+, `mysqldump`, cron every minute, AutoSSL, symlinked document root allowed; approve the deployment separately | **Yes** |
| B2 | **SMTP** | Staff invitations, password resets and customer e-mail sign-in codes | Mail is queued/sent through Laravel; tested with the log mailer only | Provide an SMTP account (or the host's relay) and a sender address on the domain | **Yes** |
| B3 | **Domain and HTTPS** | QR codes print `APP_URL` permanently | — | Choose and register the final domain; SRS §16: name and trademark availability not checked | **Yes** (before printing QR codes) |
| B4 | **Data protection (Tanzania PDPA 2022)** | Customer contacts, visitor cookie, retention, cross-border hosting, possible registration as a data controller/processor | Minimisation, consent records, export/erasure, retention jobs, log redaction (docs/operations/retention.md) | Legal review, privacy notice text (EN/SW), decision on registration with the Personal Data Protection Commission, audit-log retention period | **Yes** for collecting customer contacts; anonymous menus could start without |
| B5 | **Promotional offers and competitions** | Offers, vouchers and loyalty rewards may fall under consumer-protection or gaming rules | Offers are discounts and rewards for purchases; no draws or chance; no reward for reviews | Legal confirmation that the offer types used in the pilot need no licence | Yes for campaigns; menus and feedback could start without |
| B6 | **Tax (VAT/TRA) and invoices** | Subscription invoices | `BILLING_TAX_RATE=0`; invoice wording neutral | Registration status, rate, wording; EFD/receipt obligations | No for a free pilot; yes before charging |
| B7 | **Payment gateway** | Automated subscription payments | Manual payment notices and confirmation (ADR-0014); Snippe proposed, not integrated | Choose provider; sandbox integration as a separate approved change; **no live charges without approval** | No (pilot uses manual or free) |
| B8 | **SMS provider** | Phone sign-in for customers | Adapter with no provider (`CUSTOMER_SMS_DRIVER=none`) | Choose provider and budget | No (e-mail sign-in works with B2) |
| B9 | **Pricing** | Plans are SRS proposals (TZS 20,000/50,000/100,000) | Editable on **Plans** | Decide pilot pricing (free trial period recommended) and confirm after the pilot | No |
| B10 | **Swahili review** | Guides and ~all UI strings were translated by the development agent | `lang/sw.json` complete per test; guides marked pending review | A native speaker reviews the UI and the `.sw.md` guides | No, but strongly recommended before training |
| B11 | **Static analysis (Larastan)** | Approved decision 1 | Not installed: Composer cannot download from GitHub in the development environment | Allow the download in the environment, or approve a CI-only follow-up | No |
| B12 | **Real-device testing** | Only Chromium (desktop and Pixel 7 emulation) was tested | axe WCAG 2.1 AA on 18 pages, browser walkthrough of 175 pages | Test on 2–3 real Android phones and one iPhone (Safari) at the first pilot site | No |
| B13 | **Backups off-site** | Same-server backups do not survive losing the account | Daily backup, weekly restore check, monthly manual download procedure | Name who downloads monthly and where copies are stored | No |
| B14 | **Pilot restaurants and sign-off** | SRS §15 acceptance needs real owners | Checklist and sign-off sheet (this folder) | Select 3–5 restaurants; real owners sign | **Yes** for "pilot accepted" |
