# Stuqet web QA follow-up — 21 December 2026

Changes are local, not deployed. The mobile app is unchanged. This report tracks
TSK 00204–00273 from the supplied QA attachment; it does not certify live-site fixes.

## Admin controls

- Website Setup → Footer: support email, phone, address and the new support-hours field.
- Website Setup → Pages: Terms, Privacy, Returns, Seller Policy, Support Policy and About content. The storefront reads the existing Page records and translations via `GET /api/v2/storefront/content/{page}`. HTML is sanitized; unpublished pages have an explicit unavailable state.
- SMTP Settings: verification/reset From Address and From Name persist in existing business settings, including hosts without a writable `.env`. SMTP credentials/transport remain the existing integration. Use a sender authorized by that provider.
- Existing app-store URL settings supply the app page's download links. Empty URLs do not produce fake store buttons.
- Existing countries/states/cities and category/brand/product media remain admin-managed.

Contact settings refresh on page mount/focus, with a one-minute stale interval.
Legal pages read current database content without a server content cache. No support
contact, legal policy or sender domain has been invented.

## Task disposition

| Tasks | Local implementation or remaining verification |
| --- | --- |
| 00204, 00226 | Upload uses configured local/cloud storage directly, validates image contents, sanitizes SVG, preserves bytes when optional optimization fails, cleans failed writes and returns a clear 503. Docker ensures upload directory ownership. Logo failure stays visible beside its field. Live root cause and persistence still require deployed logs/storage smoke test. |
| 00205–00208 | Store link uses customer origin; vendor error navigation/copy is contextual; registration terms/privacy link to customer policies; auth header uses responsive sizing. Mobile viewport QA remains. |
| 00209 | Product category tree excludes food/service and Demo categories; brand selector excludes Demo brands. |
| 00210–00211 | Recovery email stays in session storage, new-code flow retains it, direct reset without recovery state redirects to request a code. Successful verification saves the session and cancels/removes challenge queries. |
| 00212 | Structural hydration skeleton replaces initial full-screen loading. No measured first-load latency claim. |
| 00213–00221 | Password errors avoid duplicate strength text; logo/badge sizing, shorter Alerts label, currency decimals, server-timed OTP expiry/cooldown, brand case, conditional singular email wording, error punctuation, readable/deduplicated colour names. |
| 00222–00225 | Category slugs resolve to IDs/descendants and primary/pivot categories; real category counts; explicit product scope; seller campus shown only when present. |
| 00227–00228 | Relaxed draft validation/defaults on client and API; nullable draft category migration; publishing stays strict. Form warns on route change/browser unload when dirty. |
| 00229–00230, 00232 | Existing order API search/date parameters retained; developer note removed, filtered versus new-shop empty states distinguished, shorter search placeholder. Live date/search regression QA remains. |
| 00231, 00234 | Verification form prefills known profile/shop values; clearer labels/errors; internal admin wording removed. |
| 00233 | Existing shop meta description reused for optional About your shop; search title optional. No duplicate description column. |
| 00235 | Commission display follows existing activation and fixed/seller/category mode; no alternate commission calculation introduced. |
| 00236–00238 | Duplicate notification copy removed; common contextual email template/admin sender; setup completion checks actual name/address/logo. |
| 00239 | Customer uses canonical `/products/{slug}`; backend show resolves slug or ID, preserves legacy route, and applies listing scope. Deployment of both sides required. |
| 00240–00242 | Shop slug filtering, active discounted deal collections, rating threshold. Empty deals remain empty. Existing discount pricing retained. |
| 00243 | Contact/footer/legal pages read admin data as described above. Admin must publish real content. |
| 00244 | Seller CTAs go to vendor registration; app downloads use configured store URLs. |
| 00245–00246 | Facets endpoint provides brands/shops/counts/max price; shop cards use scoped product count. |
| 00247 | Invalid hardcoded category URLs replaced with valid category/search navigation. |
| 00248 | Guest auth callback already opens dialog synchronously before protected API work; follow-specific copy added. Reported 3–6 second delay needs browser profiling after deployment. |
| 00249, 00252 | Suggestions query scoped catalog data, deduplicate case-insensitively; empty search shows prompt; bounded typo fallback preserves base filters. No invented product suggestions. |
| 00250, 00254 | Prefer real API media; product cards have alt text and fallback. Missing actual media must be supplied in admin. |
| 00251, 00255–00257 | Stufood food copy, shared footer, shorter mobile labels, absent-campus badge hidden. Existing auth decoration already clips overflow; phone regression QA remains. |
| 00258 | Product feed hides explicit Demo/QA name prefixes; no destructive production cleanup. Review remaining sample shops/media/addresses in admin before release. |
| 00259–00260 | Brand/action/plural copy and follow prompt refined; category tab uses generic Category while data loads, then actual name, without exposing hash. |
| 00261–00263 | Product-scoped cart/checkout, reject food additions, recover/remove legacy owned food lines; campus uses seller data. Stufood cart contract retained. |
| 00264–00268 | Full address locality/postal code, transactional first-default, optional recipient prefilled from profile, stacked searchable location controls with keyboard selection and dependent IDs. Actual network latency remains unmeasured. |
| 00269 | Existing location catalog retained. No unsupported geography deletions/renames; admin must confirm/import authoritative data. |
| 00270–00273 | Specific empty states, existing account wishlist layout retained, wallet copy deduplicated, mutation success/error feedback and plurals corrected. |

