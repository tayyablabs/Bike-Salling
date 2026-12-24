# Bike Bazaar

## Local XAMPP setup

The project is stored at `/home/tayyab/Desktop/bike_bazaar_project`, outside this XAMPP install's default `/opt/lampp/htdocs` document root. That is why `http://localhost/bike_bazaar_project/...` currently returns 404. Do not open PHP files with `file://` or VS Code Live Server; they do not execute PHP.

For a quick local preview, run this from the project root:

```sh
php -S 127.0.0.1:8080 -t public public/index.php
```

Then open <http://127.0.0.1:8080/>. Keep that terminal running while testing. This built-in PHP server is for local development, not production.

For XAMPP Apache, use `public/` as the document root. The virtual-host include is currently commented out in `/opt/lampp/etc/httpd.conf`; enable it by uncommenting:

```apache
Include etc/extra/httpd-vhosts.conf
```

Then add a virtual host to `/opt/lampp/etc/extra/httpd-vhosts.conf`:

```apache
<VirtualHost *:80>
    ServerName bike-bazaar.test
    DocumentRoot "/home/tayyab/Desktop/bike_bazaar_project/public"
    <Directory "/home/tayyab/Desktop/bike_bazaar_project/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Apache `mod_rewrite` is enabled in this XAMPP install. Add `127.0.0.1 bike-bazaar.test` to `/etc/hosts`, then restart Apache and open <http://bike-bazaar.test/>. Static assets and bike images live under `public/`; PHP entry points and application internals stay outside the web root.

Alternatively, move/copy the entire project directory under `/opt/lampp/htdocs/` and open `/bike_bazaar_project/public/`. Do not move only one PHP file: the app also needs `app/`, `config/`, `src/`, `public/assets/`, the bike images, and the MySQL database.

Set database values in the Apache environment when they differ from the defaults:

```apache
SetEnv BB_DB_HOST 127.0.0.1
SetEnv BB_DB_PORT 3306
SetEnv BB_DB_NAME bike_bazaar
SetEnv BB_DB_USER root
SetEnv BB_DB_PASS ""
```

The app connects to MySQL using the values in `config/config.php` and applies compatible schema changes automatically. Importing `database/setup.sql` **drops and recreates the application's `bb_*` tables**; back up the database first and do not import it into a database whose records you need to keep.

The full demo import creates the working schema and related sample records (11 users, 50 bike listings, bids, carts, orders, payments, reports, notifications, payouts, and agreements). All 50 seeded listings use image paths from `public/bikes/50_pakistani_bikes/`. The demo administrator has a random, undisclosed password hash; set a usable local password by running `php scripts/create_admin.php admin@bikebazaar.pk` from the XAMPP project terminal.

Create fresh local login credentials for the seeded administrator, seller, and buyer with:

```sh
php scripts/create_demo_logins.php
```

This resets the passwords for `admin@bikebazaar.pk`, `ahmed.raza@bikebazaar.pk`, and `sana.tariq@bikebazaar.pk` to newly generated random values, prints each password once, and stores only password hashes. Run it from the project root after configuring the database. These are demo accounts; do not use them on a production database.

To add local sample listings without replacing existing records, run:

```sh
php scripts/seed_demo.php
```

It adds listings only when `bb_bikes` is empty, using the included images in `public/bikes/50_pakistani_bikes/`. If it creates a demo seller, it generates a random password and prints it once. If listings already exist, the script skips them without changing any rows.

## Composer and application structure

Run `composer install` after installing Composer. Composer's PSR-4 mapping loads `BikeBazaar\` classes from `src/`. A small PSR-4 fallback keeps the app usable before Composer is available. Apache routes requests through `public/index.php`; new authentication and report-export routes use controllers, services, and repositories. Existing marketplace pages are currently routed through a compatibility controller so their current behavior and URLs remain available. Bootstrap 5.3.3 is bundled locally under `public/assets/vendor/bootstrap/` and loaded before the custom styles; no CDN is required. Shared styles are split into `public/assets/css/` modules and loaded in dependency order. The public footer embeds an OpenStreetMap location using `BB_MAP_LAT`, `BB_MAP_LNG`, and `BB_MAP_ZOOM`. The accessibility toolbar offers text scaling, system/light/dark/modern themes, a one-click accessible reading preset, contrast, link highlighting, font and text-spacing options, focus highlighting, and reduced motion. Preferences stay in the visitor's browser.

## Google sign-in

Create a Google OAuth 2.0 **Web application** client. Add the exact callback URL `http://bike-bazaar.test/auth/google/callback` to its authorized redirect URIs, then set these server-side Apache environment variables:

```apache
SetEnv BB_GOOGLE_CLIENT_ID "your-client-id"
SetEnv BB_GOOGLE_CLIENT_SECRET "your-client-secret"
SetEnv BB_GOOGLE_REDIRECT_URI "http://bike-bazaar.test/auth/google/callback"
```

Restart Apache after changing its environment. Google sign-in is disabled until all three values are configured. The OAuth flow uses state, PKCE, HTTPS requests to Google's token and user-info endpoints, and only accepts verified Google email addresses. Never commit OAuth secrets to this project.

## Images and report exports

Bike uploads are validated and saved to `public/bikes/uploads/`; the database stores a relative path such as `bikes/uploads/<generated-name>.jpg`, not image bytes. Later, a cloud storage adapter can save the provider-returned URL or object key in the same `image_path` field.

Administrators can download the reports as an Excel-compatible CSV or open a print-friendly report and choose **Print / Save as PDF** in the browser. Export access requires an administrator session.
