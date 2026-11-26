# Hostinger Premium deployment

Use a **dedicated new site or subdomain**, so existing websites in the hosting account are untouched:

```
/home/u12345678/domains/tracker.example.com/
  rankpulse/      # private application: .env, vendor, app, database, storage
  public_html/    # copy of rankpulse/public only
```

The actual account path and PHP binary must be checked in SSH. Do not point the web root at the application directory or place `.env`, `vendor`, `storage`, or `database` in `public_html`.

## Before upload

1. Add the dedicated site/subdomain in hPanel, enable HTTPS, and confirm its document root. Check the PHP version for the hosting plan; this app requires PHP 8.3+. Changing the PHP version may affect other sites on the same plan, so inspect them first.
2. Create a new MySQL database and user for RankPulse. Record credentials in a password manager.
3. Confirm SSH and Composer 2 are available. On shared hosting, available memory and execution limits should be tested with `composer2 install` before relying on a launch date.
4. Get a DataForSEO account's API login/password and a funded balance. Get SMTP credentials if scheduled email is desired. These are user-controlled signup and credential steps.

## Install

1. Upload the project source to the private `rankpulse/` directory, excluding local `.env`, `vendor/`, `node_modules/`, `database/database.sqlite`, `.git/`, tests, and local logs. Retain `composer.json`, `composer.lock`, app source, config, routes, views, and migrations.
2. In SSH, change to the private app directory and run `composer2 install --no-dev --prefer-dist --optimize-autoloader`. If Hostinger's command is `composer` instead of `composer2`, use the installed Composer 2 binary.
3. Copy `.env.example` to `.env`. Configure `APP_NAME=RankPulse`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://tracker.example.com`, `DB_CONNECTION=mysql`, the database fields, `SESSION_SECURE_COOKIE=true`, `RANKPULSE_REGISTRATION_ENABLED=false`, DataForSEO credentials, and SMTP fields if used. Restrict `.env` file permissions. Never paste API credentials into Git or a chat.
4. Run `php artisan key:generate`, `php artisan migrate --force`, `php artisan optimize`, and `php artisan about` from the private app directory. Verify storage and `bootstrap/cache` are writable by the PHP process.
   Project logo uploads use the private local disk under `storage/app/private`; keep that directory writable and include it in backups. No public storage symlink is required.
5. Copy the **contents** of `rankpulse/public/`, including `.htaccess` and `css/`, into the dedicated site's `public_html/`. Replace `public_html/index.php` with [`public-index.php`](public-index.php). Its sibling `../rankpulse` path must match your actual directory layout. Check `https://tracker.example.com/login` and ensure `https://tracker.example.com/.env` and `/vendor/autoload.php` are inaccessible.
6. Keep `RANKPULSE_REGISTRATION_ENABLED=false`. Run `php artisan rankpulse:create-owner` over SSH; it prompts for the owner's details and hides the password as you enter it. Never leave open signups enabled for the pilot without billing or an invitation control.
7. With the owner's DataForSEO credentials configured, run `php artisan rankpulse:sync-locations` and `php artisan rankpulse:sync-ai-catalog` once. Add one low-volume organic combination and one weekly AI prompt, then run `php artisan rankpulse:collect` and `php artisan rankpulse:collect-ai`. Tasks may complete later; run the commands again and verify completed checks, the organic position or genuine outside-depth state, the AI answer/mention/citation evidence, and provider costs in the health page. These are live paid API acceptance tests.
8. In hPanel, add a **Custom** cron job running once every minute (UTC schedule): `/usr/bin/php /home/u12345678/domains/tracker.example.com/rankpulse/artisan schedule:run`. It drives organic and AI collection every 30 minutes. Use the actual PHP CLI path and actual domain path from SSH. Test the command manually first; hPanel's PHP cron entry may not accept shell redirection or extra arguments.
9. If SMTP is configured, create a test schedule to an email address the owner controls and verify delivery and the `report_deliveries` record. The app currently uses UTC; timezone preferences are a later feature. Hostinger cron scheduling is also UTC.

## Updates

Back up the MySQL database and `.env` first. Upload the new source, run `composer2 install --no-dev --prefer-dist --optimize-autoloader`, `php artisan migrate --force`, then `php artisan optimize`; sync public assets from `public/`. Keep `.env` and `storage/` intact. Smoke-test login, a report, collection health, and the cron output. Use a staging site before schema changes affecting live data.

The source package is ready for this procedure, but a real Hostinger deployment cannot be certified until the hosting account, domain, provider credentials, and SMTP information are available.
