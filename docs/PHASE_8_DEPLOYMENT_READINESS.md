# SmartCharge Tanzania — Phase 8G Deployment Readiness

**Date:** 2026-11-30

---

## 1. Environment Configuration Templates

### Production (`backend/.env.production.example`)
```env
APP_NAME="SmartCharge Tanzania"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://smartcharge.co.tz
APP_TIMEZONE=Africa/Dar_es_Salaam

LOG_CHANNEL=daily
LOG_LEVEL=error
LOG_DAYS=30

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=smartcharge_production
DB_USERNAME=smartcharge_app
DB_PASSWORD=                     # Set securely

CACHE_DRIVER=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=                  # Set securely

SANCTUM_STATEFUL_DOMAINS=smartcharge.co.tz

# Payment Providers (production keys)
MPESA_API_URL=https://openapi.m-pesa.com
MPESA_API_KEY=                   # Production key
MPESA_WEBHOOK_SECRET=            # Production secret

MIXX_API_URL=https://api.mixxpay.co.tz
MIXX_CLIENT_ID=                  # Production key
MIXX_WEBHOOK_SECRET=             # Production secret

AIRTEL_API_URL=https://openapi.airtel.africa
AIRTEL_CLIENT_ID=                # Production key
AIRTEL_WEBHOOK_SECRET=           # Production secret

# IoT
MQTT_BROKER_HOST=127.0.0.1
MQTT_BROKER_PORT=8883
MQTT_BROKER_TLS=true
IOT_HEARTBEAT_TIMEOUT_SECONDS=180
IOT_COMMAND_TIMEOUT_SECONDS=120
```

### Staging (`backend/.env.staging.example`)
```env
APP_ENV=staging
APP_DEBUG=false
LOG_LEVEL=info
# Use sandbox payment credentials
```

### Sandbox (`backend/.env.sandbox.example`)
```env
APP_ENV=local
APP_DEBUG=true
LOG_LEVEL=debug
# Use sandbox/mock payment credentials only
```

---

## 2. Deployment Procedure

### Zero-Downtime Deployment

```bash
#!/bin/bash
# deploy/scripts/deploy.sh

set -euo pipefail

DEPLOY_DIR="/var/www/smartcharge"
REPO_URL="git@github.com:your-org/smart-charge.git"
BRANCH="${1:-master}"

echo "=== SmartCharge Deployment: $(date) ==="

# 1. Pull latest code
cd "$DEPLOY_DIR"
git fetch origin
git checkout "$BRANCH"
git pull origin "$BRANCH"

# 2. Install dependencies
cd backend
composer install --no-dev --optimize-autoloader --no-interaction

# 3. Run migrations
php artisan migrate --force

# 4. Clear and rebuild caches
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# 5. Build frontend assets
npm ci --production=false
npm run build

# 6. Restart queue workers
sudo supervisorctl restart smartcharge-worker:*

# 7. Clear old cached data
php artisan cache:clear

echo "=== Deployment complete: $(date) ==="
```

### Maintenance Mode

```bash
# Enable maintenance mode (returns 503 to users)
php artisan down --secret="pilot-deploy-2026"

# Perform updates...

# Disable maintenance mode
php artisan up
```

---

## 3. Infrastructure Checklist

| Component | Requirement | Status |
|-----------|-------------|--------|
| Nginx | Reverse proxy with SSL | ✅ Config in `deploy/nginx/smartcharge.conf` |
| SSL/TLS | Let's Encrypt certificate | ⬜ Run `certbot --nginx -d smartcharge.co.tz` |
| Supervisor | Queue workers (3 processes) | ✅ Config in `deploy/supervisor/smartcharge.conf` |
| Redis | Cache + queues + sessions | ⬜ Install and configure with password |
| Mosquitto | MQTT broker with TLS | ✅ Config in `deploy/mosquitto/mosquitto.conf` |
| MySQL/MariaDB | Production database | ⬜ Provision with dedicated user |
| Cron | Laravel scheduler | ⬜ Add `* * * * * cd /var/www/smartcharge/backend && php artisan schedule:run` |
| Backups | Automated MySQL backup | ✅ Script in `deploy/scripts/backup_mysql.sh` |
| Monitoring | Application health | ⬜ Recommended: add `/api/v1/health` endpoint |
| Firewall | Allow 80, 443, 8883 (MQTT TLS) | ⬜ Configure `ufw` |

---

## 4. TLS Certificate Provisioning

### Web Server (Nginx)
```bash
sudo apt install certbot python3-certbot-nginx
sudo certbot --nginx -d smartcharge.co.tz -d www.smartcharge.co.tz
# Auto-renewal via systemd timer (included with certbot)
```

### MQTT Broker (Mosquitto)
```bash
# Option A: Use Let's Encrypt certs (same as web server)
listener 8883
cafile /etc/letsencrypt/live/smartcharge.co.tz/chain.pem
certfile /etc/letsencrypt/live/smartcharge.co.tz/cert.pem
keyfile /etc/letsencrypt/live/smartcharge.co.tz/privkey.pem
require_certificate false
allow_anonymous false
password_file /etc/mosquitto/passwd

# Generate password file for device authentication:
sudo mosquitto_passwd -c /etc/mosquitto/passwd device_user_1
```

---

## 5. Database Backup & Restoration

### Automated Backup (already in `deploy/scripts/backup_mysql.sh`)
```bash
# Runs nightly via cron
0 2 * * * /var/www/smartcharge/deploy/scripts/backup_mysql.sh
```

### Restoration Test Procedure
```bash
# 1. Create test database
mysql -u root -p -e "CREATE DATABASE smartcharge_restore_test;"

# 2. Restore from backup
gunzip -c /backups/smartcharge/smartcharge_$(date +%Y%m%d).sql.gz | \
  mysql -u root -p smartcharge_restore_test

# 3. Verify table counts
mysql -u root -p smartcharge_restore_test -e "
  SELECT 'users' as tbl, COUNT(*) as cnt FROM users
  UNION SELECT 'payments', COUNT(*) FROM payments
  UNION SELECT 'ledger_transactions', COUNT(*) FROM ledger_transactions
  UNION SELECT 'charging_sessions', COUNT(*) FROM charging_sessions;"

# 4. Verify financial integrity
mysql -u root -p smartcharge_restore_test -e "
  SELECT SUM(CASE WHEN entry_type='debit' THEN amount ELSE 0 END) as total_debits,
         SUM(CASE WHEN entry_type='credit' THEN amount ELSE 0 END) as total_credits,
         SUM(CASE WHEN entry_type='debit' THEN amount ELSE 0 END) -
         SUM(CASE WHEN entry_type='credit' THEN amount ELSE 0 END) as imbalance
  FROM ledger_entries;"
  -- imbalance MUST be 0.00

# 5. Drop test database
mysql -u root -p -e "DROP DATABASE smartcharge_restore_test;"
```

---

## 6. Scheduler Commands Summary

| Command | Frequency | Purpose |
|---------|-----------|---------|
| `devices:detect-offline` | Every 5 minutes | Mark stale devices offline |
| `iot:timeout-commands` | Every minute | Timeout unacknowledged commands |
| `payments:expire-stale` | Every 5 minutes | Expire pending payments past deadline |
| `backup:mysql` (custom) | Daily 02:00 | Automated database backup |
