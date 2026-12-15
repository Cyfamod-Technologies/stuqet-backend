# Stufood backend backlog implementation — 2026-12-15

The existing country/state/city catalogs, SMTP and payment integration are already
available. Stufood reuses them. See the [mobile developer handoff](stufood-existing-services-handoff.md)
for exact routes and payloads. Location/currency seeders and imports below are
optional maintenance tools, not prerequisites for Stufood using existing data.

Code changes are local and have not been deployed. Production accounts, SMTP,
payment keys, prices and location catalogs have not been changed.

| Task | Implementation / remaining operational work |
| --- | --- |
| 00186 | Food summary returns 422 `use_food_cart`; legacy helpers return zero for missing stocks/products. Product summaries retain their contract. |
| 00187 | Configured payment methods only, with store enforcing the same list. Per owner decision, new food shops enable cash; existing flags remain untouched. |
| 00188 | Generated request/response examples for customer commerce and catalog; documented breaking cart shape and definitive platform-verification paths. |
| 00189 | Optional shop media resolves valid uploads/files; absent logo is null, banners empty. Global web placeholders are unchanged. |
| 00190 | Explicit category listing_type migration/backfill, admin create/edit controls and both food category pickers. Ops must classify/create the desired empty food categories. |
| 00192 | Admin food create/edit fields reuse existing seller controls, validation and normalization. New food dishes must be assigned to an existing active food seller; stock supports unlimited mode. |
| 00193 | Active checkbox on new cities/areas; DELETE + CSRF for deletion; repeatable CSV import; explicit 36-state + FCT seeder. Existing location records are used immediately; optional imports only extend coverage. State-field visibility remains governed by existing has_state. |
| 00194 | Fresh empty installs seed NGN at rate 1 and disable stale foreign rates. Databases with products/orders/wallet entries are skipped. Live currency conversion/reconciliation and gateway end-to-end testing remain operational work. |
| 00195 | Owner chose email proof → vendor access, admin shop verification → visibility, existing dish approval setting. Admin review switch is clearly labeled for legacy web. Shop-name search works with verification filters; approval column stays visible. Private settings show status/next step; model writes invalidate verified-seller cache. Existing notification channel is reused on the approval toggle. |
| 00196 | Owner chose existing dish approval setting. No forced approval configuration change; mobile copy should follow approved status/configuration. |
| 00197 | Customer API signup requires email proof; unverified order creation is blocked server-side, browsing allowed. Reuse the configured SMTP transport and smoke-test existing verification. No historic verification timestamps reset. |
| 00199 | Pending confirmed domains. Owner has no confirmed domains yet; none invented or seeded. Existing school-domain editor remains the input path. |
| 00200 | Escape handler null-checks searchContainer. Only one aiz-core.js asset exists. |
| 00201 | New seller shop phone copies normalized account phone. Existing empty phones are not silently backfilled. |
| 00202 | Four per-app/platform variables added to .env.example; endpoint and release checklist documented. Actual minimum versions and production config:cache remain release-owner tasks. |
| 00203 | Short/irrelevant food suggestions filtered; query scope recorded for new searches. Existing search rows retained for review instead of blanket deletion. |
| 00204 | Shop address and shop phone shown alongside saved user addresses. Optional area_id parity is not included. |

## Deploy and reference data

Apply the new schema before serving the new code:

```bash
php artisan migrate --path=database/migrations/2026_12_15_000001_add_category_listing_type_and_search_scope.php
php artisan docs:generate --check
```

Run the explicit states seeder only on the intended database; it activates Nigeria
and its states and preserves an existing FCT/Abuja record:

```bash
php artisan db:seed --class='Database\Seeders\NigeriaStatesSeeder'
```

Approved location CSV format (all four headers required; area may be empty):

```csv
country,state,city,area
Nigeria,Lagos,Ikeja,
```

```bash
php artisan locations:import /path/to/approved-locations.csv --activate
```

Rows match case-insensitive names within the existing parent hierarchy; the whole
import rolls back on invalid rows. Existing costs remain unchanged. Without
--activate, existing status is preserved and newly imported records are inactive.
No country IDs are hardcoded. School domains must be confirmed separately.

`NairaBaseSeeder` runs from the normal seeder only when products, orders and wallets
are empty. It does not relabel or convert a live store's existing amounts.

## Validation limits

Feature tests use isolated SQLite databases and fake mail/HTTP. Blade compilation
and JS syntax are checked. Live database/browser, SMTP inbox, device UI and gateway
settlement validation require the configured services. No mobile source is modified.

Final checks: 137 feature/unit tests passed (1,757 assertions), plus PHP/Blade
syntax, JS syntax and generated-spec freshness checks. The untouched starter
`ExampleTest` is excluded from that passing run: it expects homepage HTTP 200 while
the existing frontend access gate returns HTTP 503 in this configuration. The
full-suite run exposed that failure; dedicated frontend-gate tests pass.

Shared-service follow-up: the existing profile location endpoints and saved-address
IDs are covered through food checkout and Paystack initialization. Food order
shipping snapshots include the resolved country/state/city and customer details
needed by the existing admin/invoice views. Gateway discovery and initialization
share the same configured server-secret check. A targeted run passed 54 tests
(1,197 assertions); SMTP and gateway tests use fake transports. Generated shared
service contracts and developer handoff are updated. No production configuration
or data was changed.
