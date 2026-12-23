# Mobile API handoff: Stufood vendor backend

Updated 2026-12-15. This document describes backend availability, not mobile UI
implementation. No mobile source files were changed. The full route inventory and
request schemas are generated in `resources/docs/openapi.json`; regenerate with
`php artisan docs:generate` and check with `php artisan docs:generate --check`.

## Existing services for the mobile developer

Use [Stufood existing-services handoff](stufood-existing-services-handoff.md) for
country/state/city lookups, customer and vendor profile addresses, configured SMTP
verification, payment discovery, Paystack checkout, wallet and cash. These reuse the
same routes, records and configuration as the web profile and existing payment flow.

## Shared identity and access

Use `/api/v2`, `Accept: application/json`, the configured `System-Key`, and a
Bearer token on authenticated routes. All authenticated `/seller/*` routes require
an active, unbanned seller (403 for a customer or banned seller, 401 for a guest).
Public registration and verification routes retain their existing contracts.
See [the authoritative registration guide](01-platform-registration-guide.md).

Seller login and `GET seller/shop/info` expose `business_category`,
`student_status`, and `school_id`. Food create/update must use a food shop;
`listing_type` cannot bypass its category. Existing-account platform verification is available as described below. Completing
destination-shop onboarding, multi-shop selection and full activation remain separate
work. Do not overwrite a product shop or create a duplicate account to enter Stufood.

Phone storage uses digits with the supplied country code, without spaces or `+`.
This does not infer a country or translate local numbers into international ones.
Apply `2026_12_12_000002_normalize_seller_phone_numbers.php` before relying on
normalized login; it stops on duplicate seller identities. Back up first, pause
seller registration/profile writes during migration, and resolve duplicates
manually. Rollback cannot reconstruct old formatting.

Password recovery accepts email only for customer, seller and delivery_boy.
Request/resend include `user_type`, `email_or_phone`, and `send_code_by=email` /
`verify_by=email`. Confirm also includes six-digit `verification_code`, `password`
and `password_confirmation` (minimum 8 characters). Challenges expire after ten
minutes, allow five wrong attempts and a resend after sixty seconds, and are
bound to role and email. Successful reset consumes the code and revokes tokens.
Legacy codes in `users.verification_code` no longer authorize seller reset.
Phone recovery returns 422; it needs a supported SMS challenge service before use.

## Banks and withdrawals

| Method and route | Contract |
| --- | --- |
| GET `seller/banks` | `{data:[{name,code}]}`; Nigerian Paystack directory, cached six hours |
| POST `seller/bank/resolve` | `{bank_code:"058",account_number:"0123456789"}` → `{result:true,data:{account_name,account_number,bank_code}}`; ten requests/minute |
| POST `seller/shop-update` | Save `bank_routing_no` as a string bank code, `bank_acc_no` as a ten-digit string, and `bank_name`. Changed bank details are resolved again server-side; supplied account name is replaced with the resolved name. |
| GET `seller/shop/info` | Adds `bank_verified` and numeric `commission_rate` plus existing balances and limits. |
| POST `seller/withdraw-request/store` | 422 until the exact saved bank code, account number and resolved name are verified. Existing minimum, available-balance and pending-reservation rules remain. |

Resolution alone does not save bank details. Verification is a server-owned snapshot
in existing `shops.business_info.bank_verification`; no client boolean can authorize
withdrawal. Existing accounts must resave bank code/account details once to verify.
Paystack secret configuration is required (503 if absent); no live resolution or
payout was exercised. Payouts retain the existing manual processing flow.

## Food menu

- `GET seller/products/all` accepts `listing_type`, `search`, `published` (0/1),
  `availability` (`sold_out`, `scheduled`, `always`), `per_page` (1–50), and `page`.
  Filters apply before pagination. `filter_counts` counts the search/type scope
  before the published/availability facets. Sold-out uses `FoodAvailability`;
  scheduled/always describe configured availability mode.
