# Customer account dashboard

The web customer dashboard lives in `stuqet-dashboard/app/routes/customer/account`.
Use existing v2 endpoints, Sanctum Bearer authentication, System-Key, models and
reference catalogs. This work does not modify Stufood mobile screens or implement
cross-platform account activation. Registration rules remain in
[the platform guide](01-platform-registration-guide.md).

| Page             | Endpoint(s) under `/api/v2`                                                                                                                               |
| ---------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Dashboard        | `GET profile/counters`, `GET wallet/balance`, `GET purchase-history`                                                                                      |
| Purchase history | `GET purchase-history`, `GET purchase-history-details/{id}`, `GET purchase-history-items/{id}`                                                            |
| Wishlist         | `GET wishlists`, `GET wishlists-add-product/{slug}`, `GET wishlists-remove-product/{slug}`                                                                |
| Followed sellers | `GET followed-seller`, `GET followed-seller/store/{shop_id}`, `GET followed-seller/remove/{shop_id}`                                                      |
| Addresses        | `GET user/shipping/address`, `POST user/shipping/create`, `POST user/shipping/update`, `POST user/shipping/make_default`, `GET user/shipping/delete/{id}` |
| Wallet           | `GET wallet/balance`, `GET wallet/history`, `POST wallet/recharge`                                                                                        |
| Coupons          | `GET coupon-list`                                                                                                                                         |
| My reviews       | `GET reviews/mine`, `POST reviews/submit`                                                                                                                 |
| Notifications    | `GET all-notification`, `GET notifications/mark-as-read`, `POST notifications/bulk-delete`                                                                |
| Support tickets  | `GET/POST support/tickets`, `GET support/tickets/{id}`, `POST support/tickets/{id}/reply`                                                                 |
| Manage profile   | `GET auth/user`, `POST profile/update`                                                                                                                    |

Purchase history retains its existing response fields and now includes shop metadata,
line items, product images/slugs, review eligibility, order notes and tracking codes.
The list is paginated and supports payment/delivery filters. `on_the_way` includes
`picked_up` items. Missing/deleted products have a safe placeholder. Printable web
invoices use the owned order detail; the PDF endpoint also checks ownership.
Reorder and refund actions use the existing endpoints and enforce ownership;
refund eligibility follows the existing add-on and refund window.

Followed sellers returns `shop_id`, `shop_slug`, `shop_name`, `shop_logo`,
`shop_rating`, and `shop_num_of_reviews`, with counts/verification metadata.
Do not map it as the ordinary shop directory response. Follow/unfollow invalidates
all customer shop queries. Shop detail and followed-seller queries refresh on
mount/focus. The seller private shop response includes its saved follower count,
shown on the seller dashboard. The lightweight seller `dashboard/dashboard-counters`
endpoint refreshes counts on focus and every fifteen seconds; it does not reload
shop settings or serialize product rows. Followed sellers and coupons
are fetched through all paginator pages. Coupons are currently the active public
coupon catalog, not a new personal coupon entitlement system.

Addresses save existing country/state/city/area IDs. The backend validates the
hierarchy and ownership. Area selection uses `GET areas-by-city/{city_id}` and
is required when a city has configured active areas. Do not save free-text area
names or add duplicate location columns. Default shipping and billing flags are
separate. Changing defaults is serialized per account.

`auth/user` adds `email_verified` and `avatar_url` while preserving the existing
raw profile fields; verification codes are omitted. The account layout refreshes
this profile into the local session. Password changes require `current_password`,
`password` and `password_confirmation`, validate the current password, and revoke
other API tokens while preserving the current device.

Notifications preserve unread state when listed. Mark-all-read is explicit.
Bulk deletion accepts an array of IDs (and legacy JSON strings) and is scoped to
the current account. Reviews include the customer's written reviews and delivered
products still awaiting a review, once per product. Submission validates rating,
purchase eligibility and duplicate reviews.

Customer support uses the existing `tickets` and `ticket_replies` tables and admin
support workflow. Categories are encoded as `[orders]`, `[payments]`, `[account]`
or `[other]` at the beginning of the existing subject; the customer response
separates that prefix. Existing unprefixed tickets use `other`. Initial messages
and replies are plaintext, and all reads/writes are owned by the current user.

## Wallet and order payments

`POST wallet/recharge` accepts `{amount, payment_type: "paystack"}`. The allowed
range is ₦500–₦500,000. `POST order/pay` accepts
`{order_id, payment_type: "wallet" | "paystack"}`; the backend reads the owned
order amount rather than trusting a client amount. Paid/cancelled orders and
insufficient balances are rejected. Wallet repayments debit once under database
locks, record a negative row in the existing wallets table, and use the existing
order settlement/commission behavior. History returns positive display amounts
with an explicit `type` of `credit` or `debit`. Legacy balance changes without a
wallet row are not reconstructed into historical transactions.

Paystack initialization returns `{result: true, redirect_url}`. The frontend opens
the provider URL; initialization alone does not credit the wallet or pay an order.
The implementation follows the [Paystack transaction API](https://paystack.com/docs/api/transaction/).
Configure:

- The existing Paystack payment method as active in the admin dashboard.
- `PAYSTACK_SECRET_KEY` through the existing backend configuration.
- `CUSTOMER_APP_URL` as the customer web origin (local default `http://localhost:5100`).
- Backend `APP_URL` as a URL reachable by the provider for live callbacks/webhooks.
- Paystack webhook URL: `/api/v2/customer-payments/paystack/webhook` on that backend origin.

The callback is `/api/v2/customer-payments/paystack/callback`. These two provider
routes do not require System-Key or a browser Bearer token. Webhooks require a
valid Paystack signature; callback and webhook settlement both verify the reference,
NGN currency, amount and server-signed intent metadata with Paystack server-side.
Wallet credits are serialized per account and deduplicated by provider reference
persisted in `wallets.payment_details`; paid orders are not settled again. Do not
replace this with a client-submitted success flag or route it through the legacy
mobile `paystack/success` endpoint. The webhook ignores unrelated payment metadata.
Callbacks return to the configured customer wallet/order page.

Automated account tests use isolated SQLite databases, fake notifications and
mocked provider responses. They do not place live charges. New backend changes
must also run `php artisan docs:generate` and its `--check` mode.
