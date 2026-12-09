# Administrator guide (Phases 01–12)

Short task guides in English and Swahili: [restaurant staff](restaurant-quick-guide.en.md) ·
[wafanyakazi wa mgahawa](restaurant-quick-guide.sw.md) · [platform administrators](platform-quick-guide.en.md) ·
[wasimamizi wa jukwaa](platform-quick-guide.sw.md). Operations: [backups](../operations/backups.md),
[monitoring](../operations/monitoring.md), [retention](../operations/retention.md),
[incidents](../operations/incident-response.md).

## Create the first platform administrator
1. On the server: `php artisan mezaplus:create-platform-admin` — enter name, email and a password (≥10 characters
   with letters and numbers; it is typed hidden and never stored in plain text).
   The account is granted the platform **Owner** role (`--role=administrator` or `--role=support` for others).
2. Sign in at `/login`. Your account menu shows **Platform administration**.

## Platform roles
| Role | Can |
|---|---|
| Owner | everything, including public contact details, plans, the audit log and granting platform roles |
| Administrator | view, approve, activate, suspend, archive and create restaurants; view, suspend and reactivate user accounts; subscriptions, invoices and payments (confirm, reject, record, void, change plan, extend) |
| Support | view restaurants, user accounts, plans, subscriptions, invoices and payments only |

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

## Plans and billing (platform)
Billing is **manual**: MezaPlus never charges a card or mobile wallet. Restaurants pay by bank or mobile money using
the instructions you publish, then tell you; you confirm the payment against your statement. There is no payment
gateway yet (Snippe is proposed; sandbox first, live charges only after separate approval).

**Plans** (**Platform administration → Plans**, Owner edits, others view). Starter, Business and Premium are
seeded with the SRS proposed prices (TZS 20,000 / 50,000 / 100,000 a month) — confirm them before launch.
**New plan** or **Edit**: name, code (fixed once a restaurant uses the plan), description, display order, trial days,
public (shown on `/pricing` and `/register`) and active, monthly price, and **Features and limits**: switch features on
or off; for limits leave the value empty for unlimited, 0 means none. **Save plan**. Price changes apply to new
invoices; lowering a limit never deletes anything — restaurants over it just cannot add more.

**Payment instructions** (**Settings → Payment instructions**): the text restaurants see under **How to pay**
(account names, numbers, what to write as the reference). Keep account numbers accurate; they are shown to every
restaurant.

**Subscriptions** (**Platform administration → Subscriptions**): filter by status or plan, open one to see the
period, invoices and history. Administrators can **Change plan now (no invoice)**, **Extend by days (no invoice)**
(for goodwill or offline arrangements) and **Open or issue the renewal invoice**. Each action is in the activity log.

**Invoices** (**Invoices**): search by number or restaurant. Open one to **Record a payment** you have already
received (method, reference, amount, date paid) or **Cancel invoice** (void) if it was issued by mistake.
When the balance reaches zero the invoice is paid and the restaurant's access is restored or extended at once.

**Payments** (**Payments**): restaurant payment notices wait as *Pending*. Check your bank or mobile-money
statement, then **Confirm** or **Reject** (with a reason the restaurant sees). A reference can be used only once per
method; a second notice with the same reference is refused.

**Statuses.** *Trial* (14 days from registration) → *Active* (paid period) → *Grace* (7 days after the period
ends; everything works, with a warning) → *Restricted* (unpaid after grace: the workspace shows only the dashboard,
subscription, invoices and the employee/branch lists so the owner can pay or reduce usage; the public menu is hidden
from Phase 07). Paying the open invoice restores access immediately.

**Upgrading an installation** (once): `php artisan mezaplus:billing:backfill --dry-run`, then without `--dry-run`;
existing restaurants get a trial on the default plan (`--plan=starter` to choose). The scheduler must run
(`* * * * * php artisan schedule:run`): statuses are recorded hourly and reminders sent daily at 08:00.
`php artisan mezaplus:billing:process [--reminders]` runs the same work by hand.

## Subscription and invoices (for restaurant owners)
Open your workspace → **Subscription**. Only the owner (and custom roles given the subscription view permission) sees it;
only the owner can change it.
- The page shows your plan, status, when the trial or period ends, **Usage** against your plan's limits
  (employees include open invitations; you are not counted) and your invoices.
