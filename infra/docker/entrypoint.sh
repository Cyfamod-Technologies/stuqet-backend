#!/bin/sh

set -e

echo "🟡 Waiting for database to be ready..."
sleep 10



# Ensure storage and cache dirs are present
mkdir -p storage/logs \
         storage/framework/cache \
         storage/framework/sessions \
         storage/framework/views \
         bootstrap/cache \
         public/uploads/all

chmod -R 775 storage bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache public/uploads
chmod 755 public/uploads public/uploads/all

# Composer install (if vendor is missing)
# if [ ! -d vendor ]; then
#   echo "📦 Running composer install..."
#   composer install --no-interaction --prefer-dist --optimize-autoloader
# fi

# Composer install only if vendor is missing
if [ ! -d vendor ]; then
  echo "📦 Vendor directory missing, running composer install..."
  composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
fi

# Runtime configuration is supplied by Dokploy; no .env file is required.
php artisan config:clear
echo "🔑 Checking application key..."
php infra/docker/check-app-key.php

# echo "🔗 Linking storage..."
# php artisan storage:link || echo "Storage already linked"


echo "🛠 Running migrations..."
php artisan migrate --force
php artisan migrate:local --force

echo "🌱 Running seeders..."
php artisan db:seed --force || echo "Seeding skipped or failed"

# echo "📚 Generating Swagger docs..."
# php artisan l5-swagger:generate || echo "Swagger skipped"

# echo "📚 Generating Storage..."
# rm -f public/storage
# php artisan storage:link

chown -R www-data:www-data /var/www/html
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

php artisan optimize:clear


echo "Application ready!"

echo "🚀 Starting Supervisor..."
exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf
