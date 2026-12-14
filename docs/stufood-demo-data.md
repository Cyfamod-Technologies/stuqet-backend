# Local Stufood demo data

Start the configured MariaDB service and apply the application's existing migrations first.
From the backend directory, run:

```bash
composer dump-autoload --no-scripts
STUFOOD_DEMO_PASSWORD='StufoodDemo!2026' php artisan db:seed --class='Database\Seeders\StufoodDemoSeeder'
```

This explicit seeder only runs in local/testing environments. It is not part of the
normal database seeder. No email is sent. It creates an email-verified, approved,
non-student seller fixture; business verification remains unapproved.

- Login email: `stufood.demo@example.test`
- Initial password: the `STUFOOD_DEMO_PASSWORD` value supplied on the first run
- Shop: **Stufood Demo Kitchen** (`business_category=food`)
- Seller login: `POST /api/v2/auth/login`, with `login_by=email`,
  `user_type=seller`, `platform=stufood`, email and password
- Eight published, approved food listings: jollof rice/chicken (3500), fried
  rice/turkey (4500), amala/ewedu (2500), beans/plantain (2000), shawarma (3000),
  zobo (700), small chops (2500), breakfast omelette (1800). Prices use the
  configured store currency.
- Small chops is sold out; breakfast is available 07:00–11:00 daily in the backend
  application timezone; zobo has unlimited stock. The other five items are available.
- Each listing has Regular/Large sizes and an Extra portion add-on.
- Pickup and delivery are enabled in listing metadata. Real payments, delivery
  integrations, bank verification and address fixtures are not configured here.
- Demo listings have no uploaded food photos.

Rerunning refreshes demo catalog and stock without creating duplicates or resetting
the seller password. Existing unrelated users/shops/listings are not reassigned.
This seeds backend fixtures only; mobile screens are unchanged.
