# Bike Bazaar

Motorcycle marketplace built with PHP 8+, MySQL/MariaDB, Apache, and Composer. The public web root is `public/`; application code, configuration, database schema, and maintenance scripts stay outside the web root.

## Requirements

- PHP 8.0+ with `pdo_mysql`, `openssl`, `mbstring`, `fileinfo`, `json`, `curl`, `xml`, `zip`
- MySQL 8 / MariaDB 10.4+
- Apache with `mod_rewrite`, `mod_headers`, `mod_expires`, `mod_deflate`
- Composer

## Directory layout

- `public/` — document root: front controller, CSS/JS assets, bike images, and writable uploads (`public/bikes/uploads/`)
- `app/` — bootstrap, configuration helpers, database/auth/marketplace modules
- `src/` — PSR-4 controllers, services, repositories (`BikeBazaar\`)
- `config/config.php` — default configuration; real values come from `.env` or server environment variables
- `database/schema.sql` — production database schema (no demo data)
- `scripts/` — CLI tools: `create_admin.php`, `check_production.php`, `deploy-server.sh`
- `storage/` — runtime logs (created on the server, must be writable by the web server user)
- `.github/workflows/deploy.yml` — automatic deployment on push to `main`

## Production setup

1. Copy `.env.example` to `.env` and fill in real values: `BB_APP_URL=https://bikesalling.me`, `BB_DEBUG=0`, `BB_AUTO_MIGRATE=0`, database credentials, SMTP credentials, a unique 64-character `BB_APP_KEY`, real bank/contact details, and `BB_PAYMENT_MODE=psp_required` until a real payment gateway is configured.
2. Create a dedicated MySQL user and database, then import `database/schema.sql`.
3. Create the administrator: `php scripts/create_admin.php admin@example.com`.
4. Point the Apache virtual host document root to `public/` with `AllowOverride All`.
5. Make `storage/` and `public/bikes/uploads/` writable by `www-data`; keep `.env` at mode `600` owned by `www-data`.
6. Enable HTTPS with Certbot.
7. Run `sudo -u www-data php scripts/check_production.php` and resolve failures.

## Automatic deployment (GitHub Actions)

Pushes to `main` trigger `.github/workflows/deploy.yml`, which connects over SSH and runs `/usr/local/bin/deploy-bike-bazaar.sh` on the server. That script pulls `origin/main`, runs `composer install --no-dev`, fixes upload/storage permissions, and reloads Apache.

Required GitHub repository secrets (Settings → Secrets and variables → Actions):

- `VM_HOST` — server IP or hostname
- `VM_USER` — SSH user allowed to run the deploy script via `sudo`
- `VM_SSH_KEY` — private key for that SSH user

The deploy script is versioned at `scripts/deploy-server.sh`; install it once on the server as `/usr/local/bin/deploy-bike-bazaar.sh` and allow the SSH user to run it with `sudo` without a password.