## Release and validation

Deploy backend and both web builds together. Apply migrations before enabling new
address/draft fields (`php artisan migrate --force` through the existing deployment
workflow). Ensure configured object storage or local uploads persist across deploys.
No production data, SMTP delivery, payment or deployment was exercised here.

Local validation: 156 backend tests / 1,904 assertions on isolated SQLite with fake mail/HTTP; 30 frontend tests; lint; customer/vendor typechecks and production builds. The existing backend
ExampleTest expects the deliberately disabled legacy homepage to return 200; it is
excluded from the application regression run. Browser/device performance, 375px
layouts, real email delivery and production upload storage remain release checks.

## TSK 00274 — existing seller joins the food platform

Implemented locally in backend and `stufood-mobile`; no deployment/store submission
or live-device claim. Destination account-email proof is followed by a native shop
setup form, not the previous dead end. Resumed login opens the same form. Completion
creates/selects an owned destination shop on the same account and returns full
shop-bound access; the original shop/session remain intact. Existing-email signup
now points to Log in with the existing credentials.

The server binds selection to token abilities, validates exact-email proof, serializes
creation under a user-row lock and preserves destination settings on retries. It
constrains shop, listing, order/detail, refund, commission, payment and withdrawal
queries before route bindings. Public shop approval and food cart/checkout resolve
the matching category, so the original product shop's approval/bank/shipping values
do not carry over implicitly. Account addresses/support/notifications stay shared.

Deploy `2026_12_21_000002_activate_seller_platform_shops.php` through the existing
Docker `migrate:local --force` step before releasing the mobile flow. It links old
orders/payments/withdrawals and existing seller tokens to their original shop without
rotating tokens. Duplicate shops for one owner/category stop migration for explicit
resolution. New destination shops remain unapproved for customer visibility; food
shops start with cash enabled and existing shop cash choices remain unchanged.
Existing canonical student email ownership is reused, never reassigned.

Tests cover both join directions, original user/session preservation, incomplete
sessions, wrong-platform/foreign-shop selection, completion retries, changed email,
shop settings/listing/order/payment/withdrawal isolation, legacy migration ownership,
duplicate migration rejection, unapproved public visibility and food-cart attribution.
The complete API payload/response examples are in the generated OpenAPI and
`docs/mobile-api-reference.md`. Mobile formatting/lint/types and both Expo exports
were checked. Real OTP delivery, install/cold-start behavior and deployed database
migration remain release QA. Both mobile release records are Draft; no release was
submitted.

TSK 00274 local validation: 162 backend tests / 2,022 assertions passed (excluding
the existing legacy-homepage ExampleTest); the final commerce edits also passed
27 customer API tests / 239 assertions. Mobile format, lint, TypeScript and both
customer/vendor Expo exports passed. Existing Expo Router export-resolution warnings
used its file-resolution fallback; no native install or store build was performed.