- `GET seller/products/categories?listing_type=food` returns categories already
  used by food products, plus their ancestors, with unrelated branches removed.
  This derives classification from existing product/category relationships; it is
  not an admin-configurable food category flag. A catalog with no categorized
  food products returns an empty food tree. Omit the filter for the full tree.
- `POST seller/products/add` retains its inputs and returns HTTP 201 with
  `{result:true,message,data:{id,product}}`.
- `POST seller/products/update/{id}` accepts partial top-level food fields.
  Omitted tags, stock rows, photos and configuration remain. When `food_meta` is
  supplied, send the complete required food configuration. Arrays replace their
  old values. The quick availability endpoint remains the partial metadata API.
  Admin `featured`, `todays_deal`, and `approved` are not writable by sellers;
  food edits keep the existing approval, including when admin approval is enabled.
  The separate non-food editing contract remains a full submission.
- `food_meta.handling_tags` supports unique `hot,cold,liquid,upright,fragile,heavy,bulky,dry`
  values (max eight). Product metadata retains these and seller/rider order item
  resources expose `handling_tags`. Existing orders read current product tags.
- Seller reviews paginate ten per page. Product edits retain owned-image checks.

## Food orders

Use the canonical statuses on list, detail and updates:
`pending → confirmed → ready_to_deliver → picked_up → on_the_way → delivered`.
Food cancellation is allowed from any non-final status, including `picked_up` and
`on_the_way`. `cancel_reason` is required and must be `item_unavailable`, `too_busy`,
`closing_soon`, `cannot_deliver`, `combination`, or `other`. Optional `cancel_note`
is limited to 240 characters. A cancellation is saved in
existing `orders.cancel_reason`, exposed on customer and seller detail, and runs
the existing restock/notification service. Closed orders cannot transition again. Paid online cancellations retain the existing
refund process; this endpoint does not initiate an automatic Paystack refund.
Repeat updates to the current status are idempotent. Invalid jumps return 422.
Non-food order transition behavior remains unchanged.

`GET seller/dashboard/sales-stat` retains seven date-keyed rows. `total` and
`seller_earnings` now contain recorded commission-history seller earnings;
`gross_sales` contains order totals. Grouping uses delivery date in application
timezone, never creation date. Orders without a delivery timestamp are excluded;
missing commission records contribute zero earnings, not estimated revenue.

## Conversations, verification and support

- Conversations are seller-owned. List is paginated (default ten, max fifty) and
  adds `is_seen` and `last_message_at`. Opening messages marks receiver viewed;
  seller reply resets the customer's viewed flag. Foreign/unknown threads return
  404. Missing conversation settings are treated as disabled.
- Order chat (customer <-> vendor, one conversation per order, linked by
  `conversations.order_id`): customer `GET/POST /api/v2/orders/{id}/messages`,
  vendor `GET/POST /api/v2/seller/orders/{id}/messages` (seller's own orders,
  shop-scoped for shop-bound tokens). `GET` returns `orderId`, `orderCode`,
  `vendor`, `customer` and `messages[]` (`id`, `mine`, `sender`
  `customer|vendor|rider|admin`, `text`, `createdAt`), oldest first, and marks the
  thread read for the caller. `POST {text}` (max 5000, HTML stripped) returns
  `201 {result, id}` and marks it unread for the other side. The chat also appears
  in the vendor's `GET seller/conversations`. Migration
  `2026_12_23_000001_add_order_chat_links` adds `orders.assign_delivery_boy` (was
  queried but never created, so every order chat call returned HTTP 500) and
  `conversations.order_id`, and links older chats titled `Order <code>`. Admins
  read the chats (read-only) under Support > Order Conversations
  (`/admin/order-conversations`, permission `view_all_product_conversations`);
  Product Conversations no longer lists order chats.
- Coupon edit/update/delete reject foreign or missing coupons with 404.
- Missing verification form returns `[]`; submitting without configured fields or
  missing required values returns 422. Text, configured choices, and image/PDF
  files up to 5 MB are validated. Approved shops cannot resubmit verification.
