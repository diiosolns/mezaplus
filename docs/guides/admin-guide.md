# Administrator guide (Phases 01–03)

## Create the first platform administrator
1. On the server: `php artisan mezaplus:create-platform-admin` — enter name, email and a password (≥10 characters
   with letters and numbers; it is typed hidden and never stored in plain text).
   The account is granted the platform **Owner** role (`--role=administrator` or `--role=support` for others).
2. Sign in at `/login`. Your account menu shows **Platform administration**.

## Platform roles
| Role | Can |
|---|---|
| Owner | everything, including public contact details, the audit log and granting platform roles |
| Administrator | view, approve, activate, suspend, archive and create restaurants; view, suspend and reactivate user accounts |
| Support | view restaurants and user accounts only |

```
php artisan mezaplus:platform:role grant someone@example.com administrator
php artisan mezaplus:platform:role revoke someone@example.com administrator
```
Platform Owners can also grant and revoke roles in **Platform administration → Users → (user) → Platform roles**.
The last Owner cannot be revoked. Upgrading from Phase 01: run `php artisan mezaplus:platform:bootstrap-owners` once.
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

## Users (platform)
- **Platform administration → Users** lists every account (search by name, email or phone; "Platform staff only"
  filter). Open one to see its restaurant memberships, platform roles and recent account activity.
- **Suspend account** (Owner/Administrator; a reason is required): the user is signed out on their next request and
  cannot sign in anywhere. **Reactivate account** restores access. Nobody can suspend their own account or a
  platform Owner's.
- Restaurant access (roles, branches, deactivation) is managed by each restaurant, not from this screen.
- Forgotten password: user clicks **Forgot password?** on the sign-in page.
- Profile: `/account/profile` — name, email (re-verification required), phone, password, language, theme.

## Restaurant staff (for restaurant owners and managers)
Open your workspace (`/app/{your-slug}`) → **Employees**.

**Add someone**
1. **Add employee**. Enter the email, optional name, job title, phone and employee number.
2. Choose **Roles** (what they can do) and **Branch access** (where): *All branches, including future ones* or
   *Only selected branches*. With no branch selected they cannot act in any branch.
3. Choose how:
   - **Send an invitation** — they get an email link valid for 7 days (`TENANCY_INVITATION_TTL_DAYS`). A person
     without an account creates one from the link (the email is fixed and confirmed by the link); someone who
     already uses MezaPlus (for example at another restaurant) signs in with that email and clicks **Accept**.
     The link works once, only for that email.
   - **Add directly** — an existing MezaPlus account joins at once and is notified; a new email gets an account and
     a link to set a password.
4. Open invitations are listed under **Invitations**: **Re-send** (issues a new link; the old one stops working;
   at most 5 sends, one per minute) or **Revoke**.

**What you can give.** You can only give roles whose permissions you have yourself and only branches you have
access to. Billing (`subscription.manage`) belongs to the owner alone. You cannot change your own access, the owner's
access, or the access of someone with more permissions or branches than you.

**Change or remove access.** Open an employee → **Access** (roles and branches) or **Employee details** → save.
**Deactivate employee** revokes access immediately (on their next click); their history is kept and
**Reactivate employee** restores it. Every change is recorded under **Recent access changes**.

**Roles.** **Roles** lists the system roles (read-only; **Clone** to customise) and your custom roles. **New role**:
name, description and permissions (only those you hold). A role in use cannot be deleted.

**Branches.** **Branches** lists branches (members limited to some branches see only theirs). **New branch**: name,
short name (used in addresses), address, phone. You can deactivate a branch, make another branch primary, or delete
a non-primary branch with no staff assigned. Opening hours, tables and photos come in a later release.

**Transfer ownership (owner only).** Open the future owner's page (an active member with a verified email) →
**Transfer ownership**, type the restaurant address (slug) and your password. They become the owner, with billing;
you become a Manager. Only the new owner can transfer it back. There is always exactly one owner, who cannot be
deactivated.

## Language and theme
Visitors switch language (EN/SW) and theme (light/dark/system) from the top bar; signed-in users' choices are saved
to their profile.
