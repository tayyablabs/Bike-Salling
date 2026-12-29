#!/usr/bin/env bash
# Server-side deployment script. Install once at /usr/local/bin/deploy-bike-bazaar.sh
set -euo pipefail

APP_DIR="/var/www/bike-bazaar"
BRANCH="main"
export COMPOSER_ALLOW_SUPERUSER=1

cd "$APP_DIR"
git fetch origin "$BRANCH"
git reset --hard "origin/$BRANCH"
composer install --no-dev --optimize-autoloader --no-interaction

chown -R www-data:www-data "$APP_DIR/storage" "$APP_DIR/public/bikes/uploads"
chmod -R 775 "$APP_DIR/storage" "$APP_DIR/public/bikes/uploads"

if [ -f "$APP_DIR/.env" ]; then
    chown www-data:www-data "$APP_DIR/.env"
    chmod 600 "$APP_DIR/.env"
fi

systemctl reload apache2
echo "Deployed commit $(git rev-parse --short HEAD)"
