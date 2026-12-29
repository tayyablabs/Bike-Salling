# Bike Bazaar

## Local XAMPP setup

The project is stored at `/opt/lampp/htdocs/bike_bazaar_project`. Do not open PHP files with `file://` or VS Code Live Server; they do not execute PHP. Open the site through the `public/` directory so URLs are routed through `public/index.php`.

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
    DocumentRoot "/opt/lampp/htdocs/bike_bazaar_project/public"
    <Directory "/opt/lampp/htdocs/bike_bazaar_project/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Apache `mod_rewrite` is enabled in this XAMPP install. Add `127.0.0.1 bike-bazaar.test` to `/etc/hosts`, then restart Apache and open <http://bike-bazaar.test/>. Static assets and bike images live under `public/`; PHP entry points and application internals stay outside the web root.

Alternatively, with the default `/opt/lampp/htdocs` document root, open <http://localhost/bike_bazaar_project/public/>. Do not move only one PHP file: the app also needs `app/`, `config/`, `src/`, `public/assets/`, the bike images, and the MySQL database.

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

Run `composer install` after installing Composer. Composer's PSR-4 mapping loads `BikeBazaar\` classes from `src/`. A small PSR-4 fallback keeps the app usable before Composer is available. Apache routes requests through `public/index.php`; new authentication and report-export routes use controllers, services, and repositories. Existing marketplace pages are currently routed through a compatibility controller so their current behavior and URLs remain available. Bootstrap 5.3.3 is bundled locally under `public/assets/vendor/bootstrap/` and loaded before the custom styles; no CDN is required. Shared styles are split into `public/assets/css/` modules and loaded in dependency order. Seller listings represent one motorcycle each and support up to eight JPG, PNG, or WebP photos (5 MB each); the first selected photo is the cover, and gallery photos can be removed from the edit page. Bike detail pages provide a keyboard-operable photo carousel; listings without extra photos temporarily show clearly labeled sample-bike images from the local demo set. The public footer embeds an OpenStreetMap location using `BB_MAP_LAT`, `BB_MAP_LNG`, and `BB_MAP_ZOOM`. The accessibility toolbar offers text scaling, system/light/dark/modern themes, a one-click accessible reading preset, contrast, link highlighting, font and text-spacing options, focus highlighting, and reduced motion. Preferences stay in the visitor's browser.

## Email verification, OTP codes, and password reset

New sign-ups must verify their email before they can log in. Bike Bazaar sends a **6-digit one-time code** plus a single-use verification link (valid for 24 hours) as a fallback. The login page links to `forgot-password.php`, which emails a 6-digit reset code plus a one-time reset link (valid for 1 hour) to `reset-password.php`. Users can enter the code on the page or follow the link.

OTP security properties:

- Codes are generated with a CSPRNG and stored only as an HMAC-SHA256 hash (`bb_otp_codes`), never as plain text.
- Codes expire after 10 minutes by default, are single-use, and lock after 5 incorrect attempts.
- Verification is transactional with a row lock, so two simultaneous submissions cannot both consume the same code.
- A 60-second resend cooldown and hourly per-account/per-IP request limits stop email flooding.
- Verification attempts are limited per IP and per account; login has failed-attempt limits per account and per IP.
- Verification/reset responses are intentionally generic where needed so they do not reveal whether an email address has an account.
- Existing accounts are marked verified during the schema upgrade so nobody is locked out.
- Reset links and tokens are single-use. Changing a password invalidates every outstanding reset code and link for that account.

The `bb_otp_codes`, `bb_rate_limits`, and `bb_user_tokens` tables and the `bb_users.email_verified_at` column are created automatically by `app/schema.php` (or by importing `database/schema.sql` / local `database/setup.sql`). Tokens are stored as SHA-256 hashes. `BB_APP_KEY` is required for OTP HMACs in production; generate it with:

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Default OTP/rate-limit settings can be tuned with these environment variables (also listed in `.env.example`):

