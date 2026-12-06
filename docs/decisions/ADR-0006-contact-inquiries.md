# ADR-0006: Store marketing contact and demo inquiries

**Status:** Accepted — SRS addition confirmed by the owner (Phase 02 decision 11, 2026-12-06).

## Context
SRS §11 requires contact and demo pages; it does not define where requests go. Email-only delivery loses requests
if mail fails, and the build must not send live messages without approval.

## Decision
Add `contact_inquiries` (type contact/demo, name, email, phone, business name, message, locale, status). Submissions
go through `ContactInquiryService` in a transaction and fire `ContactInquirySubmitted` after commit; a queued
listener emails the current support address from platform settings. Default `MAIL_MAILER=log` sends nothing.
Spam controls: honeypot, 5 submissions per IP per hour. No IP address or user agent stored.

## Consequences
A platform inbox UI for inquiries is pending (Phase 03 platform operations); until then they arrive by email and
are queryable in the database. Retention policy to be defined with the privacy work (SRS §12).
