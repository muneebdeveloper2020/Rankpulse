# RankPulse

RankPulse is a multi-workspace Google organic rank tracker with a separate AI answer visibility module. It runs on PHP 8.3+, MySQL 8+, and a one-minute cron job. It has no Node server, Supabase, Vercel, Redis, or always-on queue worker. The checked-in CSS and JavaScript are served directly; production does not need an npm build.

## Implemented release

- Accounts and isolated organization workspaces with a 250-combination limit.
- Sites, competitor domains, keyword combinations, CSV import, pause/resume, frequency editing, and archive/restore with history retained.
- Each new site opens a project home with **Add keywords** and **Add prompts** paths. Project keyword entry accepts multiple rows with individual country, language, and desktop/mobile choices. The project dashboard shows only that site's keyword counts, observed rank trend, filters, and collection states.
- The project switcher includes **Add New URL**, which opens a project form in place and takes the user straight to the new project after saving. Validation errors reopen the form with its previous values.
- Google organic SERP collection through DataForSEO Standard tasks: country, language, desktop/mobile, top 20, daily/3-day/weekly frequency.
- Six built-in markets: Norway, Sweden, Denmark, United States, Australia, Saudi Arabia. After an authenticated catalog sync, all DataForSEO-supported country and language options can appear in the form. Actual availability must be confirmed against the live provider account.
- Dashboard, rank movement, dated keyword history, competitor positions from the same SERP, honest no-rank and provider-error states.
- Per-project rank alerts for configurable position drops, leaving the top 10 or top 20, and ranking URL changes. Alerts appear on the project page; a scheduled command sends one daily summary per user across accessible projects when production mail is configured.
- CSV export, on-demand PDF reports, weekly/monthly email schedules with editing and archiving, delivery history, collection health and cost estimate.
- Profile, password, and owner-only workspace-name settings. Raw provider evidence is downloadable for 30 days.
- Daily provider task cap and nonduplicating task claims. Timed-out submissions stay `submission_unknown` to avoid blindly reposting a potentially charged task.
- Separate ChatGPT and Gemini prompt tracking through DataForSEO Standard AI scraper tasks. Brand mentions, explicit answer-source citations, saved answer text, raw evidence, CSV export, platform/market/language context, and AI-only task budget and collection health.
- Local Polaris-inspired Web Components for the shell, navigation, segmented date controls, and keyword/prompt fields, with accessible focus, validation, and mobile behavior. See [interface components](docs/UI_COMPONENTS.md).
- Project images use a best-effort favicon lookup with a letter fallback. Owners can upload a PNG, JPG, or WebP logo (up to 1 MB); uploads are stored privately and served only to the owning workspace. The upload overrides the favicon in the project banner, project switcher, and site cards.

Technical SEO crawling, automatic site fixes, billing, and self-serve public signup are **outside this release**. AI answer metrics are observations from collected answers, never Google organic positions. See [product scope](docs/PRODUCT_SCOPE.md).

## Local development

1. Install PHP 8.3+, Composer 2, and MySQL 8+ (or SQLite for quick local UI work).
2. Run `composer install` in this directory.
3. Copy `.env.example` to `.env`, run `php artisan key:generate`, and configure `APP_URL`, database connection, and optionally the provider credentials. Keep `.env` private.
4. For a local owner account, set `RANKPULSE_REGISTRATION_ENABLED=true`. Run `php artisan migrate`, then `php artisan serve` and register at `/register`.
5. Set `RANKPULSE_REGISTRATION_ENABLED=false` and run `php artisan config:clear` if you want to close new signups. In production, create the first owner with `php artisan rankpulse:create-owner` over SSH so registration can stay disabled until billing or invites are implemented.
6. With valid DataForSEO login and password in `.env`, run `php artisan rankpulse:sync-locations` and `php artisan rankpulse:sync-ai-catalog` once, then `php artisan rankpulse:collect` and `php artisan rankpulse:collect-ai`. Running `php artisan schedule:run` every minute in cron runs both collectors every 30 minutes and report delivery hourly.

`MAIL_MAILER=log` is suitable for development; scheduled email delivery requires working production SMTP settings. No paid provider calls occur when DataForSEO credentials are blank.

Rank alert emails run through the existing one-minute `schedule:run` cron at 08:00 application time. Apply database migrations after deployment; projects start with alerts on and a three-position drop threshold. `php artisan rankpulse:send-rank-alerts` can be used to run the digest manually. It sends no mail when the transport is `log` or `array` outside tests.

## Verification

Run `php artisan test --compact` and `php artisan view:cache`. The suite uses provider fakes and covers account/tenant isolation, project onboarding and project-specific metrics, registration control, ranking and AI answer extraction, duplicate task prevention, location catalog, CSV import/export, PDF creation, scheduled delivery, keyword management, settings, and malformed-result handling. Live DataForSEO transactions and production cron/SMTP checks require the owner's credentials.

See [feature and acceptance checklist](docs/FEATURE_CHECKLIST.md) for what has been verified and what still requires live accounts.

## Deployment and operations

Follow [Hostinger deployment](deploy/HOSTINGER.md) for the shared-hosting layout and [operations](docs/OPERATIONS.md) for monitoring, backups, and incident handling. The web server should expose only the contents of `public/`.
