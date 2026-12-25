# SmartCharge Tanzania — cPanel Git Pull & Deployment Guide

This guide explains how to pull `https://github.com/stewart767/smartcharge.git` directly into **cPanel** and run the Laravel 13 backend + React/Inertia Admin NOC cleanly.

---

## 1. Prerequisites in cPanel
1. **PHP Version:** Open **MultiPHP Manager** in cPanel and select **PHP 8.3** (or higher) for your domain/subdomain.
2. **PHP Extensions (Select PHP Version / PHP Selector):** Ensure `bcmath`, `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`, and `curl` are enabled.
3. **Database:** Open **MySQL® Databases** in cPanel, create a database (e.g. `cpaneluser_smartcharge`), create a DB user + password, and grant **ALL PRIVILEGES**.

---

## 2. Pull the Project into cPanel (Git™ Version Control)

### Option A: Using cPanel UI
1. In cPanel, open **Git™ Version Control** → click **Create**.
2. Toggle **Clone a Repository** ON.
3. Fill in:
   - **Clone URL:** `https://github.com/stewart767/smartcharge.git`
     *(If the repository is private, either use an SSH URL `git@github.com:stewart767/smartcharge.git` after adding cPanel's SSH public key to GitHub → Settings → SSH Keys, OR temporarily use a GitHub Personal Access Token: `https://<TOKEN>@github.com/stewart767/smartcharge.git`.)*
   - **Repository Path:** `/home/<CPANEL_USER>/repositories/smartcharge`
   - **Repository Name:** `smartcharge`
4. Click **Create**.
5. Whenever you push new commits to GitHub, open **Git™ Version Control → Manage → Pull or Deploy**:
   - Click **Update from Remote** (pulls latest `master`).
   - Click **Deploy HEAD Commit** (runs `.cpanel.yml` automatically).

### Option B: Using cPanel Terminal / SSH
```bash
mkdir -p ~/repositories
cd ~/repositories
git clone https://github.com/stewart767/smartcharge.git smartcharge
```
To pull updates later:
```bash
cd ~/repositories/smartcharge
git pull origin master
```

---

## 3. Point Your Domain Document Root to `backend/public`
1. In cPanel, open **Domains** → find your domain or subdomain (e.g. `api.smartcharge.co.tz` or `smartcharge.co.tz`).
2. Click **Manage** → set **Document Root** to:
   ```text
   /home/<CPANEL_USER>/repositories/smartcharge/backend/public
   ```
3. Save changes. This ensures `.env`, `storage/`, and `vendor/` are never publicly exposed.

---

## 4. Configure `backend/.env` and First-Time Setup
Open **cPanel Terminal** (or SSH) and run:
```bash
cd ~/repositories/smartcharge/backend
cp .env.example .env
nano .env
```
Update these values in `.env`:
```env
APP_NAME="SmartCharge Tanzania"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.co.tz

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=cpaneluser_smartcharge
DB_USERNAME=cpaneluser_dbuser
DB_PASSWORD=your_strong_db_password
```

Then install dependencies, generate the key, migrate, and seed:
```bash
cd ~/repositories/smartcharge/backend
composer install --no-dev --optimize-autoloader
ea-php83 artisan key:generate
ea-php83 artisan migrate --force
ea-php83 artisan db:seed --force
ea-php83 artisan storage:link
ea-php83 artisan config:cache
ea-php83 artisan route:cache
ea-php83 artisan view:cache
```
*(If `ea-php83` is not found on your host, use `php`.)*

---

## 5. Frontend Assets (`backend/public/build`)
Since `backend/public/build` is gitignored, you have two ways to get the compiled React Admin NOC assets on cPanel:
- **If Node.js 20+ is available in cPanel Terminal:**
  ```bash
  cd ~/repositories/smartcharge/backend
  npm ci && npm run build
  ```
- **If shared cPanel does not have Node.js 20+:**
  Zip your local `c:\xampp\htdocs\smart_charge\backend\public\build` folder, upload it via **cPanel File Manager** into `~/repositories/smartcharge/backend/public/`, and extract it so `backend/public/build/manifest.json` exists.

---

## 6. Configure Laravel Scheduler Cron Job
In cPanel → **Cron Jobs**, add a cron running **Once Per Minute (`* * * * *`)**:
```bash
/usr/local/bin/ea-php83 /home/<CPANEL_USER>/repositories/smartcharge/backend/artisan schedule:run >> /dev/null 2>&1
```

---

## 7. Verify Live Deployment
- Health API: `https://your-domain.co.tz/api/v1/health`
- Admin NOC Login: `https://your-domain.co.tz/login`
- Mobile APK: Tap the **Server URL** icon on the Login screen and enter `https://your-domain.co.tz/api/v1`.