| Setting | Default | Purpose |
| --- | --- | --- |
| `BB_APP_KEY` | (required in production) | Secret key for OTP HMAC hashes; use a unique 64-character random value |
| `BB_SESSION_LIFETIME` | `7200` | PHP session inactivity lifetime in seconds; set to at least `1800` |
| `BB_OTP_TTL` | `600` | Code lifetime in seconds (10 minutes) |
| `BB_OTP_RESEND_COOLDOWN` | `60` | Minimum seconds between code requests for the same account/purpose |
| `BB_OTP_MAX_ATTEMPTS` | `5` | Incorrect guesses allowed before a code is locked |
| `BB_OTP_MAX_REQUESTS` / `BB_OTP_REQUEST_WINDOW` | `5` / `3600` | Per-account code requests per window |
| `BB_OTP_IP_MAX_REQUESTS` / `BB_OTP_IP_WINDOW` | `15` / `3600` | Per-IP code requests per window |
| `BB_OTP_VERIFY_IP_MAX` / `BB_OTP_VERIFY_USER_MAX` / `BB_OTP_VERIFY_WINDOW` | `60` / `15` / `900` | Verification attempt limits |
| `BB_LOGIN_ACCOUNT_MAX` / `BB_LOGIN_IP_MAX` / `BB_LOGIN_WINDOW` | `5` / `25` / `900` | Failed login limits |

Rate-limit counters and expired OTP records are cleaned up opportunistically; for a high-traffic site you can also schedule a nightly cleanup of old `bb_otp_codes` and `bb_rate_limits` rows.

### Where to add your email app / SMTP details

Edit the `mail` section in `config/config.php`, or set the matching `BB_*` server environment variables. For Gmail, use a **Google App Password**, not your normal Gmail password:

1. Open your Google Account → **Security** → turn on **2-Step Verification**.
2. Open **App passwords** (search “App passwords” in the Google Account settings), create an app named `Bike Bazaar`, and copy the 16-character password (remove any spaces Google displays in it).
3. Put your Gmail address and that app password into the server configuration.

Recommended Apache virtual-host environment (`/opt/lampp/etc/extra/httpd-vhosts.conf`, then restart Apache):

```apache
SetEnv BB_APP_URL "http://bike-bazaar.test"
SetEnv BB_MAIL_DRIVER smtp
SetEnv BB_MAIL_HOST smtp.gmail.com
SetEnv BB_MAIL_PORT 587
SetEnv BB_MAIL_ENCRYPTION tls
SetEnv BB_MAIL_USERNAME "your.address@gmail.com"
SetEnv BB_MAIL_PASSWORD "abcdefghijklmnop"
SetEnv BB_MAIL_FROM_EMAIL "your.address@gmail.com"
SetEnv BB_MAIL_FROM_NAME "Bike Bazaar"
```

Or edit the defaults directly inside `config/config.php` → `'mail' => [...]`:

```php
'username'   => $env('BB_MAIL_USERNAME', 'your.address@gmail.com'),
'password'   => $env('BB_MAIL_PASSWORD', 'abcdefghijklmnop'),
'from_email' => $env('BB_MAIL_FROM_EMAIL', 'your.address@gmail.com'),
```

Supported mail settings:

| Setting | Meaning |
| --- | --- |
| `BB_MAIL_DRIVER` | `auto` (SMTP when host/username/password exist, otherwise `log`), `smtp`, `mail` (PHP `mail()`), or `log` |
| `BB_MAIL_HOST` / `BB_MAIL_PORT` | SMTP server; Gmail uses `smtp.gmail.com` and `587` |
| `BB_MAIL_ENCRYPTION` | `tls` for STARTTLS on port 587, `ssl` for port 465, or `none` |
| `BB_MAIL_USERNAME` / `BB_MAIL_PASSWORD` | SMTP login and app password |
| `BB_MAIL_FROM_EMAIL` / `BB_MAIL_FROM_NAME` | Sender shown in the email; on Gmail this must normally be the same Gmail address |
| `BB_MAIL_LOG` | Log file used by the local `log` driver (default `storage/mail.log`) |
| `BB_APP_URL` | Public base URL used inside emailed links, for example `http://bike-bazaar.test` |

Until SMTP credentials are added, the `log` driver saves each email (including its verification/reset link) to `storage/mail.log` so you can test locally. Delete that file after testing, never use the `log` driver on a live server, and never commit SMTP passwords. If you prefer PHP `mail()`, configure sendmail/XAMPP’s `sendmail.ini` and set `BB_MAIL_DRIVER=mail`. On a live server `BB_MAIL_PASSWORD` should be an app password or provider API key, not a personal mailbox password.

An SMTP acceptance does not guarantee inbox placement. For a domain you control, configure SPF and DKIM with the sending provider and publish a DMARC policy; keep the visible From address aligned with the authenticated domain. During local development, check `storage/mail.log` because the default `auto` driver logs instead of delivering when SMTP credentials are absent.

### Route quotes and card checkout

