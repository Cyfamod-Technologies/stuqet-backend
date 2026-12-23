# Stuqet and Stufood: shared vendor registration guide

This is the authoritative implementation guide for agents working on vendor identity,
registration, school email verification, and platform boundaries in this workspace.
Read it before changing those areas. Keep this guide synchronized with backend
behavior and tests; distinguish available endpoints from implemented client screens.

## Platforms and scope

| Product | Audience and channel | Vendor category sent at registration |
| --- | --- | --- |
| Stuqet | Non-food products on the website/dashboard (`stuqet-dashboard`) | `product` |
| Stufood | Food customers and food vendors in the mobile project (`stufood-mobile`) | `food` |
| Shared Laravel backend | Authentication, account identity, school configuration, vendor registration and verification (`stuqet-backend `; directory has a trailing space) | Explicit request field; never infer from the hostname or UI label |

Both products use the same seller registration and email-verification endpoints.
The mobile repository includes native food seller registration and, in this task,
destination-shop onboarding. Local code/build checks do not certify a device release.

Future agents must preserve these boundaries:

- Stuqet vendor registration sends `business_category=product`.
- Stufood vendor registration sends `business_category=food`.
- Authentication role is `user_type=seller` for both. Do not introduce a second
  food-specific account table or duplicate verification controllers.
- Share authentication, validation, identity and code-verification logic. Keep food
  catalogs, preparation/availability rules and food-specific flows in their food APIs.
- A client request's category is not authorization. Protected resource endpoints
  must continue enforcing ownership and appropriate listing/category rules.
- No mobile UI work, native registration wiring, release, or deployment is implied
  by backend endpoint work. Scope that work explicitly before editing the mobile app.

## Reuse existing backend structures

Before adding a table, column, lookup list or endpoint, inspect the existing backend
and reuse its models, reference data and API contracts where they satisfy the task.
Every web address form containing state/city inputs must show linked Country →
State → City dropdowns sourced from the existing backend lookup endpoints. Changing
a country clears state/city; changing a state clears city. Saved address edits restore
the stored IDs. Do not hardcode a country in the live address save payload.

Address records already use `country_id`, `state_id`, and `city_id` linked to the
countries/states/cities tables. Display names come from these relationships; do not
store duplicate country/state/city names on addresses or replace those catalogs with
client hardcoding. Use the existing country and dependent state/city lookup endpoints,
and validate that submitted location IDs belong to the selected hierarchy.

## One account, one school email identity

School email identifies the person/account, not a shop. Canonical storage is:

| Data | Authoritative location |
| --- | --- |
| Account/login email | `users.email` |
| Account email ownership timestamp | `users.email_verified_at` |
| School email | `users.school_email` (nullable, normalized, unique) |
| School email ownership timestamp | `users.school_email_verified_at` |
| Selected school and student status for vendor onboarding | `shops.school_id`, `shops.student_status` |
| Vendor business category | `shops.business_category` |
| Approved student email domains | `schools.student_email_domains` (JSON array) |
| Registration email workflow marker | `shops.business_info.registration_email_verification_required` |

`shops.business_info.school_email` and `school_email_verified_at` remain compatibility
snapshots for existing admin views. They are not the source of identity or verification
truth. Verification reads the account fields. New code must not validate uniqueness
by searching shop JSON or trust a timestamp supplied by a client.

School emails are trimmed and lowercased. The database unique index is the final
protection against concurrent duplicate registrations; request validation provides
friendly errors first. This uniqueness is global across Stuqet and Stufood, not scoped
to school, shop, app, or business category. Non-students store `NULL`, so multiple
non-student accounts are allowed. The same person's account and school email may
be identical, but both purposes still require separate verification codes.

A pending registration reserves its school email too. Reuse by another account is
rejected with a `422` field error. Ask the person to log in to the existing account
or contact support; never transfer or release another person's school email merely
because a new registration requests it. Any future abandoned-registration release
policy needs explicit ownership/recovery rules. Changing a school email through the
User model clears its verification timestamp. Future email-change endpoints must
also recheck approved domains, uniqueness and ownership before restoring access.

## Joining the other platform with the same credentials

**Required product behavior:** someone who registered on Stuqet can join Stufood
with the same account email and password, and vice versa. Treat registration on
the second platform as onboarding an existing identity, not creating another user.
School email uniqueness must therefore exclude the authenticated account itself
when attaching its own existing identity to a new platform; it still blocks use by
any different user. Never remove the global unique constraint to enable this flow.