- Support lists preserve the default legacy shape; request `per_page=1..50` for
  `data` and `meta` pagination. Rows add `code`. Create/reply accept comma-separated
  `attachments` upload IDs; only the seller's image uploads are accepted. Existing
  `tickets.files` / `ticket_replies.files` columns are reused. Replies include
  `attachments: string[]` URLs, including the opening message. Attachment-only
  replies are supported.
- `POST file/image-upload` delegates to the hardened shared image uploader:
  generated filename, decoded image MIME validation, raster images only, 5 MB max.
  Client filenames never determine write paths. Config settings remain allowlisted.

## App version and notifications

`GET get-app-version?app=vendor&platform=android` returns `{version:"1.0.0"}`.
`app` is `customer|vendor`, `platform` is `android|ios`; omitted values default to
customer/android. Configure `CUSTOMER_ANDROID_MIN_VERSION`,
`CUSTOMER_IOS_MIN_VERSION`, `VENDOR_ANDROID_MIN_VERSION`, `VENDOR_IOS_MIN_VERSION`.
These are minimum supported semantic versions, not app release/build numbers.

Order notifications use `notification_type_id` and nested `data` containing
`order_id`, `order_code`, `user_id`, `seller_id`, `status`. Do not assume `name`
exists. `read_at` remains the unread indicator; listing does not mark items read.

## Deferred work and deployment checks

Plate requests, complete destination-shop onboarding/activation, native registration/UI work,
social login and biometric decisions remain outside this backend pass. No mobile
feature flag or TODO was changed. Native device QA, real SMTP, Paystack resolution,
manual payout, S3 and push delivery still require deployment credentials/testing.
Run migrations and refresh cached config through the normal deployment process;
this change did not migrate or modify the real database.

## Validation recorded for this change

- 13 isolated vendor regression tests and six platform-join regression tests passed,
  covering role and
  ownership checks, provider-faked bank verification, partial food updates, status
  sequence/cancellation stock restoration, support files, food categories, phone
  migration and delivery-date earnings.
- Full suite after v2: 115 of 116 tests passed; `ExampleTest::testBasicTest` expects homepage
  HTTP 200 but receives 503 while this environment is in maintenance mode. The
  maintenance state was not changed.
- PHP syntax checks and generated API documentation freshness passed.

## Existing seller platform join (v2)

This is an account session awaiting separate destination-shop onboarding, as chosen
by the product owner. It never converts or duplicates the existing product shop.
Both directions use the same contract (`stuqet` → product, `stufood` → food).

1. If a native registration attempt returns an existing-email error, prompt for the
   existing account credentials. Registration does not silently authenticate a
   matching email. Send `POST /api/v2/auth/login` with `user_type=seller`,
   `login_by=email`, `email`, `password`, and `platform=stufood` (or `stuqet`).
2. A first join to a different platform returns HTTP 202:

   ```json
   {
     "result": true,
     "code": "platform_verification_required",
     "platform": "stufood",
     "verification_token": "<opaque 64-character challenge>",
     "emails": [{"purpose": "account", "email": "vendor@example.com", "verified": false}],
     "delivery_failed": false
   }
   ```

   Display the existing-account verification prompt and OTP screen. A prior account
   email ownership timestamp does not bypass the fresh destination check. No login
   token is issued yet. Do not store the password while waiting for the OTP.
3. Use these POST endpoints, all under `/api/v2/seller/platform/verification/`:

   | Route suffix | JSON fields |
   | --- | --- |
   | `status` | `verification_token`, `platform` |
   | `resend` | `verification_token`, `platform` |
   | `confirm` | `verification_token`, `platform`, six-digit `code` |

   The challenge lasts twenty minutes; each code lasts ten minutes. Five failed
   attempts exhaust a code, resend waits sixty seconds, and starting a replacement
   challenge invalidates the older destination challenge. Registration/school OTPs
   cannot be used for platform confirmation. Wrong-platform, changed-email, banned,
   expired and replayed challenges are rejected. SMTP failures remain visible.
