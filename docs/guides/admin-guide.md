# Administrator guide (Phase 01)

## Create the first platform administrator
1. On the server: `php artisan mezaplus:create-platform-admin` — enter name, email and a password (≥10 characters
   with letters and numbers; it is typed hidden and never stored in plain text).
2. Add the email to `MEZAPLUS_PLATFORM_OWNER_EMAILS` in `.env` (comma-separate several), then run
   `php artisan config:cache` (or `config:clear` if config is not cached).
3. Sign in at `/login`. Your account menu shows **Platform administration**.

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