The buyer requests a city-to-city bike transport quote before payment. An administrator records the carrier, fee, and destination-city collection office; the buyer must accept the quote before proceeding. This workflow is carrier-office pickup, not home delivery. Accepted route fees are included in the online checkout total.

Card payments use Safepay hosted checkout when `BB_PAYMENT_MODE=safepay` and valid merchant credentials are configured. The return handler validates Safepay’s signed tracker and also fetches the transaction server-to-server, checking successful capture, PKR amount, and the order reference before confirming orders. Configure `BB_SAFEPAY_ENVIRONMENT=sandbox` with sandbox credentials for testing; production payments require Safepay merchant onboarding and production credentials. See the [Safepay API reference](https://apidocs.getsafepay.com/).

## Roles and complete application functionality

Bike Bazaar has three primary roles. A user with the `both` role can use both the buyer and seller workspaces. A pure seller cannot use buyer checkout pages, and administrators work in the admin console instead of the buyer or seller checkout areas. Role checks are enforced server-side, not only by hiding navigation links.

### Public visitor and account features

Visitors can:

- Browse available motorcycles from the home page marketplace.
- Filter listings by brand, budget, and listing type (fixed price or auction), and use pagination.
- Open a bike detail page, view the photo gallery, see seller and verification information, inspect specifications, and read bid history where applicable.
- Register, verify an email address, log in, log out, use password reset, and optionally sign in with Google OAuth.
- Submit a problem/report for a listing or marketplace issue.
- Use the accessibility toolbar for text scaling, themes, contrast, link highlighting, font/text spacing, focus highlighting, and reduced motion.

### Buyer workspace

Buyer accounts and `both` accounts can use the buyer features below:

| Area | What the buyer can do | Main page |
| --- | --- | --- |
| Marketplace | Search/filter bikes, open details, view photos, and inspect fixed-price or auction listings | `index.php`, `bike.php` |
| Cart | Add fixed-price bikes, review the cart, remove items, and start checkout | `cart.php` |
| Auctions | Enter bids that meet the current minimum and bid increment, and monitor bid status | `bid.php`, `bids.php` |
| Checkout | Review selected bikes, request route quotes, select an accepted quote, and choose bank transfer or card checkout | `checkout.php`, `payment.php` |
| Delivery/collection | Provide destination details and accept the administrator’s carrier-office quote | `payment.php` |
| Orders | View order/payment/escrow status, upload or submit bank-transfer references, pay the remaining balance, and accept or reject the bike after inspection | `orders.php` |
| Feedback | Submit a rating and review after an eligible purchase | `orders.php` |
| Notifications | Read individual notifications or mark all notifications as read | `notifications.php` |
| Reports | Report a listing or marketplace problem to the administration team | `report.php` |

Buyer purchase flow:

1. Open a fixed-price listing and add it to the cart, or place a bid on an auction.
2. Review the cart and proceed to checkout.
3. Request a city-to-city transport quote, wait for an administrator to enter the carrier, fee, and destination collection office, then accept the quote.
4. Pay the refundable advance by bank transfer or through the configured card provider. The order is held in the escrow-style workflow.
5. Collect and inspect the motorcycle at the destination carrier office.
6. Accept the bike and pay the remaining balance, or reject it and request the applicable advance refund. The admin then verifies the balance/inspection state and releases the seller payout after commission.

Administrators cannot use buyer cart, checkout, payment, bids, or purchase screens. Pure sellers are redirected to the seller workspace when they try to open these buyer-only pages.

### Seller console

Seller accounts and `both` accounts can open `seller.php`. The seller navigation contains these sections:

| Seller-console section | Capabilities |
| --- | --- |
| **Overview** | View listing counts, recent orders, latest feedback, verification state, notifications, and a money snapshot with links to detailed reports. |
| **My listings** | See all owned listings, distinguish fixed-price and auction listings, open the edit screen, pause/resume an available listing, mark a listing sold, or delete a listing that has no orders. Listings locked by an order, completed sale, or auction result cannot be changed. |
| **Orders & payouts** | View buyer/order details, payment and inspection state, delivery quote information, and payout status. Seller order settlement actions are controlled by the admin escrow workflow. |
| **Profits & agreements** | Review gross completed sales, marketplace commission, net seller earnings, commission by order, payout history, and active/previous seller agreements. |
| **Feedback** | Read visible buyer ratings and reviews associated with the seller’s completed sales. |
| **Verification** | Update the seller/shop profile, bio and contact details, submit bank details for payout, and see seller and bank-account verification status and admin notes. |

To create a listing, use `sell.php`. A seller enters the bike title, brand, model, year, engine size, mileage, condition, description, city, area, and either:

- **Fixed price:** a positive PKR sale price.
- **Auction:** starting bid, bid increment, and an end time. Auctions must run at least one hour and no longer than 60 days.

Each listing supports up to eight JPG, PNG, or WebP photos, with the first selected photo as the cover. `edit-listing.php` allows eligible listings to be updated and gallery photos to be removed. Uploaded files are validated and saved below `public/bikes/uploads/`.

Seller restrictions are intentional: a seller can manage only their own listings; cannot edit or delete a listing with orders; cannot override order status, payment confirmation, balance verification, inspection decisions, escrow, or payout release; and must have verified bank details before an admin can release a payout.

### Administrator console

Administrators use `admin.php` and `admin-seller.php`. The console is an operations, trust, payment, and reporting workspace:

| Admin-console section | Capabilities |
| --- | --- |
| **Overview** | See marketplace KPIs, revenue/commission snapshots, best sellers, sellers needing attention, pending seller verification, recent admin activity, and shortcuts to orders, payouts, and notifications. |
| **Sellers** | Search/review seller accounts, activate or suspend accounts, open a seller’s complete admin detail page, update seller verification, verify/reject seller bank details, manage trust status, edit seller profile information, send a seller notification, create agreements, and record seller payouts. |
| **Buyers** | Review buyer accounts, change trust status, activate/suspend accounts, and inspect account activity. |
| **Listings** | Review all bike listings and change marketplace listing status where allowed, including removing or pausing unsuitable listings. |
| **Orders & profit** | Review orders, payment methods, advances, balances, commissions, seller net amounts, inspection and escrow states; record arrival at the carrier office, verify the balance, release escrow/payout, update supported order states, and inspect order profit. |
| **Delivery quotes** | Process buyer route-quote requests by entering carrier name, transport fee, destination city, and collection/pickup office. Quotes can be accepted by the buyer before payment continues. |
| **Agreements** | Create or update seller commission agreements, set rates and effective dates/statuses, and end older agreements when a replacement becomes active. |
| **Payouts** | Record seller payouts with amount, method, reference, note, and status; view payout history and update supported payout states. Payouts require verified seller bank details. |
| **Reports & police** | Review open listing/user reports, assign handling details, update report status, record admin notes, and maintain a report/police reference when needed. |
| **Feedback** | Review buyer feedback and hide, restore, or otherwise moderate feedback according to its status. |
| **Notifications** | Send targeted notifications to users or broader role-based audiences and review recently sent notifications. |
| **Audit log** | Review administrator actions with action type, target, details, and timestamp for operational accountability. |

The admin seller detail page (`admin-seller.php?id=<seller-id>`) is the focused seller-management view. It combines seller profile editing, seller verification, bank verification, trust/account status, agreements, payout recording, and direct seller notifications. Admin-only report exports are available as Excel-compatible CSV and print-friendly reports that can be saved as PDF.

### Shared account and security behavior

- All state-changing forms use CSRF protection and role/ownership checks.
- Users must verify their email before login; verification and password reset use expiring, single-use OTPs and links.
- Notifications are available to authenticated users, including buyers, sellers, mixed accounts, and administrators.
- Sessions are refreshed when account status or role changes; suspended/inactive accounts cannot continue normal access.
- Listing ownership, order ownership, seller ownership, and administrator permissions are checked on the server for every protected action.

### Role-to-route reference

| Role | Primary routes | Protected by |
| --- | --- | --- |
| Public/guest | `index.php`, `bike.php`, `login.php`, `signup.php`, `forgot-password.php`, `report.php` | Public access or login/report validation |
| Buyer / both | `cart.php`, `checkout.php`, `payment.php`, `orders.php`, `bids.php`, `bid.php` | `require_buyer_area()` or login checks |
| Seller / both | `seller.php`, `sell.php`, `edit-listing.php`, `seller-profile.php` | `require_seller()` or login checks |
| Administrator | `admin.php`, `admin-seller.php` | `require_admin()` |

The shared `notifications.php`, `logout.php`, and account/authentication flows are available to authenticated users as appropriate. The public storefront remains available to every visitor, but actions such as adding to cart, bidding, selling, checkout, and administration require the corresponding account role.

## Why CSS is missing when running a page with PhpStorm’s Play button

`index.php` (and the other legacy pages) live in the project root, while styles, scripts, and images live in `public/assets/`. Before this fix the header used relative links like `assets/css/base.css`, so running `index.php` from PhpStorm’s built-in server made the browser request `/assets/css/base.css` (404), leaving only unstyled HTML. Opening a PHP file as `file://` also skips PHP/Apache entirely.

The app now builds every asset URL through `asset_url()` in `app/helpers.php`. It detects the public directory for both of these modes:

- correct web-root mode: `/assets/...`
- PhpStorm project-root mode: `/public/assets/...`

For the cleanest result, run the app through Apache or the built-in router instead of opening a single root file:

```sh
php -S 127.0.0.1:8080 -t public public/index.php
```

Then open <http://127.0.0.1:8080/>. In PhpStorm you can create a **Shell Script** run configuration with that command, or configure **PHP Web Page** with the XAMPP Apache server (`http://bike-bazaar.test/`) after setting the virtual-host document root to `public/`. After changing assets, press **Ctrl+Shift+R** to bypass the browser cache.

## Google sign-in

Google sign-in uses OAuth 2.0. It cannot work until you create your own Google Cloud OAuth client, because Google requires a client ID and secret that belong to your deployment. The **Continue with Google** button is always shown on the login and sign-up pages; while credentials are missing it is disabled and labelled as not configured.

1. Open <https://console.cloud.google.com/apis/credentials> and create an **OAuth 2.0 Client ID** of type **Web application** (configure the OAuth consent screen first if prompted).
2. Add the exact callback URL as an **Authorized redirect URI**:
   - Default XAMPP URL: `http://localhost/bike_bazaar_project/public/auth/google/callback`
   - Custom virtual host (for example `bike-bazaar.test`): `http://bike-bazaar.test/auth/google/callback`
   - Production: `https://your-domain.example/auth/google/callback`
3. Put the client ID and secret in the project-root `.env` file (or Apache `SetEnv`):

```env
BB_GOOGLE_CLIENT_ID=your-client-id.apps.googleusercontent.com
BB_GOOGLE_CLIENT_SECRET=your-client-secret
BB_GOOGLE_REDIRECT_URI=
```

`BB_GOOGLE_REDIRECT_URI` is optional. When it is blank, the app builds it from `BB_APP_URL` as `<BB_APP_URL>/auth/google/callback`, so make sure `BB_APP_URL` is the same URL you registered in Google Cloud Console. Set `BB_GOOGLE_REDIRECT_URI` explicitly only if the callback URL differs from `BB_APP_URL`. Restart Apache after changing Apache environment variables; `.env` changes take effect immediately.

The OAuth flow uses state, PKCE, server-side HTTPS requests to Google's token and user-info endpoints, and only accepts verified Google email addresses. Never commit OAuth secrets to this project.

## Images and report exports

Bike uploads are validated and saved to `public/bikes/uploads/`; the database stores a relative path such as `bikes/uploads/<generated-name>.jpg`, not image bytes. Later, a cloud storage adapter can save the provider-returned URL or object key in the same `image_path` field.

Administrators can download the reports as an Excel-compatible CSV or open a print-friendly report and choose **Print / Save as PDF** in the browser. Export access requires an administrator session.

## Production configuration

Production configuration is read from optional `BB_*` entries in a project-root `.env` file (outside `public/`) or from real server environment variables, which take precedence. Copy `.env.example` to `.env`, fill in real values, and make sure the PHP/Apache user can read it (for example `sudo chown www-data:www-data .env && chmod 600 .env`, or `sudo chgrp www-data .env && chmod 640 .env`). If the web server cannot read `.env`, the app silently falls back to `config/config.php` defaults (log mail driver and local DB credentials). Never commit `.env`; it is ignored by git.

Key production steps:

1. Create a dedicated MySQL/MariaDB user with access only to the Bike Bazaar database and a strong unique password.
2. Import `database/schema.sql` (schema only — no demo users, bikes, orders, OTPs, or rate limits). Do **not** import `database/setup.sql` into production.
3. Create the administrator account: `php scripts/create_admin.php admin@your-domain.example`.
4. Protect `.env` (outside `public/`, mode `600` or `640` owned by the deployment/web user) or inject environment variables through your hosting panel.
5. Point the web server document root to the project's `public/` directory, enable HTTPS, and route unknown paths to `public/index.php`.
6. Set `BB_APP_URL` to the HTTPS URL, `BB_DEBUG=0`, `BB_AUTO_MIGRATE=0`, a unique `BB_APP_KEY`, and `BB_PAYMENT_MODE=psp_required` until Safepay merchant onboarding and production verification are complete.
7. Configure real SMTP credentials. For reliable inbox delivery, add SPF, DKIM, and DMARC DNS records for your sending domain.
8. Replace the bank details, phone, email, address, map coordinates, hours, and social links with real business values.
9. Make `storage/` and `public/bikes/uploads/` writable by the PHP/Apache user only; avoid `777` permissions.
10. Run `php scripts/check_production.php` and fix every `[FAIL]` item. Resolve the warnings before launch, set up database/backups and log monitoring, and make sure old demo accounts do not exist.

The local demo adapter only approves fake card details. For production, keep `BB_PAYMENT_MODE=psp_required` to disable card checkout, or set `BB_PAYMENT_MODE=safepay` with production credentials after testing the hosted checkout and server-side payment verification. Bank transfer checkout remains available in either mode.

## Language, hosting, and file structure

- **Language:** server-side PHP 8.0+ (verified locally on PHP 8.0.30; PHP 8.2/8.3 recommended for production), with MySQL/MariaDB for data. The front end uses Bootstrap 5.3.3, jQuery, and small vanilla JavaScript modules bundled locally under `public/assets/`. There is no Node build step and no CDN requirement.
- **Hosting needed:** yes, for the public site to be reachable. A PHP-capable host with MySQL/MariaDB, HTTPS, SMTP access, and a configurable document root is required. Shared hosting can work only if PHP 8.1+ and the document root can be set to `public/`; a VPS or managed PHP host is recommended for control over permissions, backups, TLS, and firewall/WAF rules.
- **Web root:** expose only `public/`. Keep `app/`, `config/`, `src/`, `database/`, `scripts/`, `storage/`, `vendor/`, `.env`, and `README.md` outside the public document root. The included `.htaccess` deny files are defense in depth and do not replace a correct document root.
- **Structure:** `public/` contains the front controller, static assets, and uploads; `app/` contains bootstrap, config helpers, database/OTP/mail/auth/marketplace functions; `src/` holds PSR-4 controllers, services, and repositories; `config/` holds configuration defaults; `database/` holds schema/seed SQL; `scripts/` holds CLI maintenance and preflight tools; `storage/` holds runtime logs.

## Security status and go-live hardening

Implemented in this codebase:

- PDO prepared statements with emulated prepares disabled, CSRF tokens on state-changing forms, output escaping, role-based access checks, password hashing with `password_hash`, and secure session cookie settings.
- Security headers and a Content Security Policy (self-hosted scripts, restricted frames/objects), plus `X-Powered-By` removal.
- Hashed, expiring, single-use email OTPs and hashed verification/reset tokens with transactional consumption, cooldown/resend limits, and login attempt limits.
- Private-directory deny rules for `.env`, SQL files, logs, `app/`, `config/`, `src/`, `scripts/`, `database/`, and `vendor/`.
- Production preflight script (`scripts/check_production.php`) that checks HTTPS config, debug/auto-migrate flags, app key, PHP extensions, schema version, OTP/rate-limit tables, SMTP settings, payment mode, and placeholder contact/social values.

Still required before treating the site as production-ready:

- **Payments:** never use `BB_PAYMENT_MODE=demo` for real transactions. Safepay must be merchant-enabled, configured for production, and tested end-to-end; otherwise keep card checkout disabled with `BB_PAYMENT_MODE=psp_required`.
- **Local XAMPP is not production:** it currently serves from the project parent directory (root `.htaccess` blocks sensitive paths as a safety net), runs as a local development user, uses local MySQL `root` with no password, and has `777` storage/upload directories. Move to a production host with document root `public/`, a dedicated database user, and restrictive file ownership/permissions.
- **Secrets:** the local `.env` contains a working SMTP app password and application key. Never commit or share it; rotate the app password if it has been exposed, and use `600`/`640` permissions on the server.
- **Operational hardening:** HTTPS with HSTS, automated off-site database/upload backups, log monitoring and alerting, OS/PHP dependency updates, email SPF/DKIM/DMARC, and optionally a reverse-proxy/WAF rate limit. Consider admin two-factor authentication or IP restriction as a next security improvement.
- **No absolute guarantee:** no web application can be called 100% secure. The items above reduce common risks substantially; continued patching, monitoring, backups, and secret rotation are required after launch.
