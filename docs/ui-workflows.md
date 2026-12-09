# Stuqet UI workflows

Extracted from this repository on 10 November 2026. Vendor corresponds to the
`seller` role; delivery man corresponds to `delivery_boy`.

This is a source-code workflow extraction, not a browser-tested walkthrough.
Screens and routes can depend on settings, enabled add-ons, account verification,
and approval. Mobile client UI code is not present here; delivery API behavior is
used to explain the delivery workflow where web screens are missing.

## Customer

**Main journey:** Home → browse/search → listing details → cart → checkout →
payment → order confirmation → purchase history/order details → review.

| Stage | Screen and actions | Entry point |
| --- | --- | --- |
| Access | Register or sign in; complete verification when configured; recover forgotten password | `/users/registration`, `/users/login` |
| Discover | Browse categories, schools, sellers, deals, or search results; open a shop | `/`, `/search`, `/categories`, `/school/{school_slug}`, `/shop/{slug}` |
| Evaluate | View listing images, description, price, available options and reviews; food responses include availability information | `/product/{slug}` |
| Save/contact | Add to wishlist, follow a seller, use product queries or conversations where exposed | `/wishlists`, `/followed-seller`, `/product-queries`, `/conversations` |
| Cart | Select options, add items, change quantities, remove items | `/cart` |
| Checkout | Supply/select shipping address and billing details; choose configured delivery method; review totals, apply coupon, select payment, agree to terms and submit | `/checkout` |
| Payment | Complete the selected enabled gateway flow; handle cancellation/failure or retry eligible orders | `/checkout/payment`, order re-payment action |
| Confirmation | View order confirmation | `/checkout/order-confirmed` |
| After purchase | Open orders and details, inspect status, access invoice, cancel eligible orders, reorder, submit reviews | `/purchase_history`, `/purchase_history/details/{id}`, `/track-your-order` |
| Account | Manage profile, addresses, notifications and support tickets | `/dashboard`, `/profile`, `/addresses`, `/all-notifications`, `/support_ticket` |

Additional branches include digital purchases/downloads, wallet, customer listings,
packages, and library browsing/contribution/unlocking. Their visibility and access
depend on configuration and authentication. Guest checkout is represented in the
checkout code; availability depends on settings.

Checkout is one composed page with shipping, delivery, and payment sections.
The web payment template contains configurable online, wallet, COD and offline
branches. Do not assume the mobile payment restrictions apply to this web UI:
the documented mobile payment methods are Paystack and Flutterwave.

## Vendor / seller

**Main journey:** Register → provide personal/student/business information →
account/shop created → sign in → dashboard → create listing → manage orders →
review payments/withdrawals.

### Onboarding

1. Open shop registration (`/shops/create`), or its verification entry flow when
   registration verification is enabled.
2. **Personal:** name, email, phone, student/non-student selection, password and
   password confirmation.
3. **Student only:** select school and upload the front and back of school ID.
   Non-students skip this step.
4. **Business:** shop name, business category and address. Categories are food
   vendor, product vendor, and service renderer.
5. Submit. Registration stores a pending registration approval flag when the
   database column exists. Administrative approval and shop verification are
   distinct from filling out the registration form.
6. Sign in at `/seller/login`; enter `/seller/dashboard` subject to middleware.

### Daily operations

| Area | Screen sequence / actions | Entry point |
| --- | --- | --- |
| Listings | List → add/edit → enter category-specific fields → upload images → set pricing/options → save/publish; duplicate, feature, unpublish or delete as exposed | `/seller/products`, `/seller/product/create`, `/seller/product/{id}/edit` |
| Food | Basic details → availability schedule/stock → sizes/add-ons/combos → fulfillment/prep time → automatic/manual availability settings | Food listing editor; food mobile endpoints also documented in README |
| Services | Create/edit service information, school, service/pricing settings and allowed changes using the service-specific editor | Seller product create/edit routes |
| Orders | Order list → filter/open order → inspect items and customer information → update exposed delivery/payment statuses → invoice/export | `/seller/orders` |
| Shop | Update shop profile/settings and banners; submit verification information | `/seller/shop`, `/seller/shop/apply-for-verification` |
| Finance | Review payment history and commission; create withdrawal request and inspect its history | `/seller/payments`, `/seller/commission-history`, `/seller/money-withdraw-requests` |
| Communication | Read/reply to conversations and product queries; inspect reviews; create/reply to support tickets | `/seller/conversations`, `/seller/product-queries`, `/seller/product-reviews`, `/seller/support_ticket` |
| Account | Update profile/addresses, manage uploads and notifications | `/seller/profile`, `/seller/addresses`, `/seller/uploads`, `/seller/all-notification` |