Example: an existing Stuqet vendor opens Stufood and enters their existing email
and password. The backend authenticates the account, sends a fresh account-email
code, and requires that code before enabling Stufood access. Once it succeeds,
complete food-vendor onboarding for that same user and open the Stufood dashboard.
Existing access to Stuqet remains intact. The reverse flow works the same way.

Rules for the cross-platform flow:

1. Authenticate the existing account before linking or creating platform access.
   An email match alone must never link accounts, reset passwords, or grant access.
   Do not let ordinary duplicate signup silently become login without proving the
   existing credentials.
2. Require a fresh code sent to the existing account email when first joining the
   other platform. A previous `users.email_verified_at` timestamp alone does not
   satisfy this new-platform check. This is first-join verification, not a new OTP
   requirement for every routine login to an already enabled platform.
3. Bind the challenge to the authenticated user, target email, destination platform,
   purpose, and expiry. A Stuqet challenge cannot unlock Stufood, or the reverse.
   Reuse the shared verification infrastructure and its resend/attempt safeguards.
4. Keep account ownership separate from platform activation. Preserve the canonical
   email timestamps and add persistent, per-platform activation/verification state
   when implementing this feature. Never clear the first platform's verification
   or access merely to force verification on the second platform.
5. Existing school identity remains owned by the same user. A student changing their
   school email still needs domain validation, uniqueness validation and fresh school
   email verification. Existing school identity does not bypass fresh account-email
   verification for joining the other platform.
6. After successful destination-platform verification and required vendor onboarding,
   return a session authorized for that platform and open its dashboard. Enforce
   platform activation on the server, not only through client navigation. Do not
   allow an existing token to bypass the new-platform verification requirement.
7. Preserve separate platform sessions, shops, listings and category-specific data.
   Shared credentials do not authorize food listings as products or vice versa.

**Implementation status (2026-12-21, TSK 00274):** login with
`platform=stuqet|stufood` authenticates the existing credentials, requires fresh
first-join account-email proof, then returns the existing one-hour restricted
onboarding session. Confirmation alone never activates the destination dashboard.
Subsequent login resumes incomplete onboarding while the exact verified email matches.

`GET /api/v2/seller/platform/onboarding-status` supplies account display values and
an existing destination shop, if any. `POST /api/v2/seller/platform/onboarding-complete`
requires that restricted token and either `shop_name`, `address`, optional `phone`
(default account phone), or an owned destination `shop_id`. The destination platform
comes from the token; a conflicting submitted platform is rejected. Under a user-row
transaction lock it creates/selects one shop for that owner/category and records its
activation on `seller_platform_verifications.shop_id`/`activated_at`. Completion is
idempotent: retrying selects the same shop without overwriting settings. Existing
shop choices, account credentials and school identity remain unchanged. New shops
inherit the original student/school identity; students must already have canonical
school-email ownership proof. Changing school identity remains outside this flow.

Completion returns a full session bound to the platform and shop (`seller:platform:*`,
`seller:shop:<id>` abilities) and the same user ID. Registration approval opens
management access; new shop business verification remains unapproved until admin
review. New shops (food or product) start with cash on delivery off: cash is
opt-in per shop from payout settings, and the global payment switch still controls
availability. Existing shop cash choices remain unchanged.

`User::shops()` exposes owned shops; `User::shop()` remains the original lowest-ID
shop outside a seller API context, and the selected platform shop inside it. A
request-local context is resolved from server-issued token abilities before route
bindings, never from a body/query platform or shop ID. It constrains seller shop,
listing, order/detail, refund, commission, payment and withdrawal queries. Context
is cleared after each request, including failures. Account identity, account address
book, support conversations and notifications remain account-level resources.
Public product attribution, food cart/checkout and shop approval resolve the matching
listing category, rather than attributing food to the owner's original product shop.

Deploy `2026_12_21_000002_activate_seller_platform_shops.php` before enabling this
flow. It rejects duplicate owner/category shops for manual resolution, adds a unique
owner/category index and activation fields, and links existing orders/payments/
withdrawals to their original shop. Existing wildcard seller tokens are bound to
that original shop without changing token values or expiry. New order and payout
writes retain explicit shop IDs, preserving separate balances and histories.
Rollback refuses to discard links while destination activations exist.

