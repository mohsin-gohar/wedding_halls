#!/usr/bin/env bash
################################################################
# Riwaj Grand — one-shot production deploy script (run on the server)
#
# Usage:
#   cd /var/www/riwaj-grand
#   sudo bash deploy/deploy.sh
#
# Assumes: the approved PHP, Composer, Node, Redis, MySQL and Nginx are installed
# and .env already configured (start from .env.production.example; see
# deploy/DEPLOYMENT.md).
#
# This script is safe to run on every deploy (idempotent).
################################################################

set -euo pipefail

# Deploy the checkout containing this script, not another copy on the server.
APP_DIR="$(cd -- "$(dirname -- "\${BASH_SOURCE[0]}")/.." && pwd)"
cd "$APP_DIR"

echo "==> [1/8] Enabling maintenance mode"
if ! php artisan down --render="errors::503"; then
    echo "Cannot verify maintenance mode. No deployment steps were run." >&2
    exit 1
fi

trap 'echo "Deployment stopped. Inspect the failure and follow the rollback procedure before taking the app out of maintenance." >&2' ERR

echo "==> [2/8] Pulling latest code (git)"
git pull --ff-only

echo "==> [3/8] Installing PHP dependencies (prod, optimized)"
composer install --optimize-autoloader --no-dev --no-interaction --prefer-dist

echo "==> [4/8] Building frontend assets (Vite + Tailwind)"
npm ci
npm run build

echo "==> [5/8] Running database migrations"
php artisan migrate --force

echo "==> [6/8] Refreshing Laravel caches"
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

echo "==> [7/8] Ensuring storage link + permissions"
# No "|| true": a failed storage:link must abort the deploy instead of
# reporting success with a broken public/storage symlink.
php artisan storage:link
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwx storage bootstrap/cache

echo "==> [8/8] Restarting queue workers + bringing app up"
php artisan queue:restart
php artisan up

echo "==> Deploy complete. Verify: curl -I https://YOUR_DOMAIN/up"
