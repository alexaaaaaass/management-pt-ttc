#!/usr/bin/env bash
# ==============================================================================
# TTC ERP — Safe Production Deploy & Optimization Script (CloudPanel VPS)
# Penggunaan di VPS:
#   cd /home/ttcgroup-admin/htdocs/admin.ttcgroup.io
#   bash deploy-production.sh
# ==============================================================================
set -euo pipefail

echo "=================================================="
echo "  TTC ERP — Production Deploy & Optimization"
echo "=================================================="

# 1. Tarik kode terbaru dari branch main
echo "[1/5] Pulling latest code from origin/main..."
git fetch origin main
git checkout -- composer.lock 2>/dev/null || true
git pull --ff-only origin main

# 2. Install dependency production (optimized classmap autoloader)
echo "[2/5] Installing Composer dependencies (production optimized)..."
composer install --no-dev --optimize-autoloader --classmap-authoritative --no-interaction

# 3. Jalankan migrasi database aman (idempoten)
echo "[3/5] Running database migrations..."
php artisan migrate --force

# 4. Pastikan storage symlink & permission aman
echo "[4/5] Verifying storage link & cache directories..."
php artisan storage:link 2>/dev/null || true

# 5. Bangun seluruh cache Laravel, Filament, Blade Icons & AppCache
echo "[5/5] Running php artisan ttc:optimize..."
php artisan ttc:optimize --clear

echo "=================================================="
echo "  Deploy selesai! Pastikan Redis & PHP OPcache aktif."
echo "=================================================="
