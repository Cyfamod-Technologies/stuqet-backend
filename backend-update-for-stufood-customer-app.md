# Backend changes needed for the Stuqet customer app

Work list for the backend so the customer app (and rider mode) can run on real
data. Sources: [mobile-api-reference.md](mobile-api-reference.md) (section 6.3),
the app's `TODO(backend)` markers in `stuqet-app/src/features/*/api.ts`, and a
code read of this repo. Each item has an id (`B-nn`) so it can be tracked in
tickets and PRs.

**Status of claims.** "Verified" means read in this repo's code. "Unverified"
means inferred and must be checked before building.

**Priority.** P0 = blocks the food flow or is a security hole. P1 = needed for
a complete customer app. P2 = polish, or can be deferred.

## 0. Ground rules the changes should follow

- **Food vs product is `products.listing_type`** (`food` = a dish; regular
  products are `null`/other). Verified: the column exists
  (`2026_04_01_000004_add_listing_type_and_school_to_products_table`) and the
  seller create payload sets `"listing_type": "food"`.
- Food details live in `products.food_meta` (JSON). Validated by
  `app/Support/FoodListingRules.php`: `short_description`, `ingredients`,
  `availability_mode`, `available_days`, `time_slots`, `stock_mode`, `sizes[{name,price}]`,
  `addons[{name,price}]`, `combo_deals[{title,description,price}]`,
  `delivery_options[delivery|pickup|dine_in]`, `prep_time_value`, `prep_time_unit`,
  `special_instructions`, `auto_time_based`, `auto_stock_based`, `manual_override`.
- Prefer **extending the existing `/api/v2` product, shop, cart and order
  endpoints** with food parameters and fields over adding a parallel `/food/*`
  API (decision already taken for the app). Keep old response keys; add new
  ones so the vendor app and web keep working.
- New or changed routes need a feature test in `tests/Feature` (see
  `SellerFoodApiTest.php` for the pattern) and an update to
  `docs/mobile-api-reference.md` and `resources/docs/openapi.json`.

---

## 1. Catalog: filtering and fields (P0)

### B-01 `listing_type` filter on public product lists (P0)

Verified: `ProductController@search` filters only `published`, `physical()`,
brand, category, name, price; `filter_products()` has no food or school
condition. Lists return 10 per page, so filtering in the app breaks paging.

Add optional query params, applied before `paginate()`:

| Param | Type | Behaviour |
| --- | --- | --- |
| `listing_type` | string | `food` returns only food listings; omitted keeps today's behaviour |
| `school_id` | int | only products whose `school_id` (or the seller shop's `school_id`) matches |
| `per_page` | int | default 10, max 50 |

Endpoints: `products/search`, `products/featured`, `products/best-seller`,
`products/todays-deal`, `products/category/{slug}`, `products/seller/{id}`,
`products/top-from-seller/{slug}`, `shops/products/{all,top,featured,new}/{id}`.

Also: add `price_low_to_high`/`price_high_to_low`/`top_rated`/`popularity` to
food (already supported by `sort_key`), and filter by delivery mode
(`delivery_option=delivery|pickup|dine_in` against `food_meta.delivery_options`)
and `available_now=1` (use `FoodAvailability`) so Home/Search can hide sold-out
dishes. Acceptance: with `listing_type=food` a page of 10 returns 10 food rows
(or fewer only on the last page).

### B-02 Replace raw SQL in search (P0, security)

Verified in `ProductController@search`: `orderByRaw('CASE WHEN name LIKE "'.$case1.'" ...')`
interpolates the user's `name`. Use bindings (`orderByRaw('CASE WHEN name LIKE ? THEN 1 ...', [$case1, $case2])`).
Same pattern in `blog-list` (`search`). Do this in the same PR as B-01.

### B-03 Expose school and shop summary on product resources (P0)

Verified: `Product` eager-loads `school`, but only `WishlistCollection` returns
it. Add to `ProductMiniCollection` and `ProductDetailCollection`:

```json
"school": { "id": 3, "name": "University of Lagos", "code": "UNILAG" },
"shop": { "id": 12, "slug": "mama-ngozi", "name": "Mama Ngozi's Kitchen", "logo": "https://…" },
"price_value": 2500,
"stroked_price_value": 2500
```

Reason: the app builds dish cards (vendor name/logo, price as a number) without
a second request per dish; prices today are formatted strings only.

### B-04 Food-ready shop (vendor) resource (P0)

Verified: `ShopCollection` returns only `id, slug, name, logo, rating, followers, is_following`.
`shops` table has `school_id` and `business_category` but no opening hours,
delivery fee, minimum order, ETA or offer columns (Verified from migrations).

Needed per vendor card/detail:

| Field | Source / proposal |
| --- | --- |
| `school` `{id,name,code}` | `shops.school_id` (exists) |
| `business_category` | exists; lets the app list only `food` shops |
| `cover` | first of `sliders` |
| `review_count` | `num_of_reviews` |
| `is_open`, `opens_label`, `opening_hours[]` | **new**: shop hours (columns or `shop_settings`); seller app needs a way to set them |
| `delivery_fee` | **new** shop setting (or computed by shipping rules, see B-08) |
| `min_order` | **new** shop setting |
| `prep_minutes` | computed: min/avg of the shop's food `prep_time_*` |
| `eta_minutes` | computed: `prep_minutes` + a delivery estimate (decision needed) |
| `modes[]` | union of food products' `delivery_options` |
| `offer` | **new** (optional): label for the active coupon/discount |
| `plates_enabled` | defer until plate feature (B-21) |

Params: `shops?school_id=&business_category=food&search=&page=`. Add the same
fields to `shops/details/{slug}`.

### B-05 Stop leaking private shop data (P0, security)

Verified: `ShopDetailsCollection` returns `email`, `bank_name`, `bank_acc_name`,
`bank_acc_no`, `bank_routing_no`, `admin_to_pay`, `sales`, `package_invalid_at`,
`seller_package`. These are public in `GET /shops/details/{slug}`.
Create a public `ShopPublicResource` (id, slug, name, logo, sliders, address,
description, rating, review_count, verified, school, food fields from B-04) and
keep the existing resource only for the authenticated seller
(`seller/shop/info`). Also lock down `GET /file-all` and `GET /business-settings`
(doc C.5) to what the app needs.

### B-06 Food categories (P1)

Verified: `CategoryController` and the `Category` model have no
`listing_type`/food flag (grep found none). The vendor app already notes the
tree still holds non-food categories. Add a `listing_type` (or `is_food`) to
categories, return it, and accept `?listing_type=food` on `categories`,
`categories/home`, `categories/top`, `categories/featured`, and
`seller/products/categories`. The Home screen also wants a round `image` per
category (`banner`/`icon` already exist; confirm which).

### B-07 Public dish detail by id and slug (P1)

`GET /products/{slug}/{user_id}` is the working detail route; `GET /products/{id}`
ignores the id (Verified in the earlier audit). Fix `products/{id}` to return
the detail resource, so the app can open a dish from a notification/order by id.
Return `food_meta` parsed (sizes/addons as arrays), `food_availability`,
`prep_time` label, `short_description`, `reviews` summary, `shop` summary (B-03).

---

## 2. Cart, checkout and orders (P0)

Verified: `carts/add` accepts `id`, `variant`, `quantity` (+ `user_id`,
`temp_user_id`); price comes from `CartUtility::get_price` using
`product_stocks`. `order/store` reads only `payment_type`, address from the cart
row, and the minimum-order setting. Nothing reads `food_meta.sizes`,
`addons`, `delivery_options` or availability in cart/order code (grep found
`food_meta` only in `ProductStockService`).

### B-08 Food cart lines: size, add-ons, note, mode (P0)

Extend `carts/add` and `carts/change-quantity`:

```json
{ "id": 42, "quantity": 2,
  "size": "Large",                       // must exist in food_meta.sizes
  "addons": ["Extra chicken"],           // each must exist in food_meta.addons
  "note": "No pepper",
  "delivery_option": "delivery" }        // must be in food_meta.delivery_options
```

Server rules: reject unknown size/add-on; **recompute the unit price on the
server** (size price replaces `unit_price`; add-ons are added; sizes are
absolute prices, e.g. Large 3500 vs base 2500); store the selection on the cart
row (new columns or JSON `food_selection`) and copy it into `order_details`;
enforce `FoodAvailability` (sold out, outside schedule, stock for
`stock_mode=limited`) with a clear error code; one vendor per cart unless
`replace=true` (return 409 `different_vendor`, see app TODO). Return the full
cart with per-line selection so the app does not need a follow-up call.
Unverified: whether modelling sizes as product variants would be simpler; the
code above assumes `food_meta` stays the source of truth.

### B-09 Cart and checkout authentication (P0, security)

Verified in the doc: `carts`, `cart-summary`, `carts/add`, coupon and
shipping endpoints take `user_id` from the body and are not behind
`auth:sanctum`. Move them behind `auth:sanctum`, derive the user from the
token, ignore body `user_id`, and drop the `cost_matrix`/`identity_matrix`
requirements (or document what they must contain; see B-15). Keep guest carts
only if product decides guests can order food (open question).

### B-10 Checkout preview and order creation (P0)

Add `GET checkout/preview?mode=&address_id=` (or extend `cart-summary`):
returns per-vendor subtotal, delivery fee, service fee, discount, total, and
which payment methods are allowed for that vendor (COD, wallet, card), plus
validation errors (closed, below min order, unavailable item).

`order/store` must accept `delivery_option` (stored on the order and visible in
seller and rider order resources), `note`, `address_id`, `payment_type`, and
return **`order_ids[]` as well as `combined_order_id`**, plus `payment`
(`redirect_url`/`reference` when online). Today the app has to call
`purchase-history` to find the new order ids before `order/pay`.

### B-11 Payment correctness (P0, security)

- `POST /paystack/success` has no key and no auth and marks orders paid or
  credits wallets without verifying with Paystack (doc C.1). Make it verify
  the reference against Paystack server-side (or remove it in favour of a
  signed webhook), and never trust `user_id`/`amount` from the client.
  `paystack/init` and `flutterwave/*` have the same trust issue.
- `order/store` with `payment_type=wallet` does not debit the wallet; a
  separate `order/pay` is required. Make `store` debit atomically, or document
  and enforce the two-step flow.
- Mobile return URL: Paystack redirects to the web customer URL
  (`CUSTOMER_APP_URL`). Add a configurable app deep link (e.g. `stuqet://pay/callback`)
  and a `GET orders/{id}/payment-status` the app can poll.

### B-12 Order list, detail, status timeline (P0)

Verified: `purchase-history*` return product-order shapes. Needed:

- `purchase-history?tab=active|past` (or `delivery_status[]`) with pagination.
- Detail with: `vendor` (id, name, logo, phone), `items[]` with
  size/add-ons/note/image, `delivery_option`, `address`, `payment_type`,
  `payment_status`, fee breakdown as **numbers**, `placed_at` ISO date.
- `timeline[]`: `{status, label, at}` for placed → accepted → preparing →
  ready → picked up → on the way → delivered/cancelled, using the existing
  `delivery_status` plus timestamps (add `status_history` if not stored).
- `cancel_reason` stored and returned (seller side has a TODO to store it).
- `order/cancel/{id}` and `re-order/{id}` are GETs that change state: add
  POST versions; `re-order` should return the filled cart.
- The seller order list shows `"on the way"` while its filters use
  `on_the_way`: pick one status spelling everywhere (doc E).

### B-13 Live tracking (P1)

App expects `tracking`: status steps, rider (name, phone, vehicle, photo) and a
map position. Today a rider is only assigned from the admin panel
(`assign_delivery_boy`). Needs: rider assignment (B-18), a rider location
update endpoint (`POST delivery-boy/location`), and `GET orders/{id}/tracking`
returning the last position + ETA. Defer the map position if location sharing is
not in the first release; steps + rider card alone are useful.

### B-14 Order chat and reviews (P1)

Verified in the doc: `chat/*` are shop-conversation endpoints with IDOR
problems (anyone can read/insert in any conversation). Needed:
`GET/POST orders/{id}/messages` between customer and vendor (and rider
optional), authorised so only the customer, that order's vendor and its rider
can use it; `POST orders/{id}/review` (`rating`, `comment`) tied to
`order_details.reviewed` (column exists, Verified), one per order. Existing
`reviews/submit` is per product.

---

## 3. Authentication and account (P0/P1)

### B-15 Login contract (P0)

Verified in the doc: customer `POST /auth/login` returns 401 "Identity matrix
error" unless `identity_matrix` is non-empty; `carts/add` demands
`cost_matrix`. The app does not send either. Decide: remove both checks, or
publish exactly what they must carry (and the app will send it). Prefer
removal; they provide no real security if any non-empty string passes.
Also: one sign-in that answers with the account type (customer / seller /
delivery_boy) so the app does not need to try customer, then rider (app TODO).

### B-16 Password reset contract (P0)

`confirm_reset` without `user_type` and email falls back to "find any user by
the 6-digit code" (doc B.2). Require `user_type` + `email_or_phone` on
`forget_request`, `confirm_reset`, `resend_code`, and reject otherwise. The app
will be changed to send them.

### B-17 Contact verification and signup (P1)

The approved design verifies email/phone **before** creating the account via
`POST /auth/verify-contact/send` and `/confirm` (missing). Today `auth/signup`
creates the account first and returns a token, then `confirm_code`. Pick one:
(a) add the pre-signup pair (returns a short-lived `verification_token` that
`auth/signup` requires), or (b) the app follows the real order. Also needed
for phone: SMS provider configured and `register_by=phone` tested. Social
login (Google/Apple) is a separate app TODO; check `mobile-api-reference.md`
for any existing social-login route before building one (not checked here).

### B-18 Customer profile: school, interests, address label (P1)

The app stores school and food interests only on the device
(`local-prefs.ts`) and expects `GET /food/profile`. Add to `auth/user` and
`profile/update`: `school_id`, `interests[]` (category ids), avatar. Address
(`user/shipping/*`): add `label` ("Hostel", "Home"), return the created address
id from `user/shipping/create`, and make delete a `DELETE`/POST instead of GET.
Fix `app_user_unbanned` running before `auth:sanctum` (500 instead of 401).

### B-19 Favourites (P1)

Verified routes exist: wishlist add/remove/check (`wishlists-*`, by slug) and
follow seller (`followed-seller/*`). They are state-changing GETs and use
different id types (slug vs id). Add POST toggle variants returning the new
state, a paginated `wishlists` list that includes `food_meta`/availability, and
a list of followed shops with the B-04 fields.

### B-20 Notifications for customers (P1)

Verified: `all-notification`, `unread-notifications`,
`notifications/mark-as-read` (GET), `notifications/bulk-delete`. Needed:
pagination, `POST` mark-as-read (ids or all), a documented `data` payload per
type (order status, promo, system) with `order_id` for deep links, and push
(FCM) on order status changes. `POST profile/update-device-token` exists
(Verified in doc). Fix the nested `data.data` shape in `unread-notifications`.

---

## 4. Rider mode (P1)

Real routes exist: `delivery-boy/dashboard-summary/{id}`, `deliveries/{tab}/{id}`,
`purchase-history-details/{id}`, `earning/{id}`, `collection/{id}`,
`change-delivery-status`.

### B-21 Rider ownership checks (P0, security)

Verified in the doc: the `{id}` in path/body is trusted; any user can change
any order's delivery status (which also marks COD orders paid) or read any
rider's earnings. Derive the rider from the token, ignore `{id}`, and check the
order is assigned to that rider.

### B-22 Rider onboarding and account (P1)

Missing: `POST delivery-boy/apply` (profile, vehicle, documents, payout),
`GET delivery-boy/application` (`none|pending|approved`), `GET delivery-boy/profile`,
`GET delivery-boy/banks`, `POST delivery-boy/bank/resolve` (Paystack account
name lookup, 404 when not found), `POST delivery-boy/payout`,
`GET/POST delivery-boy/notifications[/read]`, `PATCH delivery-boy/availability`
(app TODO), and document upload for riders (`file/upload` not wired for them).
Admin approval flow for applications.

### B-23 Rider order data (P1)

The rider screens need fields the product-order resource lacks:
`pickup_name`, `pickup_logo`, `dropoff_area`, `amount`, `date_label`,
`item_type`, `package_count`, `handling_tags[]`, `size`, `items[]`,
`handling_note`, and `pickup`/`dropoff` stops in `purchase-history-details`;
numeric `earning_amount`/`collection_amount`; `today_earning`,
`today_collection`, `yesterday_earning` in the dashboard. Store handling tags
on food products (vendor app TODO) and expose them. Also add rider
assignment (auto or vendor/admin) so orders actually reach riders.

---

## 5. Vendor-side items the customer app depends on (P1/P2)

- **B-24 Seller bank resolve**: `POST seller/bank/resolve` + bank list (Paystack
  secret must stay on the server). App has it behind a flag.
- **B-25 Seller support ticket path**: app calls `/seller/support-tickets…`;
  backend has `/seller/support/tickets…` with different field names. Pick one.
- **B-26 Seller product list**: server-side `published`, `featured`,
  `approved` filters and an `approved` field (app audit B5 / TODO in
  `seller-products/utils.ts`); fix the reviews list returning 1 item/page.
- **B-27 Create endpoints return the new id**: `seller/products/add`,
  `user/shipping/create`, `file/upload` (doc E).
- **B-28 Shop settings for food** (feeds B-04): opening hours, delivery fee,
  minimum order, accepting-orders switch in `seller/shop-update`.

## 6. Platform and conventions (P1/P2)

- **B-29 Unknown routes return HTTP 200** with `{"success": false, "status": 404}`.
  Return a real 404 (and fix `/get-app-version`, currently missing).
- **B-30 Envelopes and HTTP codes**: business errors as 4xx/422, one envelope
  (`data`, `meta`/`links` for pages, `message`), numeric money fields next to
  formatted ones, ISO 8601 dates, consistent snake_case, ids in paths (not
  slugs) where the app has the id.
- **B-31 State-changing GETs** (wishlist, follow, delete address/product/coupon/
  file, cancel order, mark read, re-order): add POST/DELETE and keep GET as
  deprecated aliases until the apps move.
- **B-32 Upload hardening**: base64 upload endpoints build a path from the client
  `filename`; sanitise. Add a reusable multipart upload for customers/riders.
- **B-33 Broken routes** (doc D): three product routes point to missing
  controller methods; wholesale create/update/destroy and POS use missing
  classes; `shops/products/all` uses undefined route names; `shops/brands`
  returns nothing. Fix or remove.
- **B-34 Authorization gaps** (doc C.4, C.8): IDOR on chat, seller coupon
  update, classified update, digital product edit/update/delete/download,
  `carts/change-quantity`, `DELETE carts/{id}`, POS endpoints; seller routes
  need role middleware and banned-seller checks.

## 7. Deferred

- **B-35 Build your plate** (`/food/plate-requests…`, `/seller/plate-*`): the
  app has the feature switched off. Spec is in `stuqet-app/docs/redesign/`.
- Legacy add-ons (auction, classified, wholesale, club points, digital
  products): decide whether to remove from the API surface.

---

## 8. Suggested delivery order

1. **PR 1 – catalog (B-01, B-02, B-03, B-05, B-06, B-07):** unblocks Home, Search,
   Menu, Dish, favourites browse.
2. **PR 2 – vendor fields (B-04, B-28):** vendor cards, open/closed, fees.
3. **PR 3 – cart and checkout (B-08, B-09, B-10, B-11):** the money path; do the
   Paystack verification fix first even if the rest slips.
4. **PR 4 – orders (B-12, B-14, B-20):** list/detail/timeline, chat, reviews,
   notifications.
5. **PR 5 – auth/account (B-15, B-16, B-17, B-18, B-19).**
6. **PR 6 – rider (B-21, B-22, B-23, B-13).**
7. **PR 7 – conventions and cleanup (B-29 – B-34).**

## 9. Open decisions for the product/backend owners

1. Guest checkout for food: allowed or not (drives B-09)?
2. Delivery fee model: per-vendor flat fee, distance based, or the existing
   shipping carriers (drives B-04/B-10)?
3. `eta_minutes`: shown from prep time only, or add a delivery estimate?
4. Payment methods for food: COD, wallet, Paystack only? Multi-vendor checkout
   in one transaction or one payment per order?
5. Sizes as `food_meta` selections (this doc) or as product variants?
6. Remove `identity_matrix`/`cost_matrix` (recommended) or keep and document?
7. Who assigns riders: automatic, vendor, or admin?
8. Pre-signup contact verification (design) or post-signup (current API)?
9. Mobile payment deep link scheme.

## 10. Findings from the customer-app integration pass

Source: the app integration run on branch `feat/customer-api-integration`
(per-screen table in `stuqet-app/docs/customer-api-integration.md`: 17
integrated, 14 partial, 4 blocked). None of it was run against a live backend,
so response shapes are from reading code. Items already covered above are
cross-referenced; the rest are new (`B-36` onward).

**What the app had to work around, and the item that removes the workaround**

| Workaround in the app today | Fix |
| --- | --- |
| Filters `listing_type === "food"` on the loaded page, so pages thin out | B-01 |
| No school on products/shops | B-03, B-04 |
| Vendor ETA and delivery fee hidden (null) because shops have none | B-04, B-28 |
| Sizes offered only when they match a stock variant; price from `food_meta.sizes` or `products/variant/price`; add-ons read but not offered | B-08 |
| Cart notes and add-ons not saved; the cart screen still shows a note box outside demo mode | B-08 |
| Checkout is delivery only | B-08, B-10 |
| Tracking shows order status only (no rider, ETA, map) | B-12, B-13 |
| Online payment opens Paystack in the browser; user must refresh Orders to see payment status | B-11 |
| School and food interests stored on the device only | B-18 |
| Contact verified after the account exists (editing the email on the code screen then fails as "taken") | B-17 |
| Rider application status derived from the account type | B-22 |
| Order chat, rider profile/banks/payout, plates, app version check blocked | B-14, B-22, B-35, B-29 |
| Customer login now sends a constant `identity_matrix` | B-15 |

**New items found during integration**

- **B-36 Fetch products and shops by id (P1).** Detail routes work by slug
  (`products/{slug}/{user_id}`, `shops/details/{slug}`) but shop products
  and many other routes use ids. The app remembers slugs from lists, so a cold
  deep link (notification, order, share link) to a dish or restaurant shows an
  error. Accept id or slug on both, and make `products/{id}` work (B-07).
- **B-37 Orders must include the shop (P1).** `purchase-history` and
  `purchase-history-details` do not return the shop id/slug/logo, so the app
  cannot link an order to its vendor, show the vendor in the list, or reorder
  with vendor context. Add `shop {id, slug, name, logo}` to the list and detail
  resources (extends B-12).
- **B-38 Coupons per vendor (P1).** `cart-summary` returns one coupon for the
  cart and the app shows it on the first vendor. For multi-vendor carts, return
  the coupon with its `shop_id`/`seller_id`, and return `coupon_code` as `""`
  (it can be `null` today).
- **B-39 Multi-vendor checkout without toggling selection (P1).** To check out
  one vendor the app calls `updateCartStatus` to select only that vendor's
  lines, places the order, then re-selects the rest. Racy and chatty. Accept
  `shop_id` (or `cart_ids[]`) on `cart-summary`, `shipping_cost`, `order/store`
  so one vendor can be checked out directly. Alternatively enforce one vendor
  per cart (B-08, 409 `different_vendor`) and drop this.
- **B-40 Address create/update contract (P1).** Create and update fail
  validation without `country_id`; the app now derives it from the chosen
  state. Either default the country (single-country platform) or document it as
  required. Also return the new address id (B-18) and a `label` column.
- **B-41 Password reset for riders by email (P1).** The customer email reset
  only finds customer accounts, so a rider resetting by email gets no code.
  Support `user_type=delivery_boy` (or decide riders use the legacy path).
- **B-42 Push token registration (P1).** The app does not register push tokens
  yet. `POST profile/update-device-token` exists; confirm it accepts customers
  and riders, and send FCM pushes for order status changes (B-20).
- **B-43 Payment status after Paystack (P1).** Beyond the deep link in B-11,
  the app needs `GET orders/{id}/payment-status` (or `payment_status` on the
  order detail with a short cache window) so it can poll instead of asking the
  user to refresh.
- **B-44 Paging for order history (P2).** The app reads only the first 4 pages
  of `purchase-history`. Return `meta.total`/`next` so it can stop correctly and
  support `tab=active|past` server-side (B-12).

**Doc accuracy.** The integration pass found no errors in
`mobile-api-reference.md`; the one nit is `cart-summary.coupon_code` being
`null` instead of `""` (B-38).

**Decisions the app team still needs from product**

1. Keep school/interests on the device until B-18 ships, or hide that
   onboarding step?
2. Hide the cart note box outside demo mode until B-08 ships?
3. Should riders reset passwords by email (B-41)?
4. Which signup order (B-17): the real API's account-first, or add the
   pre-signup contact verification the design assumes?
