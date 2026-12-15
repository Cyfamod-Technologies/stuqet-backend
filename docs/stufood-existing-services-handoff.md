# Stufood mobile: reuse existing backend services

Updated 2026-12-15. Use the existing countries/states/cities tables, address book,
configured SMTP transport and payment integration. These APIs already serve the
web profile; Stufood uses the same routes and account-owned records.

Base path: `/api/v2`. Send `Accept: application/json` and the configured `System-Key`.
For authenticated calls send `Authorization: Bearer <access_token>`. Keep SMTP and
payment credentials on the backend. Request/response examples are also in `/api/docs`.

## 1. Country → state → city (same as the web profile)

| Step | Existing GET endpoint | Response |
| --- | --- | --- |
| Countries | `/countries` | `{data: [{id, code, name, status}], success, status}` |
| States of selected country | `/states-by-country/{country_id}` | `{data: [{id, country_id, name}], success, status}` |
| Cities of selected state | `/cities-by-state/{state_id}` | `{data: [{id, state_id, country_id, name, cost}], success, status}` |
| Areas, when needed for customer delivery | `/areas-by-city/{city_id}` | `{data: [{id, city_id, name, cost}], success, status}` |

Lookups return active records from the existing catalogs. Optional `?name=` filters
by name. Use the returned IDs; do not hardcode Nigeria, Lagos or any numeric ID.
Changing country clears state and city; changing state clears city and area.
On edit, restore the saved IDs before loading dependent lists. Empty data means no
active locations under that parent; distinguish it from request failure.

## 2. Customer profile/delivery addresses

Use the customer's existing address book. Illustrative IDs below must be replaced
with IDs returned by the lookups.

```http
POST /api/v2/user/shipping/create
Authorization: Bearer <customer_token>
Content-Type: application/json
```

```json
{
  "label": "Campus",
  "address": "Main gate",
  "phone": "+2348000000000",
  "country_id": 41,
  "state_id": 51,
  "city_id": 61,
  "postal_code": ""
}
```

Returns `{result: true, id: <address_id>, message: ...}`. If areas-by-city returns
active areas, include `area_id` from that response. The server validates hierarchy.

| Action | Existing endpoint |
| --- | --- |
| List saved addresses | `GET /user/shipping/address` |
| Edit | `POST /user/shipping/update` (same fields plus `id`) |
| Default shipping | `POST /user/shipping/make_default` with `{id}` |
| Delete | `DELETE /user/shipping/{address_id}` |

List response: `data[]` contains `id`, `address`, `country_id`, `state_id`, `city_id`,
`area_id`, resolved `country_name`, `state_name`, `city_name`, `area_name`,
`postal_code`, `phone`, `set_default`, `set_billing` and `valid`.
Use `address_id` from this address book when requesting food delivery checkout.
Names are derived from existing relationships; address records store location IDs.

## 3. Vendor profile addresses (same endpoint as vendor web Profile → Address)

| Action | Existing endpoint |
| --- | --- |
| List | `GET /seller/addresses` |
| Create/edit | `POST /seller/addresses` |
| Delete | `POST /seller/addresses/destroy/{id}` |
| Set default | `POST /seller/addresses/set_default/{id}` |

Create/edit payload:

```json
{
  "address": "Shop pickup address",
  "phone": "+2348000000000",
  "country_id": 41,
  "state_id": 51,
  "city_id": 61
}
```

Omit `id` for create; include the owned address `id` for edit. The first vendor
address becomes default. List returns `{data: [...]}`; create/edit returns
`{result: true, data: {...}}`. Vendor response fields use `countryId`, `stateId`,
`cityId`, `country`, `state`, `city`, `phone`, `address`, `id`, `isDefault`.
Payload field names remain snake_case, matching the web profile contract.

Shop settings uses a separate existing free-text `shops.address` field through
`POST /seller/shop-update`. The structured profile address book remains available
through the endpoints above; saving it does not overwrite the shop address.

## 4. Email: existing SMTP and verification flows

