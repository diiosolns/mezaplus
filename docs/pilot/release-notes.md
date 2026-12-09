# MezaPlus 1.0 (pilot release) — release notes

Prepared 2026-12-09 for the pilot. Not yet deployed to production; deployment needs the owner's separate approval.

## What MezaPlus does
A digital menu, offer and loyalty platform for restaurants in Tanzania, in English and Swahili, on any phone:
- **Digital menus**: items, sizes, photos, dietary tags and allergens, branch prices, availability and schedules;
  published menus open from a QR code without an app or an account.
- **QR codes** for the restaurant, a branch or a table, printable as PNG, SVG or PDF; changing the menu never needs a
  reprint.
- **Offers and vouchers**: percentage, fixed, free item, buy-one-get-one, happy hour and spending offers with dates,
  branches and limits; staff check and redeem vouchers against a receipt.
- **Customers**: optional sign-in by e-mail code, consent records, visits verified by staff with a receipt.
- **Loyalty**: points or visit stamps, rewards, expiry, a ledger that balances.
- **Reports and feedback**: scans, visitors, vouchers, verified visits and loyalty per day and branch; exports;
  customer feedback with replies and review links (never rewarded).
- **Restaurant teams**: owners, managers, branch managers, cashiers, marketing and custom roles, by branch.
- **Platform**: restaurant approval, plans and manual payments, announcements, support tickets, audit log, health.

## New in this release (Phase 12)
- Two-step sign-in with an authenticator app (optional for restaurant staff, required for the MezaPlus team), with
  recovery codes and audited resets.
- Nightly database and image backups with a weekly restore check, shown on the health page.
- Personal data masked in log files; errors of the last 24 hours on the health page.
- A strict Content-Security-Policy on every page, accessibility fixes (WCAG 2.1 AA checks on key pages), compressed
  and cached assets.
- Deployment runbook for cPanel, operations guides, quick guides in English and Swahili, pilot kit.

## Not included
Table ordering, kitchen display, mobile money or card payments (subscriptions are paid manually), reservations,
POS or inventory, WhatsApp marketing, SMS sign-in (no provider chosen), a staff mobile app, a marketplace.

## Known limitations
See docs/pilot/blockers.md: hosting, SMTP, domain, data-protection and promotion rules need the owner's action; the
Swahili texts await native-speaker review; only Chromium was tested; proposed prices are not validated.
