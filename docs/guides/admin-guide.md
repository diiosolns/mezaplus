# Administrator guide (Phases 01–02)

## Create the first platform administrator
1. On the server: `php artisan mezaplus:create-platform-admin` — enter name, email and a password (≥10 characters
   with letters and numbers; it is typed hidden and never stored in plain text).
   The account is granted the platform **Owner** role (`--role=administrator` or `--role=support` for others).
2. Sign in at `/login`. Your account menu shows **Platform administration**.

## Platform roles
| Role | Can |
|---|---|
| Owner | everything, including editing public contact details and the platform audit log |
| Administrator | view, approve, activate, suspend, archive and create restaurants |
| Support | view restaurants only |

```
php artisan mezaplus:platform:role grant someone@example.com administrator
php artisan mezaplus:platform:role revoke someone@example.com administrator
```
Roles are granted on the server only (no UI yet). The last Owner cannot be revoked. Upgrading from Phase 01: run `php artisan mezaplus:platform:bootstrap-owners` once.
Platform roles give **no** access to a restaurant's workspace.

## Restaurants
- Owners register at `/register`. Their restaurant starts **Pending**: they can sign in, verify their email and
  prepare it (dashboard only), but nothing is public.
- **Platform administration → Restaurants** lists all restaurants (search by name or slug, filter by status).
  Open one to **Approve** (pending → active), **Suspend** (staff are blocked; data is kept), **Activate** again, or
  **Archive** (final; cannot be undone). A reason can be recorded; every change is in the activity log.
- **New restaurant** creates one for an owner: an existing account becomes the owner; a new email gets an account
  and a link to set a password. Choose whether it starts Pending or Active.
- Restaurant slugs are 3–50 lowercase letters, digits and hyphens and cannot be changed later from the UI. Some words
  (`admin`, `app`, `platform`, …) are reserved.

## Change the public phone and support email
- In the browser: **Platform administration → Settings → Public contact details**, edit, **Save**. The website footer,
  contact page and WhatsApp link update immediately, and new contact/demo requests are emailed to the new address.
- Or on the server: `php artisan mezaplus:platform:contact --phone="+255 752 194 092" --email=support@mezaplus.nizybit.pw`
  (`php artisan mezaplus:platform:contact` with no options shows current values).

## Contact and demo requests
Submitted from `/contact` and `/demo`; stored in `contact_inquiries` and emailed to the support address by the
queue (cron `queue:work`, see deployment guide). With `MAIL_MAILER=log` they appear in `storage/logs` instead.

## Users
- Forgotten password: user clicks **Forgot password?** on the sign-in page.
- Profile: `/account/profile` — name, email (re-verification required), phone, password, language, theme.
- Suspending a user (until the Phase 03 UI exists): `php artisan tinker` →
  `App\Models\User::where('email','x@y.z')->first()->forceFill(['status'=>'suspended'])->save();` — the user is
  signed out on their next request and cannot sign in.

## Language and theme
Visitors switch language (EN/SW) and theme (light/dark/system) from the top bar; signed-in users' choices are saved
to their profile.
