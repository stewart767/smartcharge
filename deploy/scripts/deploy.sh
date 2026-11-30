#!/bin/bash
# SmartCharge Tanzania — Zero-Downtime Deployment Script
# Usage: ./deploy.sh [branch]

set -euo pipefail

DEPLOY_DIR="/var/www/smartcharge"
BRANCH="${1:-master}"
TIMESTAMP=$(date +%Y%m%d_%H%M%S)

echo "════════════════════════════════════════════════════════════"
echo " SmartCharge Deployment — $TIMESTAMP"
echo " Branch: $BRANCH"
echo "════════════════════════════════════════════════════════════"

cd "$DEPLOY_DIR"

# 1. Pull latest code
echo "[1/8] Pulling latest code..."
git fetch origin
git checkout "$BRANCH"
git pull origin "$BRANCH"

# 2. Backend dependencies
echo "[2/8] Installing Composer dependencies..."
cd backend
composer install --no-dev --optimize-autoloader --no-interaction

# 3. Run database migrations
echo "[3/8] Running database migrations..."
php artisan migrate --force

# 4. Rebuild caches
echo "[4/8] Rebuilding caches..."
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# 5. Build frontend assets
echo "[5/8] Building frontend assets..."
npm ci --production=false
npm run build

# 6. Restart queue workers
echo "[6/8] Restarting queue workers..."
php artisan queue:restart
# Wait for existing jobs to complete
sleep 5
sudo supervisorctl restart smartcharge-worker:*

# 7. Clear runtime caches
echo "[7/8] Clearing runtime caches..."
php artisan cache:clear

# 8. Verify deployment
echo "[8/8] Verifying deployment..."
php artisan about | head -20

echo ""
echo "════════════════════════════════════════════════════════════"
echo " Deployment complete: $(date)"
echo "════════════════════════════════════════════════════════════"
