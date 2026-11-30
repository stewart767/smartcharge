# SmartCharge Tanzania — Production Deployment & Operations Guide

## 1. Server Requirements
- Ubuntu 24.04 LTS VPS
- PHP 8.3+ (`bcmath`, `pdo_mysql`, `redis`, `mbstring`, `openssl`)
- MySQL 8.0+ / MariaDB 10.11+
- Redis 7+
- Mosquitto MQTT Broker (TLS on port `8883`)
- Nginx + Supervisor + Certbot

## 2. Backend Deployment
```bash
cd /var/www/smartcharge/backend
composer install --no-dev --optimize-autoloader
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force
npm ci && npm run build
```

## 3. Scheduled Tasks
Register `devices:detect-offline` in cron/scheduler every minute via Supervisor (`smartcharge-scheduler`).

## 4. Automated Backups
Add `deploy/scripts/backup_mysql.sh` to root crontab (`0 2 * * *`).