Customer signup: `POST /auth/signup` with `name`, `register_by: "email"`,
`email_or_phone`, `password`, `password_confirmation` and optional `phone`.
The response includes `access_token`, `user.email_verified` and `delivery_failed`.
The backend sends the code through its existing mail notification/SMTP configuration.

| Customer action | Existing endpoint / payload |
| --- | --- |
| Resend email code | `GET /auth/resend_code` with customer Bearer token |
| Confirm email code | `POST /auth/confirm_code` with Bearer token and `{verification_code: "123456"}` |
| Refresh verified account state | `GET /auth/user` |

Check `result` as well as HTTP status when confirming. Resend delivery failure is
503 with `code: "verification_delivery_failed"`. A customer can browse before
verification; order creation returns 403 `email_verification_required` until verified.

Vendor registration already uses the shared seller flow:

- `POST /seller/shops/create` with `business_category: "food"` and the documented
  registration fields. Returns a verification challenge rather than a login token.
- `POST /seller/registration/verification/{status,resend,confirm}` using
  `verification_token`; resend/confirm also use `purpose: "account"|"school"`, and
  confirm uses a six-digit `code`. Students verify both email addresses.
- Final confirmation returns the existing seller login response and access token.

See [registration guide](01-platform-registration-guide.md) for existing-account
platform joins, school-domain validation and complete payloads.

## 5. Payments: existing gateway, wallet and cash integration

1. Add dishes through `POST /carts/add` and read `GET /carts` (food_cart).
2. Request `GET /checkout/preview?delivery_option=delivery&address_id=<saved_id>`;
   for pickup use `delivery_option=pickup` without an address.
3. Render the returned `payment_methods`. This reflects the existing configured
   gateway, wallet activation and global/shop cash settings. Do not hardcode a
   payment option or send credentials from mobile.
4. Create the food order:

```json
{
  "payment_type": "paystack",
  "delivery_option": "delivery",
  "address_id": 12,
  "note": "Call at the gate"
}
```

Send that body to `POST /order/store`. Response is 201 with `order_ids`,
`combined_order_id` and `payment: {required, status}`.

| Method | Existing mobile flow |
| --- | --- |
| Paystack | `POST /order/pay` with `{order_id: <order_ids[0]>, payment_type: "paystack"}`; open the returned `redirect_url` |
| Wallet | Choose `wallet` on order/store; the existing wallet payment flow checks balance, deducts and settles server-side |
| Cash | Choose `cash_on_delivery` on order/store; order stays unpaid until the existing cash collection process |
| Wallet recharge | `POST /wallet/recharge` with `{amount: 500, payment_type: "paystack"}`; open returned `redirect_url` |

The existing server redirect flow uses its configured Paystack secret key; no new
mobile public key is required for opening the returned checkout URL. The backend
converts NGN major units to provider minor units and reuses existing order settlement.

`GET /payment-types?mode=order` returns online gateway metadata as a raw array.
For a food checkout, `checkout/preview.payment_methods` is authoritative because it
also accounts for the selected shop, wallet and cash settings.

After browser payment, request `GET /orders/{id}/payment-status` until the server
reports `payment_status: "paid"`. Existing callback/webhook verification settles the
order. A browser success screen alone is not payment proof.

Food preview returns the saved address's `countryId`, `stateId`, `cityId`, `areaId`
and resolved `country`, `state`, `city`, `area` names. The order stores the same
location details in its existing shipping snapshot for admin and invoice display.

## Integration errors

- 401: expired/missing token; return to login.
- 403: role/access restriction or `email_verification_required`.
- 404: selected address/order does not belong to the signed-in account.
- 409 `different_vendor`: ask whether to replace the current food cart.
- 422: display field errors, unavailable payment/food, invalid location or low balance.
- 422 `use_food_cart` from cart-summary: use carts and checkout/preview for food totals.
- 502: payment provider initialization failed; allow retry.
- 503 `verification_delivery_failed`: email transport failed; allow resend retry.

These shared-service changes require no additional location tables or mail/payment
configuration. The previously added food-category/search migration is a separate
backlog change; it is not required to create a second catalog for Stufood.
