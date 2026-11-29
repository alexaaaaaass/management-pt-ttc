#!/usr/bin/env bash
# ==============================================================================
# Script Deploy Produksi VPS untuk TTC ERP (Zero-Hassle)
# Jalankan di folder /var/www/ttc:  bash deploy/deploy.sh
# ==============================================================================
set -euo pipefail

PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.2-fpm}"

echo "[1/7] Pulling latest code..."
git pull --ff-only origin main

echo "[2/7] Installing Composer production dependencies..."
composer install --no-dev --optimize-autoloader --no-interaction

echo "[3/7] Running database migrations..."
php artisan migrate --force

echo "[4/7] Caching Laravel, Filament & Blade Icons..."
php artisan optimize
php artisan filament:optimize
php artisan icons:cache

echo "[5/7] Rebuilding CQRS COA monthly balances & warming Redis caches..."
php artisan ttc:rebuild-coa-balances
php artisan ttc:cache-warmup --flush

echo "[6/7] Restarting Redis queue workers..."
php artisan queue:restart
if command -v supervisorctl >/dev/null 2>&1; then
    sudo supervisorctl restart ttc-worker:* || true
fi

echo "[7/7] Reloading PHP-FPM (clear OPcache cleanly)..."
sudo systemctl reload "${PHP_FPM_SERVICE}" || true

echo "Deploy TTC ERP selesai!"