4. Successful confirmation automatically returns the existing seller login shape
   with the **same user ID**, `platform`, `code=platform_onboarding_required`,
   `onboarding_required=true`, `access_token`, `token_type=Bearer`, and `expires_at`.
   The current shop category in `user.business_category` is preserved; it does not
   become food after an account-email OTP.
5. Save the token and open separate shop onboarding. The one-hour token has only
   the `seller:onboarding:<platform>` ability. It permits GET `auth/user`, GET
   `auth/logout`, GET `seller/platform/onboarding-status`, and POST `seller/platform/onboarding-complete`. The last endpoint
   returns the destination `business_category`, source `existing_shop_category`,
   `platform`, and `onboarding_required=true`. Every other API request with that
   token (except onboarding completion) returns 403; it cannot access shop settings, orders, payments, or create
   food listings. It is never a vendor-dashboard authorization token.
6. After session expiry, password login with the same destination resumes the
   restricted onboarding session without another first-join OTP, provided the
   stored destination verification still matches the current account email.

7. Finish with POST `/api/v2/seller/platform/onboarding-complete`, using the restricted
   token as Bearer authorization. To create a shop send:

   ```json
   {"platform":"stufood","shop_name":"Campus Kitchen","address":"Campus gate","phone":"2348031230142"}
   ```

   Alternatively send `{"shop_id":2}` to select your own existing destination shop.
   The optional platform must match the token. Status now includes `account` (name,
   email, phone) and nullable `destination_shop` (id, name, address, phone). Required
   create fields are shop_name/address; phone defaults to account phone. School
   identity is inherited, not reassigned. An existing unverified student identity
   must be verified before creating a student destination shop.
8. Completion returns the normal seller login shape, `platform`, `shop_id` and
   `onboarding_required=false`. Store this full token, clear onboarding state and
   open the vendor dashboard. The server enforces its shop/category on seller API
   reads and writes. Completion retries select the same shop without overwriting it.
   Later platform password logins return full access directly. Admin business
   approval still controls customer visibility; email proof/activation does not
   publish the destination shop automatically.

Deploy both platform migrations through the existing Docker entrypoint's
`migrate:local --force` before releasing the client flow. The December 12 migration
adds verification state; `2026_12_21_000002_activate_seller_platform_shops.php` adds
activation, unique owner/category shops and order/payout shop links. It preserves
original sessions and backfills their explicit shop selection without rotating tokens.
Account addresses, support and notifications remain shared account data; shop
settings, listings, orders, commissions, balances and payout histories remain separate.

Native implementation is in `stufood-mobile/src/features/auth`: verification/resumed
login now leads to `/(auth)/shop-onboarding`, using an in-memory restricted token.
Only completion enters the normal auth store and opens tabs. After app termination,
log in again to resume. Existing-email registration directs the seller to Log in.
Local tests/exports do not establish SMTP delivery or on-device behavior. Verify
expired sessions, wrong codes/resends, retry after a lost response, separate shop
settings/orders/payouts, unapproved visibility and the original Stuqet session on a
deployed backend and physical/emulated device before release.

## Contract changelog — 2026-12-15

- Food carts introduced in `027f640` return `{result: true, food_cart: {groups, count}}`
  from GET/POST `/api/v2/carts`, rather than the legacy `{data, grand_total}` shop list.
  Send `listing_type=food` for the empty-food-cart shape. DELETE `/carts/{cart}` also
  returns the updated food cart. IDs on change/delete are cart-line IDs.
- POST `/carts/add` accepts top-level `id` (dish ID), `quantity`, `size`, `addons`,
  `note`, `delivery_option` and optional `replace`. Do not nest these fields under
  `food_selection`; that is server storage. POST `/carts/change-quantity` accepts
  `id`, optional `quantity` and optional `note`; it preserves size/add-ons.
- POST `/cart-summary` returns **422**, `code=use_food_cart` for food carts.
  Use GET `/carts` for items and GET `/checkout/preview` for authoritative totals.
