# Backend changes needed for the Stuqet vendor app

> Implementation update: vendor cancellation now permits any open food order, with
> an enum reason and an optional note up to 240 characters. Existing-seller platform
> OTP returns a restricted onboarding session and preserves the source shop. Per
> the owner clarification, separate food-shop onboarding is required afterward;
> automatic shop creation/full activation is not included. See
> [the backend handoff](docs/mobile-api-reference.md#existing-seller-platform-join-v2).
> Mobile source is untouched.

Work list for the backend so the vendor (seller) app can run fully on the real
API. Sources: the vendor audit in `stuqet-app` on branch
`feat/vendor-api-integration` (inventory in `stuqet-app/docs/vendor-api-integration.md`),
[mobile-api-reference.md](mobile-api-reference.md) section 5 and 6.3, the app's
`TODO(backend)` markers in `src/features/seller-*`, and a read of this repo.
Companion to [backend-changes-for-customer-app.md](backend-changes-for-customer-app.md);
ids here are `V-nn` so they do not collide with its `B-nn`.

**Status of claims.**

- **Verified** = I read the cited code in this repo while writing this document.
- **Audit** = reported by the app audit (which read the code) and not re-read
  by me. Check these before building.
- Nothing here was exercised against a running server: there was no System-Key
  and no database. Response shapes are read from code, not captured.

**Priority.** P0 = security hole or blocks the vendor launch. P1 = needed for a
complete vendor app. P2 = polish, or can wait.

## 0. Ground rules

- The vendor app already calls the real `/api/v2/seller/*` routes. Most items
  below are bugs, missing fields or validation mismatches in routes that exist,
  not new features. Keep old response keys; add new ones.
- Keep `business_category` in mind on every seller change: Stufood = `food`,
  Stuqet = `product` ([01-platform-registration-guide.md](01-platform-registration-guide.md)).
- Every changed route needs a feature test (pattern: `tests/Feature/SellerFoodApiTest.php`)
  and an update to `docs/mobile-api-reference.md` and `resources/docs/openapi.json`.
- Errors: the app understands Laravel 422 `{message, errors}` and the legacy
  HTTP 200 `{result:false, message}`. New code should use real status codes.

---

## 1. Security (P0)

### V-19 Seller routes have no role check (P0)

Verified: `routes/api_seller.php` wraps the whole group in `auth:sanctum` only.
`OrderController::updateStatus` checks `user_type === 'seller'` and not banned
itself, but the Audit lists other handlers with no check: `sales_stat`,
`category_wise_products`, `top_12_products`, `package` (500 when the seller has
no package, `ShopController.php:178-189`), product `duplicate` and `destroy`,
conversations, coupons, file index.

Change: add a middleware (for example `seller.active`) that aborts 403 unless
`user_type === 'seller'` and not banned, and apply it to the whole seller group.
Then the per-controller checks become redundant. Acceptance: a customer token
gets 403 on every `/seller/*` route.

### V-10 Conversation reply posts into any conversation (P0)

Verified: `Seller/ConversationController@send_message_to_customer` does
`Conversation::find($request->conversation_id)->where("receiver_id", auth()->user()->id)->first()`.
`find()` returns a model, and `->where(...)` on it starts a **new query over all
conversations**, so the check only asks "does this seller receive any
conversation" and then writes the message into the **requested** conversation id.
An unknown id calls `->where` on `null` and returns a 500. Also (Audit):
`index` 500s if the `conversation_system` setting row is missing (`:22`).

Change: `Conversation::where('id', $id)->where('receiver_id', auth()->id())->firstOrFail()`,
and treat a missing setting as disabled. Add a test where seller B posts to
seller A's conversation and gets 404.

### V-12 Legacy password reset can be brute-forced (P0)

Verified: in `PasswordResetController` the phone path finds the user with
`User::where('phone', ...)` on the request step, and the confirm step looks the
user up by `verification_code` alone (`where('verification_code', ...)`,
scoped by `user_type`/email only when `user_type === 'seller'`). A 6-digit code
with no attempt limit and no identifier on the phone path can be guessed and it
resets whichever account holds that code, of any role. (The Audit also reports
no throttle on the route.)

Change: require the identifier (phone or email) and `user_type` on confirm for
every path, look the user up by identifier first and compare the code second,
and add attempt limits and expiry like `CustomerPasswordReset`. The app already
sends `user_type=seller`, `email_or_phone` and `password_confirmation` for email.

### V-20 Data exposure: settings by key and upload path traversal (P0)

Verified:

- `ConfigController@business_settings` returns any `BusinessSetting` whose
  `type` is in the request's `keys`, with no whitelist. The vendor app uses it
  only to read the commission rate. Change: whitelist the keys the apps need,
  or add `commission_rate` to `GET /seller/shop/info` and stop the app using it.
- `FileController` (`/file/image-upload`) builds the path as
  `public_path('uploads/all') . "/$request->filename"` and `file_put_contents`
  it with base64 data from the request. `../` in `filename` writes outside the
  folder, and any extension is accepted. Change: ignore the client filename,
  generate one, check the decoded bytes are an image, and cap the size.

### V-22 Coupon update has no ownership check (P0, not used by the app)

Verified: `Seller/CouponController@update(CouponRequest $request, Coupon $coupon)`
binds the coupon by id and updates it; nothing checks `$coupon->user_id`. Any
seller can edit any coupon. Scope by `user_id` (route model binding with a
scope, or `abort_unless`). Check `destroy` and `edit` the same way.

### V-18 Verification form is unvalidated (P0)

Audit: `ShopController@store_verify_info` has no validation and no seller
check, can be re-submitted after approval, and a missing file gives a 500
(`:294`); `getVerifyForm` 500s if the setting is missing (`:267-271`).
Change: a FormRequest built from the form definition, `abort_unless` seller,
refuse when already approved, return 422s.

---

## 2. Authentication and account (P0/P1)

### V-24 Stuqet vs Stufood: the vendor app cannot tell a food shop from a product shop (P0, product decision)

Audit: seller login does not check `shops.business_category`
(`AuthController.php:188-194`) and no resource exposes it. A Stuqet product
seller who signs into the Stufood vendor app sees an empty food menu, and
add-dish would create food under a product shop (`ApiSellerProductRequest`
defaults to the shop's category but accepts `listing_type=food`).

Change: return `business_category` (plus `student_status`, `school_id`) on
`GET /seller/shop/info` and on the login response; decide what the food app does
with a `product` shop (block, or onboard as in the registration guide); and make
`products/add` reject `listing_type=food` on a `product` shop (and the reverse).
This follows the documented rule that first onboarding to the other platform
needs fresh email verification bound to that platform; per-platform activation
is not implemented yet. See open decision 2.

### V-11 Seller phone login never matches when a country code was used (P1)

Verified: registration stores `' '.$country_code.digits` (a leading space,
`ShopController.php:233`); login matches `phone` exactly
(`AuthController.php:189-193`, `orWhere('phone', $req_email)`). A seller who
registered with a country code cannot sign in by phone unless they type the
leading space. Change: normalise the stored number (trim, digits only, one
format) and normalise the lookup the same way. Needs a one-off data migration.

### V-08 `GET /get-app-version` is missing (P1)

Audit: the app calls it for the force-update check and expects `{version}`
(public, no auth). It fails open today. Add it (config value per platform).

### V-26 Notification payloads are undocumented (P2)

Audit: the app reads `order_id`, `order_code`, `status`, `name` from the
notification `data`, but there is no documented key set per notification type.
Document it and add `order_id` to every order notification so the app can deep
link. (The app now marks items read via `GET /notifications/mark-as-read`;
`all-notification` does not mark read.)

---

## 3. Orders (P1)

### V-07 Cancel reason is accepted by the app and ignored by the server (P1)

Verified: `OrderController::updateStatus` validates only `order_id` and
`status`. The app sends `cancel_reason` and `cancel_note` with
`status=cancelled`. **Decided: a vendor may cancel freely, and must give a
reason.** Change: validate (`cancel_reason` required when `status=cancelled`, a
short enum plus an optional `cancel_note`, max 240), store on the order, notify
the customer, expose on the customer order detail. App cleanup: remove the TODO in `seller-orders/api.ts`.

### V-21 No transition rules, and two spellings of the same status (P1)

Verified: `updateStatus` only blocks changes to a cancelled order or a delivered
order; any other jump is allowed (`pending -> delivered`).
Audit: the seller order **list** returns `"on the way"` with spaces
(`OrderCollection.php:28`) while filters and the detail use `on_the_way`.

Change: define the allowed graph
(`pending -> confirmed -> ready_to_deliver -> picked_up -> on_the_way -> delivered`,
`cancelled` from any state that is not `delivered` or already `cancelled`:
decided, vendors cancel freely) and reject the rest with 422; use the
underscore form everywhere. The app handles `ready_to_deliver` now.

### V-25 `sales-stat` is not earnings (P2)

Verified: `ShopController@sales_stat` sums `grand_total` of delivered orders
created in the last 7 days, grouped by **creation** date with MySQL
`DATE_FORMAT`, then matches against PHP `date()` labels (possible timezone
mismatch), and it sums the order total, not the seller's earnings after
commission. Change: group by delivery date, in the app timezone, return seller
earnings, and add a seller check (V-19).

---

## 4. Products and food (P0/P1)

### V-16 A seller edit wipes admin flags and bypasses approval (P1)

Verified: `ProductService::update` sets `cash_on_delivery`, `featured` and
`todays_deal` to 0 whenever the request omits them (`ProductService.php:250-258`).
Audit: it never re-applies `product_approve_by_admin`, so an approved item can be
changed freely; it replaces stock rows and blanks tags when absent.

The app's new edit-dish screen posts the full payload, but the server should not
depend on that. Change: a partial update for the seller API (only the keys
present) and never touch `featured`/`todays_deal` from a seller.

**Decided: no admin re-approval after an edit.** Verified: `ProductService::update`
(`:211-404`) never reads or writes `approved`; only `store` (`:55-59`) and
`storeOrUpdateDraft` (`:809-812`) set it, from the `product_approve_by_admin`
setting. New dishes keep that behaviour; edits stay free. Do not add an
approval step for Stufood. (Earlier drafts of this item asked for one.)

### V-13 Categories include non-food (P1)

Verified: `Seller/ProductController@getCategory` returns every top-level,
non-digital category with its children. Change: `?listing_type=food` (or a
`is_food` flag on categories). App workaround: filter in the app
(TODO in `seller-products/types.ts`); delete it when fixed.

### V-14 Handling tags are dropped (P1)

Audit: the app sends `food_meta.handling_tags` (how riders carry the food:
`hot|cold|liquid|upright|fragile|heavy|bulky|dry`) and
`ProductService::normalizeFoodMeta` discards it (`ProductService.php:464-491`).
Verified: `normalizeFoodMeta` exists at line 405 and no handling-tag code is in
the file. Change: allow and store the enum in `food_meta`, return it on products
and on the rider's delivery. App note: the edit form defaults to `["hot"]` when
none is stored.

### V-15 Menu list has no useful filters (P2)

Audit: `products/all` accepts only `listing_type`, `search` and `page`
(`ProductController.php:60`). Add `published`, `availability`
(`sold_out|scheduled|always`) and per-filter counts. App workaround: filtering on
the loaded pages (`menu-screen.tsx`); delete when fixed.

### V-17 Create does not return the new product id (P2)

Audit: `products/add` answers `{result, message}` only (`ProductController.php:153`).
Return `data.id` (and the product), so the app can open it or upload photos
against it.

### V-23 Seller product reviews paginate at 1 per page (P2)

Audit: `ProductController.php:349`. Use the same page size as other lists.

---

## 5. Money and payout (P1)

### V-01 Bank account name resolve (P1)

App expects `POST /seller/bank/resolve {bank_code, account_number}` ->
`{result:true, data:{account_name}}`; not found as 4xx or `result:false`.
Missing today (Audit). Change: a Paystack `/bank/resolve` proxy, throttled,
seller-only. App workaround: flag `EXPO_PUBLIC_ENABLE_ACCOUNT_RESOLVE` is off and
the seller types the name; delete the flag when shipped.

### V-02 Bank list (P1)

App expects `GET /seller/banks` -> `{data:[{name, code}]}`. Missing today
(Audit). Serve Paystack `/bank`, cached. App workaround: constant
`seller-account/banks.ts`; delete when shipped.

### V-03 Bank details are saved unverified (P1)

Audit: `shop-update` stores the bank fields unverified
(`SettingsController.php:57-71`) and payouts are manual (`payment-history`).
**Decided: bank details must be verified before a withdrawal.** Change: store a
`bank_verified` flag and the resolved account name from V-01 (reset the flag
whenever the bank code or account number changes), return `bank_verified` on
`GET /seller/shop/info`, and reject `POST /seller/withdraw` with 422 until it is
true. The app reads `bank_verified` and only blocks the withdraw screen when it
is explicitly `false`, so it keeps working before this ships. (The app now sends no
`bank_routing_no`: the server validates it as an integer, so stored values like
"058" were rejected.)

---

## 6. Messages and support (P1/P2)

### V-09 Conversations have no unread state or pagination (P2)

Audit: `ConversationResource` has no unread flag; `showMessages`
(`ConversationController.php:68-77`) does not set `receiver_viewed`; lists are
not paginated. Change: add `is_seen`, `last_message_at`, mark messages viewed
when opened, paginate. App workaround: local `read-store.ts`.

### V-04 Ticket attachments (P2)

App expects `attachments` (comma-separated upload ids) on
`POST /seller/support/tickets` and `/{id}/reply`, and `replies[].attachments: string[]`
on show. Today the controller is text only (`SupportTicketController.php:31-66`)
and `reply` is required, min 2. Change: columns plus validation of the seller's
own image uploads. App workaround: flag `EXPO_PUBLIC_ENABLE_TICKET_PHOTOS` off;
remove it when shipped.

### V-05 Ticket code and pagination (P2)

Audit: no public ticket code (the app shows `#id`) and the list is unpaginated
(`SupportTicketController.php:24-28`). Return `code`, paginate.

---

## 7. Deferred

### V-06 Plate requests (blocked, feature off)

The "Build your plate" seller side has no backend. App expects (shapes in
`seller-plates/types.ts`):

- `GET /seller/plate-requests`, `GET /seller/plate-requests/{id}`
- `POST /seller/plate-requests/{id}/accept`, `POST .../decline {reason, item_ids, note}`
- `GET|POST|PUT|DELETE /seller/plate-items[/{id}]`
- `GET|PUT /seller/plate-settings`

Same decision as the customer doc (deferred plates). App workaround:
`EXPO_PUBLIC_ENABLE_PLATE_REQUESTS` off and `PLATE_API_SOURCE="mock"`. Do not
build until the customer side is designed.

---

## 8. Suggested PR order

1. **Security PR** (V-19, V-10, V-12, V-20, V-22, V-18): small, independent,
   ship first. Each needs a negative test.
2. **Platform identity** (V-24, V-11, V-08): `business_category` on shop/info and
   login, phone normalisation, app-version route, and the platform-join flow in
   V-24 (decision 2).
3. **Orders** (V-07, V-21): cancel reason, transition graph, one spelling.
4. **Products and food** (V-16, V-13, V-14, V-15, V-17, V-23): partial update,
   food categories, handling tags, list filters, id on create.
5. **Money** (V-01, V-02, V-03, V-25): bank list and resolve, verified flag,
   better stats.
6. **Messages and support** (V-09, V-04, V-05, V-26): unread, attachments,
   ticket code, notification payload docs.
7. **Plates** (V-06): only after design.

## 9. Decisions taken by the product owner (2026-12-12)

| # | Question | Decision | Where it lands |
| --- | --- | --- | --- |
| 1 | Native shop registration in the vendor app? | **Yes**, native. The backend route already exists (`POST /seller/shops/create`); no backend change needed beyond V-24, V-11, V-18. | App |
| 2 | A Stuqet product seller signs up (or logs in) on Stufood | Show "you already have a Stuqet account, verify to log in". **Verify** emails an OTP to the account email, an OTP screen follows, and a correct code logs them in automatically. | V-24 (backend work), app UI |
| 3 | Do food edits need admin re-approval? | **No.** Edits do not need approval today, so none is added for Stufood. | V-16 |
| 4 | Bank details verified before withdrawals? | **Yes.** | V-01, V-03 |
| 5 | Can vendors cancel freely, with a reason? | **Yes**, free to cancel any open order, reason required. | V-07, V-21 |
| 6 | Google/Apple sign-in buttons | **Stay visible** with a "coming soon" toast. No backend work. | App |
| 7 | Fingerprint / biometric sign-in | **Not wanted anywhere on the platform.** No backend work and no new app work. The app already contains fingerprint screens from before; whether to remove them is a separate, pending decision. | n/a |

## 10. Already fixed in the app (for reference, no backend work)

These were app-side mismatches; the app now matches the backend as it is today.
Do not change the backend behaviour below without telling the app.

| Area | What was wrong | What the backend does (keep it) |
| --- | --- | --- |
| Login, unconfirmed registration email | The app saved `undefined` as the token | HTTP 202 `{code:"verification_required", verification_token, emails[]}`; then `/seller/registration/verification/confirm\|resend\|status` |
| Suspended / under review | Classified by message text | 401 with `code` `suspended` / `under_review` |
| Password reset by email | Missing `user_type` | Sends `user_type=seller`, `email_or_phone`, `password_confirmation` |
| Order status `ready_to_deliver` | Showed as "Pending" | Valid delivery status on list, detail and update |
| Withdraw limits | Used `admin_to_pay` | Uses `available_balance` and `minimum_withdrawal` from shop/info; note max 240 chars |
| Notifications read state | Assumed `all-notification` marks read | `read_at` decides unread; `GET /notifications/mark-as-read` clears |
| Support tickets | Wrong path `/seller/support-tickets` | `/seller/support/tickets`, `/{id}`, `/{id}/reply` (string ids, `d-m-Y` dates, `replies[].mine`) |
| Shop profile save | Re-sent sliders and meta, 422 on unowned sliders | Partial `shop-update`: name, address, phone, changed logo only |
| Edit dish | Did not exist in the app | `GET products/edit/{id}`, `POST products/update/{id}` with the full payload |

## 11. Not verified

- No live request was made. The 202 challenge shape, 422 bodies, throttles and
  every response shape are read from code only.
- Items marked **Audit** were not re-read for this document.
- Email delivery, Paystack/payout, push, S3 upload, the `conversation_system`
  setting and the `product_approve_by_admin` / `seller_subscription` add-on
  paths were not exercised by anyone.