The sidebar adapts listing terminology and sections to business category. Extra
features such as digital products, coupons, packages, refunds, wholesale, auction,
POS, GST and preorder are conditional; they are not required steps in every
vendor journey.

Food sizes/add-ons/combos are configuration records. Their presence does not
establish automatic option pricing at checkout. The README explicitly says the
food endpoints do not implement push/live order tracking or additional analytics.

## Delivery man

**Source-supported operational journey:** Sign in → delivery summary → assigned
orders → order details → picked up → on the way → delivered → earnings/history.

The status sequence below is the intended journey inferred from the available
status buckets, not evidence that the backend enforces each transition in order.

| Stage | UI purpose | Web route / supporting behavior |
| --- | --- | --- |
| Access | Sign in with delivery account | `/deliveryboy/login`; delivery login layout requires delivery add-on |
| Overview | See assigned, picked-up, on-the-way, completed/cancelled totals, collection and earnings | `/dashboard`; API `delivery-boy/dashboard-summary/{id}` |
| Assigned | Open an assigned order; inspect delivery details/items | `/assigned-deliveries`, `/delivery-boy/order-detail/{id}`; API assigned list includes pending/confirmed orders |
| Pickup | Mark/inspect picked-up orders | `/pickup-deliveries`; API status `picked_up` |
| Transit | Mark/inspect orders on the way | `/on-the-way-deliveries`; API status `on_the_way` |
| Completion | Mark delivered; move to completed history | `/completed-deliveries`; API status `delivered` |
| Exception | Request cancellation and inspect request/cancelled lists | `/cancel-request/{id}`, `/cancel-request-list`, `/cancelled-deliveries` |
| Outstanding | Inspect unfinished, non-cancelled deliveries | `/pending-deliveries` |
| Finance | Review collections and earnings | `/total-collections`, `/total-earnings`; API history/summary endpoints |
| Account | Maintain profile | `/profile` references delivery-specific profile view |

The API records delivery history on status changes. Delivered orders can accrue
commission under commission configuration. Its COD branch records collection
and marks payment paid; this legacy branch does not establish COD availability
in the current mobile checkout.

**Implementation gap:** `routes/delivery_boy.php` references
`App\Http\Controllers\DeliveryBoyController`, which is absent in this checkout.
`HomeController` references `delivery_boys.dashboard` and `delivery_boys.profile`,
but the `resources/views/delivery_boys` screens are also absent. Treat the delivery
web workflow as declared routes with incomplete screen/controller implementation.
The separate `Api/V2/DeliveryBoyController.php` is present.

## Cross-role handoff

Customer submits order → vendor sees/manages order → delivery assignment is made
through the delivery administration flow → delivery person updates fulfillment
status → customer checks order status → delivery earnings/collections are recorded.
Automatic dispatch, live maps, and a dedicated service booking/revision journey
are not established by this extraction.

## Source map

- `routes/web.php`: customer entry, discovery, checkout and account routes.
- `resources/views/frontend/checkout.blade.php`: composed checkout UI.
- `routes/seller.php` and `resources/views/seller/inc/seller_sidenav.blade.php`:
  vendor navigation and actions.
- `resources/views/auth/partials/seller_registration_wizard_form.blade.php` and
  `app/Http/Controllers/ShopController.php`: vendor onboarding and approval flag.
- `routes/delivery_boy.php`: declared delivery web routes and admin handoff.
- `routes/api.php` and `app/Http/Controllers/Api/V2/DeliveryBoyController.php`:
  delivery API lists, summaries and status handling.
- `app/Http/Controllers/HomeController.php`: role-specific dashboard/profile views.
- `README.md`: frontend access switch and mobile/food implementation limits.

`WEB_FRONTEND_STATUS=disable` blocks the storefront and these role web dashboards
with HTTP 503, while API endpoints remain available.