- GET `/checkout/preview` requires `delivery_option=delivery|pickup|dine_in`;
  delivery also requires an owned `address_id`. Its response is the preview object
  directly (no `data` wrapper): vendor, itemCount, modes, mode, address, phone,
  subtotal, tax, deliveryFee, discount, total and payment_methods.
- POST `/order/store` for food requires `payment_type` and `delivery_option`, plus
  `address_id` for delivery and optional `note` (max 1000). Returns 201 with
  combined_order_id, order_ids and payment.required/status. Paystack requires the
  separate order-payment flow; creating an order does not prove online payment.
- Preview only offers Paystack when the gateway and its existing server secret are configured;
  wallet requires Wallet System; cash requires global Cash Payment and the shop's
  cash toggle. Wallet balance and provider availability are checked at payment.
  New shops start with cash off; the vendor opts in (`cash_on_delivery_status`).
  Existing shop choices are preserved. With Paystack unconfigured, a new kitchen has
  no payment method until it turns cash on.
- API customer registrations always require email proof, independently of the
  legacy web Email Verification switch. Unverified customers may browse; order
  creation returns **403**, `code=email_verification_required`. Signup includes
  `delivery_failed`; resend returns 503 `verification_delivery_failed` on mail error.
  This uses the already configured SMTP service; verify the existing delivery flow at release.
- Both category pickers use explicit `categories.listing_type=food` classification,
  including categories with no dishes. Admins classify categories; apps must pass
  `listing_type=food`. Existing food assignments are backfilled by the migration.
- Shop media is optional: no valid logo returns `null`; no valid banners returns
  `sliders: []`. Missing/deleted uploads are omitted. Apps must accept both values.
- Search suggestions accept `listing_type=food` and `school_id`. Short (<3 character)
  and unrelated product queries are excluded from food suggestions. Old raw search
  records are preserved for review, rather than deleted automatically.
- Seller platform joins use `/seller/platform/verification/{status,resend,confirm}`,
  `/seller/platform/onboarding-status`, and `platform_verification_required` (202).
  `/seller/platform-join/*` and `platform_join_required` are not implemented aliases.
  Confirmation returns restricted onboarding access; destination shop activation
  remains separate. See the existing-seller platform-join section above.
- Vendor policy: email proof opens vendor access; admins control shop visibility;
  dish approval follows `product_approve_by_admin`. Private shop settings expose
  registration_approved, shop_visibility_status and next_step. The legacy web
  seller-registration review switch is labeled separately in admin.

### Release checklist

1. Apply `2026_12_15_000001_add_category_listing_type_and_search_scope.php` before
   serving the new category/search code. Rebuild config/route/view caches as used
   by the deployment. Generate and check the OpenAPI spec with `docs:generate`.
2. Reuse the configured SMTP and exercise new customer signup, code resend/confirmation and
   order creation using a controlled test account. Existing verified customers
   keep their timestamps. Review historical auto-verified identities separately.
3. Confirm mobile clients handle 422 use_food_cart, optional shop media and the
   authoritative platform-verification paths. No mobile code is changed here.
4. Configure CUSTOMER_ANDROID_MIN_VERSION, CUSTOMER_IOS_MIN_VERSION,
   VENDOR_ANDROID_MIN_VERSION and VENDOR_IOS_MIN_VERSION for each release, then
   run `php artisan config:cache`. Choose actual supported versions with the app
   release owner; 1.0.0 in `.env.example` is a starting value.
5. Check the configured store currency, order, wallet, invoice and Paystack amounts
   with a controlled end-to-end order. Do not change live exchange rates through
   the fresh-install seeders. Paystack amounts are NGN minor units.

### Admin-managed minimum mobile versions

Admin → Update → Mobile Minimum Versions saves separate Customer Android,
Customer iOS, Vendor Android and Vendor iOS minimum versions. The existing
`GET /api/v2/get-app-version?app=customer|vendor&platform=android|ios` endpoint reads
these saved settings immediately after a save. Before an admin override exists,
it uses the existing `config/mobile.php` environment defaults. Versions use the
`major.minor.patch` format. The system release version remains a separate setting.