- **Pay:** open an invoice (or **Renew now** / **Pay in advance**), follow **How to pay**, then fill in
  **I have paid** — amount, method, the payment reference from your receipt, date — and **Send payment details**.
  MezaPlus confirms it, usually within one working day; you get access as soon as it is confirmed.
- **Change plan:** choose a plan → **Change**. A higher plan creates an invoice for the difference for the rest of
  the period (minus what you already paid) and switches when it is paid. A lower plan starts at the end of the
  current period; until then you keep the current plan (**Keep this plan** cancels the scheduled change). If you use
  more than the lower plan allows, nothing is deleted, but you cannot add more until you are under the limit.
- **Cancel subscription:** type your restaurant address to confirm. You keep access until the period ends, then
  the workspace is restricted. **Keep my subscription** undoes it before then.
- Reminders are emailed 7, 3 and 1 day before the period ends. If access is restricted, a banner explains why and
  everything else is kept; pay the open invoice to continue.

## Set up your restaurant (for restaurant owners and managers)
Open your workspace → **Restaurant setup**. It lists what customers will need before your menu can be published
(Phase 07 adds QR codes). Items marked as required must be done; the others are recommended.
Owners and managers see Restaurant setup, Settings and Branding. Other staff do not.

- **Settings → Restaurant profile:** the name customers see, a short description (up to 1,000 characters), phone,
  email, website (must start with `https://`) and the **timezone**. Opening hours are read in this timezone, so set it
  first if your restaurant is not in East Africa.
- **Settings → Social links:** paste the full `https://` link of your page on Facebook, Instagram, TikTok, X,
  YouTube or WhatsApp (`https://wa.me/255…`). Links to other websites are refused. Leave a box empty to remove it.
- **Branding → Logo and cover image:** JPEG, PNG or WebP up to 5 MB. Logo at least 128 × 128 pixels (square works
  best); cover at least 800 × 300 (wide). SVG and GIF are not accepted. MezaPlus shrinks large pictures and removes
  hidden photo information (such as GPS location) before saving. Add a short description for blind customers.
  Uploading a new image replaces the old one; **Remove image** deletes it.
- **Branding → Colours and style:** choose the main colour and theme (automatic, light or dark); the preview on the
  right updates as you go and text colour is picked automatically for readability. On plans with **advanced
  branding** (Business and Premium) you can also choose an accent colour, the menu layout (list, photo grid or
  compact) and a font. Nothing changes for customers until you press **Save branding**; **Undo changes** goes back to
  the saved version. If you move to a plan without advanced branding, your choices are kept and come back if you
  upgrade again; meanwhile customers see the standard layout and font.
- **Branches → Edit:** address, branch phone and, optionally, the map location (latitude and longitude, both or
  neither, e.g. `-6.8160837` and `39.2803583`; copy them from any map app). An **Open in maps** link checks them.
- **Branches → Hours:** switch each day on or off and give up to three opening periods a day (for example 07:00–15:00
  and 17:30–22:30). A closing time earlier than the opening time means the branch closes after midnight (18:00–02:00).
  Periods may not overlap, including with the night before. Equal opening and closing times mean open 24 hours.
  **Special hours** override one date: closed all day (a holiday) or different times; they also cancel the previous
  night's late opening into that day. The box at the top shows whether the branch is open right now.
- **Branches → Tables:** add a table with its number (up to 20 characters, such as `12`, `T4` or `Patio-3`), an
  optional name and seats, or **Add several tables** at once (for example prefix `T`, 1 to 20). Numbers must be
  unique in the branch (`t1` and `T1` count as the same). Set a table **Inactive** to stop using it without losing
  it; delete it if it was a mistake. A branch that still has tables cannot be deleted. Staff limited to some branches
  only see and manage those branches' hours and tables. Tables do not count against your plan.

## Build your menu (for restaurant owners and managers)
Open **Menus**. Your restaurant starts with one draft menu called *Main menu*. Customers see only **published**
menus, through your QR codes or at `/r/your-restaurant`. **Preview** shows staff what customers will see, drafts
included.