The Stufood app retains the restricted token only in onboarding memory, displays
shop setup after OTP (or resumed login), and stores a normal session only after
completion before opening the dashboard. Closing the app resumes via password login.
No passwords or onboarding tokens enter URLs or the normal auth store. The native
existing-email registration error now directs sellers to Log in with their account.
See [mobile-api-reference.md](mobile-api-reference.md#existing-seller-platform-join-v2)
for payloads and release checks. Real SMTP, deployment and on-device QA remain pending.

## School configuration

Admins configure Student email domains under Schools → Add/Edit in the Laravel
admin panel. Enter confirmed student mailbox domains, one per line; comma-separated
input is also accepted. Values normalize to lowercase and duplicates are removed.
Do not guess student domains from a school's public website or abbreviation.

The backend matches the entire domain after `@`, case-insensitively. For example,
configuring `students.example.edu.ng` permits `person@students.example.edu.ng`.
It rejects `person@gmail.com`, `example.edu.ng@gmail.com`, and
`person@students.example.edu.ng.evil.com`. Subdomains require their own entries.
URLs, complete email addresses, `@` prefixes, and wildcards are not configuration
values. Domains are examples here, not asserted real school mailbox domains.

An active school with no configured domains remains visible in the selector but
student registration is unavailable for it. Show a clear message and keep the
student unverified. Do not bypass the server rule to make a client form submit.
The school email field appears only after selecting a school with configured domains;
changing the selected school clears the entered school email.

## Shared registration contract

All paths below are under the configured API origin. Send `Accept: application/json`
and the backend's configured `System-Key`. Authenticated requests also use
`Authorization: Bearer <access_token>`.

### School lookup

`GET /api/v2/schools?page=1&per_page=100` returns active schools, their
`student_email_domains`, and Laravel pagination metadata. Fetch every page rather
than silently showing only the first page. Loading, request failure and a genuinely
empty list must be distinguishable in clients.

### Registration

`POST /api/v2/seller/shops/create` is public and accepts JSON or form data:

```json
{
  "name": "Example Vendor",
  "email": "vendor@example.com",
  "phone": "08012345678",
  "password": "a-strong-password",
  "password_confirmation": "a-strong-password",
  "shop_name": "Example Shop",
  "address": "Campus address",
  "business_category": "food",
  "student_status": "student",
  "school_id": 42,
  "school_email": "student@students.example.edu.ng"
}
```

Use `product` for Stuqet and `food` for Stufood. The existing backend also accepts
legacy `service`; neither of these client products should choose it. For
`student_status=non_student`, omit `school_id` and `school_email`. If seller
reCAPTCHA is enabled, include its valid `g-recaptcha-response` as required by the
backend settings. Native clients must not bypass that validation; plan a supported
challenge integration if enabling that setting for them.

Successful creation returns HTTP `201`, with no login token:

```json
{
  "result": true,
  "code": "verification_required",
  "verification_token": "<opaque 64-character token>",
  "emails": [
    { "purpose": "account", "email": "vendor@example.com", "verified": false },
    { "purpose": "school", "email": "student@students.example.edu.ng", "verified": false }
  ],
  "delivery_failed": false
}
```

Students must verify both emails. Non-students receive only the account email
challenge. A verification token is not a login token and cannot access seller APIs.
Keep it out of URLs and logs. The web client uses sessionStorage; a future mobile
implementation should use its platform storage conventions and clear it on completion.
Do not store plaintext passwords to resume verification.

Validation failures return HTTP `422` with `result=false`, `message`, and field
`errors`. Duplicate school email errors use `errors.school_email`. Map backend field
names to client fields. Also handle legacy HTTP `200` responses containing
`result=false` as failures. Do not create a client session from any such response.

### Verification, status and resend

| Endpoint (POST) | Required payload |
| --- | --- |
| `/api/v2/seller/registration/verification/status` | `verification_token` |
| `/api/v2/seller/registration/verification/confirm` | `verification_token`, `purpose` (`account` or `school`), `code` (six digits) |
| `/api/v2/seller/registration/verification/resend` | `verification_token`, `purpose` |

Partial verification and resend/status return the challenge shape above, with
updated verified flags. Codes are bound to the exact target email and purpose,
stored as hashes in cache, expire in ten minutes, and allow at most five incorrect
attempts. A resend waits sixty seconds and invalidates that purpose's previous code
within the challenge. Challenges expire after twenty minutes. Endpoint throttles and
per-account challenge-start limits also apply. Use a shared cache and working locks
when deploying multiple API instances.

After the final required email is verified, the confirm endpoint returns the normal
seller login response (`result=true`, `access_token`, `token_type=Bearer`, `user`).
The backend sets registration approval, consumes the challenge, and persists the
ownership timestamps. The client saves its authenticated session and opens its
vendor dashboard directly. It must not navigate new verified accounts to the legacy
registration review page or require another password entry in the normal flow.

Business verification (`shops.verification_status`) and product visibility remain
separate from email ownership and dashboard access. Email verification does not
silently approve products, mark the shop business-verified, or remove bans. Existing
legacy pending registrations retain their prior admin approval behavior.

### Login, logout and recovery

`POST /api/v2/auth/login` accepts `email`, `password`, `login_by=email`, and
`user_type=seller` for both products. An explicit optional `platform=stuqet|stufood`
selects the destination; joining another platform uses the restricted OTP/onboarding
flow above. Without the selector, the existing source-account login is preserved. A successful ordinary login returns the login
response. An unfinished new registration returns HTTP `202` with
`code=verification_required` and a fresh challenge; route it back to verification,
not the dashboard. This resumes users who closed the registration page. An expired
or consumed challenge can be recovered by logging in again. Respect `under_review`
and `suspended` codes for legacy pending and banned accounts.

`GET /api/v2/auth/logout` requires a Bearer token. Drop local credentials on logout
and on authenticated HTTP `401`. Keep each app's local session storage separate,
even though the account identity is shared on the backend.

Password reset uses the shared `/api/v2/auth/password/forget_request` and
`/confirm_reset` endpoints, with `user_type=seller`. Confirm includes
`email_or_phone`, `verification_code`, `password`, and `password_confirmation` so
the reset is tied to the requested seller email. Registration OTP state is separate
from password-reset state; do not reuse `users.verification_code` for registration.

## Implementation map and checks

Backend entry points:

- `routes/api_seller.php`: registration and verification endpoints, usable by both clients.
- `routes/api.php`: shared login, logout, password reset and active school lookup.
- `app/Http/Requests/SellerRegistrationRequest.php`: shared payload and uniqueness validation.
- `app/Rules/SchoolEmail.php`: authoritative school-domain match.
- `app/Services/SellerEmailVerification.php`: challenge lifecycle, persisted ownership and completion.
- `app/Models/User.php`: school email normalization and verification reset on changes.
- `app/Http/Controllers/Api/V2/Seller/ShopController.php`: atomic account/shop creation.
- `app/Http/Controllers/Api/V2/Seller/EmailVerificationController.php`: verification handlers.
- `app/Notifications/SellerRegistrationCode.php`: outbound verification message.

Stuqet web wiring is in `app/features/seller` and `app/routes/vendor` in the dashboard
repository. The future Stufood UI should call the shared endpoints and mirror the
state transitions, while sending `food` and following the mobile project's own
architecture. Do not copy the website's hardcoded `product` category into mobile.

Apply the student-domain migration first, then the account identity migration:

```bash
php artisan migrate --path=database/migrations/2026_12_09_000001_add_student_email_domains_to_schools_table.php
php artisan migrate --path=database/migrations/2026_12_09_000002_add_unique_school_email_to_users_table.php
```

The identity migration backfills normalized shop JSON values and existing ownership
timestamps. It stops before schema changes if legacy data has conflicting owners,
multiple identities for one user, or an invalid address. Resolve conflicts manually;
never assign the email to an arbitrary account. Pause registration writes during
production backfill/deployment so old application workers cannot introduce JSON-only
identities while the schema and code are being switched.

Run the backend tests covering both categories, verification, normalization, duplicate
requests, database uniqueness, timestamp reset, and migration conflicts:

```bash
vendor/bin/phpunit tests/Feature/SellerAuthenticationTest.php tests/Feature/SchoolEmailDomainsTest.php tests/Feature/SchoolEmailMigrationTest.php tests/Feature/SchoolApiTest.php
```

For dashboard changes, run its lint, vendor typecheck, relevant auth/schema tests and
vendor build. Test valid and invalid domain matches, both verification orders,
account-only verification, wrong/expired codes, resends, duplicate school email across
product/food registration, and the final authenticated response. Use isolated test
databases and fake mail; do not send test messages to real people or alter real accounts.

SMTP settings must be configured for real code delivery. A delivery error must remain
visible and must not mark either email verified. Do not claim inbox delivery from fake
mail tests. Also check dashboard `.env.local`, which overrides `.env`; the local web
proxy uses `VITE_API_BASE_URL=/` and `VITE_API_PROXY_TARGET=http://localhost:8000`.

When implementing cross-platform onboarding, additionally test that the same user ID
is retained in both directions, a fresh destination-platform code is required even
when the account email is already verified, wrong-platform/expired/replayed codes
fail, another person's school email stays unavailable, and access to the original
platform is preserved. Test that existing sessions cannot bypass destination access
checks and that product/food shops and listings remain isolated.

Future API or policy changes must update this guide, their request/response tests, and
the relevant client documentation together. Never claim a mobile feature exists solely
because its backend endpoint is ready.

### Bearer tokens and browser sessions

An explicit Bearer token takes precedence over unrelated Laravel web-session
cookies on API requests. `PreferApiBearerToken` runs before Sanctum's stateful
middleware, scopes Bearer requests to token authentication, and restores guard
configuration afterward. This prevents an admin signed in on the same local host
from overriding the seller token sent by the dashboard. Invalid tokens must not
fall back to browser sessions. Cookie-only API and legacy web authentication retain
their existing behavior. Keep role and ban checks in place.

### Vendor API hardening and mobile handoff (2026-12-12)

See [mobile API handoff](mobile-api-reference.md) for seller role enforcement,
food category boundaries, bank verification, normalized phone migration and food
order/edit contracts. Shared seller recovery now uses the existing hashed,
role/email-bound reset service with expiry and attempt/resend limits. It supports
email only; phone recovery is rejected until a supported SMS service exists.
The original v2 work did not modify mobile source. The December 21 follow-up above
adds backend destination activation and the native Stufood shop-setup screen.

### Admin seller registration visibility

All Sellers includes both product and food seller shops, including registrations
still awaiting verification/approval. Pending records are labeled Registration
Pending; listing them does not approve registration or grant seller access.
Customers created through `/api/v2/auth/signup` remain customer accounts and do
not appear as sellers. All Sellers search also accepts the canonical school email.

The admin seller profile shows platform, student status, school, school email,
school-email verification and registration approval. School email and its
verification status come from `users.school_email` and
`users.school_email_verified_at`, never the shop JSON snapshot.

### Confirmed policies (2026-12-15)

Email verification continues to open API vendor access. Admin approval of shop
business verification controls customer visibility. Dish publication follows the
existing `product_approve_by_admin` setting; no additional food approval gate was
introduced. The legacy web seller-registration-review toggle is labeled separately
in admin so it does not imply an API vendor review requirement.

New food shops copy the normalized account phone. Cash on delivery starts off and
the vendor opts in (payout settings, `cash_on_delivery_status`); existing shop cash
preferences are preserved and the global Cash Payment setting still controls checkout. Private seller settings show registration and shop visibility
states with the next step. Shop verification writes invalidate the seller cache.

Customer API signups (including guest account creation) require email ownership
regardless of the legacy web email-verification toggle. Browsing is allowed before
verification; customer order creation returns 403 `email_verification_required`
until an email and its verification timestamp exist. Existing verified timestamps
are preserved. Configure and verify SMTP before release; signup delivery failures
remain explicit and never mark an email verified. School mailbox domains remain
unset until confirmed by the institution; never infer them from a website URL.

### Shared services available to Stufood mobile (2026-12-15)

Stufood consumes the same country/state/city lookup APIs and account-owned address
book as the web profile. Existing SMTP notifications and the existing server-side
Paystack, wallet and cash flows serve mobile too. See
[mobile developer handoff](stufood-existing-services-handoff.md) for exact routes,
payloads and response shapes. Food checkout resolves saved location IDs into its
existing order shipping snapshot so admin order/invoice rendering receives country,
state and city names. No additional location columns or integration setup is needed.

## Stuqet web QA follow-up (2026-12-21)

Stuqet web catalog, cart and checkout requests explicitly send `listing_type=product`.
The shared backend preserves Stufood's existing food-cart contract when that selector
is absent or `food`. Product cart reads exclude existing food lines and return owned
`excluded_food_ids` so the shopper can remove legacy food lines using the existing
cart deletion endpoint. Product cart additions reject food IDs.

Seller registration challenge email entries now include Unix-second `expires_at`
and `resend_available_at` values. Clients stop challenge status polling after the
confirmation returns an authenticated session; a consumed challenge is not a login
failure. Customer account-email codes expire after ten minutes as stated in email.

Verification and password-reset notifications share a contextual branded template.
The admin SMTP screen's From Address and From Name are persisted in existing
business settings (`mail_from_address`, `mail_from_name`) for these notifications,
with configured SMTP sender fallback. Changing sender identity does not replace the
existing SMTP transport or provision/authorize a sending domain.

Apply `2026_12_21_000001_support_product_drafts_and_address_recipients.php` before
using uncategorized product drafts or `recipient_name` on saved addresses. Drafts
remain unpublished; publishing still requires valid product fields. Address recipient
names are optional and fall back to the account name for existing records. The first
address becomes default under a user-row transaction lock; subsequent addresses do
not replace a chosen default. Country/state/city IDs retain the existing hierarchy.