- **Menu items** is your item library. Add each dish or drink once (name, price in TZS such as `15,000`, optional
  description up to 1,000 characters, preparation time, photos, sizes, add-ons, dietary tags and allergens) and place
  it in as many categories and menus as you like; a change shows everywhere. Up to 4 photos (JPEG, PNG or WebP, at
  least 400 × 300); the first or the starred one is the main photo. **Sizes** (for example Small/Large) each have
  their own price, and the item then shows "from" the lowest price. **Hidden** takes an item off the menu for a
  while; **Archive** retires it and frees a place in your plan's item limit. **Duplicate** copies an item as a hidden
  draft.
- **Swahili/English:** type the name in your restaurant's language; the other language is optional (customers see
  your text if it is missing).
- **Menus → Open:** add categories and subcategories (two levels), drag them or use the arrows to reorder, give a
  category an image, switch it off to hide it with its items. Add items to a category from the library and reorder
  them. **Branches** limits a menu to some branches (none ticked = every branch). **Schedule** limits it to times of
  day, in the restaurant timezone (for example a breakfast menu 06:00–11:00; 22:00–02:00 runs past midnight).
- **Add-ons** (modifier groups) such as "Extra toppings" list options with an extra price. Minimum and maximum
  choices are shown to customers as information; there is no ordering.
- **Dietary tags:** vegetarian, vegan, halal, gluten-free and spicy are built in; you can add your own. Allergens are
  the 14 major allergens.
- **Publish:** MezaPlus checks the menu first: your restaurant setup items marked as required, at least one category
  with an active item, and an active subscription. It warns about missing translations without blocking. A published
  menu changes as soon as you save; **Unpublish** returns it to draft, **Archive** retires it, **Restore** brings it
  back as a draft. Only drafts and archived menus can be deleted, never your last menu; items are kept.
- **Availability:** set a different price at a branch, or mark an item or a size **sold out** there. Staff limited
  to some branches can change only their branches' prices and availability; everything else needs a manager with
  all branches.

## QR codes and your customer menu (for restaurant owners, managers and marketing staff)
Open **QR codes**. A QR code opens your published menu on the customer's phone, in English or Swahili, without an
app or an account. The code never changes when you edit menus, prices or opening hours, so you print it once.

- **Before printing:** check that your menu is published, and ask your platform administrator to confirm the site runs
  on its final web address (the address inside the code cannot be changed after printing).
- **New QR code:** choose what it opens. **Whole restaurant** (shop window, flyers), **Branch** (that branch's prices
  and availability) or **Table** (records which table was scanned) or **Offer** (opens one of your offers while it runs, otherwise your menu).
  Loyalty and feedback codes come later.
  Pick a colour (dark enough to scan; light colours are refused), an optional printed label up to 40 characters, the
  logo in the middle, and the caption "Scan for the menu / Changanua kuona menyu". The preview updates as you type.
- **Codes for every table:** creates a code for each active table of a branch that has none, then **Print sheet**
  downloads an A4 PDF with six codes per page, ready to cut.
- **Download:** a PDF card (A6 for table stands, A5 for walls), a PNG (512, 1024 or 2048 pixels) or an SVG for a
  designer. Print at full size, on white paper, without stretching; test-scan one copy before printing many.
- **Deactivate** stops a code: customers who scan it see a "not available" page. **Activate** brings it back. Codes
  are never deleted, and tables or branches with codes cannot be deleted (set them inactive instead). Only active
  codes count against your plan's QR code limit.
- **Scans (30 days)** shows how often each code was scanned. A scan shows interest, not a sale. MezaPlus counts
  visits without asking customers to sign in and without storing their IP address; browsers that ask not to be
  tracked are counted only as anonymous scans.
- **What customers see:** your branding, the branch's prices and sold-out items, search, categories, featured items,
  sizes, add-ons, dietary tags and allergens, and today's opening hours. Drafts, hidden and archived items never
  appear. If your subscription is restricted, customers see "menu temporarily unavailable" until it is renewed.
- Staff limited to some branches see and manage only their branches' codes; whole-restaurant codes need a member
  with all branches.

## Offers and vouchers (for restaurant owners, managers, marketing staff and cashiers)
Open **Campaigns** to create offers that customers claim on their phone, and **Vouchers** to check and redeem them at
the till. Customers do not need an account: they open your menu or scan an offer QR code, tap **Get my voucher** and
show the code (`XXXXX-XXXXX`) when they pay.

- **New campaign:** give it a title customers see (e.g. "20% off lunch") and an internal name; choose the **kind of
  offer** — *Standard*, *Happy hour* (only on the days and hours you add) or *Spend and save* (needs a minimum spend) —
  and the **reward**: a percentage (with an optional largest discount), an amount off, a free item, or buy one get
  one free. Optionally limit it to some items or categories, set a minimum spend or a minimum number of items, choose
  the branches, the dates (times are in your restaurant's timezone) and how many vouchers are available. Then **Save
  draft**.
- **Publish** checks the offer and shows what is missing. An offer with a start in the future is *Scheduled* and
  starts on its own; otherwise it is *Active* at once. Your plan limits how many campaigns can be scheduled, active or
  paused at the same time; drafts and ended campaigns do not count. Offers welcome customers back: **offers may not
  ask for reviews or ratings** — the builder refuses that wording.
- **Pause** stops new vouchers; **Resume** continues. **End now** finishes the offer for good. Vouchers already
  claimed stay valid until they expire (the time you chose under *Voucher valid for*, never after the offer ends).
  **Archive** hides a draft or ended campaign from the list.
- **After the first voucher** the reward, conditions, branches, items, times and validity are fixed so customers get
  what they were promised. You can still change the texts, move the end date and raise the number of vouchers.
- **Banner and sharing:** upload an optional banner (at least 800 × 300). The campaign page shows the public link and
  the offer QR codes; **New QR code** creates one (choose *Offer*).
- **Who can claim it?** *Anyone* offers need no account: a phone gets its own voucher back if it asks again, but
  another phone can claim another one, so the number of vouchers is the real limit. Choose *Verified customers* to
  ask customers to sign in first; then **Vouchers per customer** really limits each person on every phone (setting it
  switches the offer to verified customers). *Welcome* (new customers, first 30 days, once), *Returning customer*
  (after a visit you recorded), *Birthday* (a week either side, once a year) and *Exclusive* offers are only shown to
  signed-in customers who allow personal offers. Loyalty offers come in a later update.

**At the till (Vouchers screen):**
1. Choose your branch, type the customer's code and press **Check**. Waiters can check a voucher; only cashiers,
   branch managers, managers and owners can redeem.
2. If it can be used, **check the receipt first**, then enter the receipt number and the purchase amount before the
   discount. For offers on items, enter how many of each qualifying item are on the receipt. MezaPlus calculates the
   discount and shows what the customer pays. A voucher works once; a receipt can carry only one voucher unless the
   offer allows combining.
3. Pressing **Redeem** twice by accident does not apply the discount twice.
4. **Reverse** (managers and owners, within 7 days, with a reason) undoes a redemption made by mistake. The voucher is
   then cancelled and cannot be used again. Every redemption and reversal is recorded with the staff member's name.

The list shows only the last four characters of each code; the full code stays on the customer's phone. If your
subscription is restricted, offers disappear and nobody can claim new vouchers, but vouchers already given out can
still be checked and redeemed.

## Customers and visits (for restaurant owners, managers, branch managers and cashiers)
Customers can create an account on your restaurant page (**My account**, the person icon at the top). They type their
email address, receive a 6-digit code and type it in; there is no password. They must accept the privacy notice;
personal offers are optional and they can turn them off at any time. Browsing the menu and offers for *Anyone* never
need an account. Your customers are yours only: the same person at another restaurant is a separate customer.

- **Before you announce accounts:** sign-in codes are sent by email, so the platform must have working email (SMTP).
  Sign-in by SMS is not available yet: no SMS provider has been approved. If no sign-in method is available, the page
  says so and offers for verified customers cannot be claimed.
- **Record a visit (Visits):** the customer opens *My account* and shows the 6-character visit code (it changes every
  10 minutes). Choose your branch, type the code and press **Find**, then **check the receipt** and enter the receipt
  number and the purchase amount, and press **Record visit**. A receipt counts once per branch; pressing twice does not
  record two visits. Members who can see customers may also find them by their full phone number or email. When a
  signed-in customer's voucher is redeemed, the visit is recorded automatically with that receipt. Scanning a QR code
  or opening the menu is never a visit.
- **Reverse a visit:** managers and owners can reverse a visit recorded by mistake within 7 days, with a reason. The
  receipt can then be recorded for the right customer.
- **Customers screen:** shows everyone who confirmed a phone or email, their verified visits and whether they allow
  personal offers. Most staff see contact details partly hidden (`a•••@example.com`); owners and managers see them in
  full and can correct the name or birthday, **Block** a customer (signs them out; they cannot claim offers or collect
  visits), **Download data** (when a customer asks for a copy) and **Erase personal details** (when a customer asks to
  be forgotten — this cannot be undone; visits and vouchers stay without the person).
- **Customers' own rights:** in *My account* customers can download their data, turn personal offers off and delete
  their account themselves. Accounts unused for 24 months are deleted automatically. These keep working even if your
  subscription is restricted.
- **Never ask a customer for their sign-in code.** Staff never need it; only the visit code is shown at the till.

## Loyalty: points, stamps and rewards (for restaurant owners, managers, marketing staff, branch managers and cashiers)
Loyalty is in the plans that include *Loyalty points* or *Loyalty visits* (Business and Premium by default); with
another plan the **Loyalty** menu item is hidden. Customers need an account (see *Customers and visits*) to collect.

![Loyalty overview](../phases/10/screenshots/loyalty-overview.png)

- **Create the programme (owners, managers, marketing staff with access to all branches):** **Loyalty → Create a
  programme**. Choose **Points** (for example *1 point for every TZS 1,000 spent*; amounts are rounded down, so TZS
  2,999 gives 2 points) or **Stamps** (stamps per visit; one stamp visit per customer, branch and day). Optionally set
  a minimum spend, a welcome bonus (given once, with the first earning), a birthday bonus (once a year, on a visit
  within 7 days of the birthday) and an expiry in days. Pick the branches where customers collect. The preview shows
  what a sample purchase earns. Save keeps it as a draft; **Start programme** makes it live. Only one programme can
  be live; once a customer has joined, its type can no longer change. A changed expiry applies to new points only.
- **Rewards:** **Add reward** — a free menu item, an amount off or a percentage off (with an optional maximum), the
  points or stamps it costs, how many days the reward voucher stays valid (30 by default), and optionally a stock,
  a limit per customer and a picture. **Hide** a reward to stop new claims without losing it; **Archive** it when it
  is finished.
- **Pause / Resume / Archive:** paused — nobody earns, but members can still claim and use rewards; archived — the
  programme ends, no earning or claims, but reward vouchers already issued can be used until they expire.
- **Earning at the till (cashiers, branch managers):** recording a visit on **Visits** earns automatically at a
  programme branch, and the result shows what was earned. Or use **Loyalty → Award points or stamps**: type the
  customer's visit code (on their phone) or their 8-digit membership number, the receipt number and the amount paid,
  then **Record visit and award**. **Check the receipt** first. A receipt counts once per branch; pressing twice never
  earns twice.

  ![Award points](../phases/10/screenshots/loyalty-award-done.png)
- **Customers claim rewards on their phone:** the *Loyalty* page (from the restaurant page, *My account* or a loyalty
  QR code) shows their balance and the rewards; **Get this reward** takes the points or stamps at once and shows a
  10-character reward code. Only the customer can see the code.
- **Redeem a reward (cashiers, branch managers):** **Loyalty → Redeem a reward**: choose your branch, type the code,
  press **Check**, then give the reward, enter the receipt number and press **Give the reward and mark it used**. A
  code works once; a second attempt says it was already used. Reward vouchers already issued still work if your
  subscription is restricted.

  ![Redeem a reward](../phases/10/screenshots/loyalty-redeem-done.png)
- **Corrections (owners and managers only, always with a reason):** open a member from **Loyalty** or from the
  customer's page. **Adjust balance** adds or removes points (never below zero, at most 100,000 at a time).
  **Cancel reward** cancels an unused reward and gives the points back. A reward given by mistake can be reversed
  within 7 days from the recent redemptions. Reversing a visit on **Visits** also takes back what it earned; if the
  customer has already spent those points, cancel the reward first or adjust the balance. Every correction is
  recorded in the audit log. A balance can never be typed in directly.
- **Expiry:** points expire per earning, oldest-expiring first are used first, and only unused points expire. A
  reward that was not used in time gives its points back automatically.
- **Loyalty QR code and offers:** on **QR codes** choose *Loyalty* to print a code that opens the loyalty page. On
  **Offers**, the *Loyalty reward* type is a personal offer to members who allow personal offers; it costs no
  points.
- **If something looks wrong:** the platform administrator can run `php artisan loyalty:reconcile`; it checks every
  balance against its history every night and reports differences without changing anything.
- Points and stamps belong to one restaurant: they cannot be moved between customers or restaurants.

## Reports and figures (for restaurant owners, managers, branch managers, marketing staff and analysts)
Staff with *View reports* see **How your restaurant is doing** on the dashboard (last 7 or 30 days) and the full
**Reports** page.

![Reports](../phases/11/screenshots/reports.png)

- **What the figures mean:** every tile has a short definition (hover over the ⓘ icon; screen readers read it aloud). A **QR scan** or a **portal
  session** is never a visit: **verified visits** are only those staff record with a receipt. Money figures are
  only what staff entered: **verified purchase value** (purchase amounts of verified visits, each receipt once) and
  **discounts given** (voucher discounts at the till). They are not your total sales. Reversed visits and
  redemptions are left out.
- **Unique visitors** counts different browsers (browsers that ask not to be tracked are not counted). Visitors are
  kept 90 days, so for older periods the page shows **visitor-days** instead. **Repeat verified customers** are
  customers with two or more verified visits in the period; rates always say what they are out of.
- **When figures update:** every hour, and again each night for the last three days and any day corrected later
  (for example a reversed visit). Days follow the restaurant's time zone (Africa/Dar_es_Salaam by default).
- **Filters:** period (7, 30, 90 days or chosen dates), branch and offer. **Advanced filters** (Business and
  Premium) lets you tick several branches and choose dates older than 90 days, up to 366 days at a time. Staff
  limited to some branches only ever see those branches.
- **Tables:** daily figures, offers, menu items, QR codes and loyalty for everyone with *View reports*; **branch
  comparison** and **staff activity** with Advanced analytics; **subscription history** for staff who may see the
  subscription.
- **Exports (Business and Premium, staff with *Export reports*):** **CSV**, **Excel** or **PDF** of the table you
  are looking at. Small exports download at once. Large ones (over 5,000 rows) are prepared in the background and
  appear under **Your exports** for 24 hours; only the person who asked can download them, and every export is
  recorded in the audit log. Exports hold totals only, never customer names or contacts.

## Customer feedback and review links (for restaurant owners, managers, branch managers and analysts)
Customers rate their visit from 1 to 5 stars and may add a comment, from **Leave feedback** at the bottom of every
portal page or from a **Feedback QR code**. Feedback works on every plan.

![Feedback inbox](../phases/11/screenshots/feedback-inbox.png)

- **Feedback QR code:** **QR codes → Create** and choose *Feedback*, for the whole restaurant or one branch (not a
  table). Print it on receipts or table cards.
- **Read and reply (*Reply to feedback*):** **Feedback** lists new, read and responded feedback, with filters for
  branch, rating and status. Opening one marks it read. Write a **reply**: it appears in the customer's account, and
  it is e-mailed only if the customer ticked *E-mail me a reply* and verified their address. Anonymous feedback
  cannot be answered; the reply is kept for your team.
- **Spam:** **Hide as spam** removes it from the list and the figures; **Restore** brings it back. **Archive** files
  it away. All of these are recorded in the audit log. Branch staff only see their branches.
- **Review links (owners and managers with *Manage settings*):** **Feedback → Review links and settings**. Add your
  Google, Tripadvisor, Facebook or other review page (the full `https://` address). After leaving feedback, **every**
  customer sees these links, whatever rating they gave. Never offer rewards for reviews or ask only happy customers
  to review you.
- **E-mail on new feedback:** staff who can reply get an e-mail for each new feedback; switch it off on the same
  page. Branch staff are only told about their branches.
- **Privacy:** feedback is private to your restaurant and never published. When a customer deletes their data the
  comment is removed and only the rating stays; after 24 months every comment is removed automatically.

## Support and announcements (for restaurant owners and managers)
- **Ask the MezaPlus team:** **Support** in the menu. Owners and staff who manage settings can open a ticket; all
  staff can read them. Write text only: never send passwords or customer contact details. MezaPlus support can read
  your tickets and your restaurant details to help you, and each time they do it is recorded in your **Audit log**.
  Support never signs in as you.
- **Announcements** from MezaPlus appear at the top of the workspace (for example planned maintenance); **Dismiss**
  hides one for you.
- **Audit log (owners and managers):** **Audit log** shows who did what in your restaurant (offers, vouchers,
  visits, loyalty corrections, exports, support access). It cannot be changed or deleted.

## Platform operations (for platform administrators and support)
![Platform health](../phases/11/screenshots/platform-health.png)

- **Who can do what:** owners everything; administrators everything except retrying or deleting failed jobs;
  support staff the support tickets and the health page.
- **Dashboard and Analytics:** restaurants by status, subscriptions by plan, **contracted monthly value** (what
  active subscriptions are priced at, trials excluded) and **confirmed payments this month** (money actually
  recorded) — two different numbers, never added together. Usage comes from the daily figures; no customer data is
  shown.
- **Announcements:** **Announcements → New announcement**. Plain text, an audience (everyone, restaurant owners only
  or chosen plans) and dates (in Africa/Dar_es_Salaam time). It stays a draft until you **Publish** it from the
  list; **Archive** ends it.
- **Support:** **Support** lists tickets (open, assigned to you, all). Opening one is recorded in that restaurant's
  audit log. Reply, assign to a support colleague, change priority and status. There is no way to sign in as a
  restaurant user.
- **Audit log:** every entry, filterable by restaurant address, action, person and dates.
- **Health:** each scheduled task with when it was last queued and finished; *Overdue* means it has not succeeded
  within twice its interval plus 10 minutes — check that the scheduler cron job runs (since Phase 12 it also starts the
  queue worker). Since Phase 12 it also shows the **newest backup** (red when older than a day), the **errors of the
  last 24 hours** with the latest five (personal data already masked) and the weekly restore check.
  It also shows waiting jobs and **failed jobs** (never their contents). Platform owners can **Retry** or **Delete**
  a failed job; both are recorded in the audit log.
- **E-mail templates:** **Settings → E-mail templates** edits the subject and text of the four operational e-mails
  in English and Swahili (placeholders in braces); **Use the built-in text** goes back to the default.
- **Rebuilding figures:** after restoring data or fixing a bug, run
  `php artisan analytics:rebuild 2026-11-01 2026-11-30 --tenant=restaurant-address` (all restaurants without
  `--tenant`). Days older than 90 days get fewer unique visitors, because visitor ids are deleted after 90 days.

## Two-step sign-in (everyone; required for platform users)
![Two-step sign-in required](../phases/12/screenshots/platform-two-factor-required.png)

- **Turn it on:** account menu → **Security** (you confirm your password) → **Set up two-step sign-in**. Scan the QR
  code with an authenticator app (Google Authenticator, Microsoft Authenticator, Aegis, 1Password …) or type the key,
  enter the 6-digit code and **Turn on**.
- **Recovery codes:** 10 codes are shown **once**. Print them or keep them in a password manager. Each works once
  instead of a phone code. **New recovery codes** replaces all of them.
- **Signing in:** password first, then the 6-digit code from the app (or a recovery code). After 5 wrong codes you
  start again with the password.
- **Platform users** (owner, administrator, support) must set it up: at the next sign-in they are taken to the Security
  page and cannot open Platform administration until it is on. They cannot turn it off.
- **Restaurant staff** may turn it on or off for themselves.
- **Lost phone and codes:** a platform administrator opens **Users → (user)**, checks the person's identity by phone or
  in person, and uses **Reset two-step sign-in** with a reason (recorded in the audit log). Only a platform owner can
  reset another owner. If the only owner is locked out, the server command
  `php artisan mezaplus:two-factor:reset email --reason="…"` does it (docs/operations/incident-response.md).

## Backups (platform owner)
A backup of the database and restaurant images is taken every night at 01:40 and kept 14 days on the server. Check it
on **Health**, download one copy a month to a safe place, and keep `APP_KEY` in a password manager. Commands, restore
steps and the monthly routine: [backups.md](../operations/backups.md).

## Language and theme
Visitors switch language (EN/SW) and theme (light/dark/system) from the top bar; signed-in users' choices are saved
to their profile.
