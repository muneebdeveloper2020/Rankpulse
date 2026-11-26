# RankPulse feature and acceptance checklist

This is the status of the deployable pilot code, not a claim that live provider or hosting behavior has been certified.

## Implemented and locally tested

- Private owner provisioning; optional local registration; login/logout; tenant-scoped sites, keywords, evidence, reports, and settings.
- Sites and competitor domains. Competitors are read from the same SERP as the tracked site; removing one stops future comparisons while recorded results remain.
- New site onboarding opens a project home with separate Add keywords and Add prompts actions. Project keyword entry supports multiple rows and per-row market, language, and device choices. Project keyword dashboards scope metrics, observed trend, filters, and table results to the selected site. Desktop and narrow-screen flows were reviewed in a local browser.
- Google organic combinations by site, keyword, country, language, and desktop/mobile. CSV import, filtering, sorting, pagination, pause/resume, frequency changes, archive/restore, and a per-workspace combination limit.
- Scheduled DataForSEO Standard task submission with a global daily cap, safe handling of definite rejection versus uncertain submission, polling, status/error history, cost recording, and 30-day raw evidence retention.
- Best organic group rank within the checked top 20, plus a distinct outside-depth state. Malformed provider results cannot be silently reported as no rank. SERP element presence is shown separately and never labelled as AI brand visibility.
- Date-bound dashboard, movement, history, trend, competitor comparison, collection health, CSV export, PDF report, weekly/monthly email schedule, delivery history, schedule edit/pause/archive.
- Profile name/email change with password verification for email, password change, and owner-only workspace rename.
- Automated tests on SQLite and MySQL using provider fakes; Blade compilation; browser review of desktop and narrow keyword screens, settings, and reports.
- Separate ChatGPT/Gemini prompt management, scheduled Standard AI task submission and polling, mention and explicit-source citation extraction, answer/evidence history, AI CSV export, AI health and budget. AI tests use fake responses; live AI data has not been certified.

## Requires the owner's external accounts

1. **DataForSEO:** API login/password and funded balance. Sync the organic and AI country/language catalogs, then run small paid acceptance sets in Norway, Sweden, Denmark, United States, Australia, and Saudi Arabia. Verify desktop/mobile positions and ChatGPT/Gemini answer sources, provider task IDs, cost, and evidence against the provider dashboard. Until then, built-in markets are form options, not a live availability guarantee.
2. **Hostinger:** Dedicated site/subdomain, PHP 8.3+, MySQL database, SSH, and a cron job. Perform deployment smoke tests, HTTPS check, database backup and restore drill, and cron timing check on the actual plan.
3. **SMTP:** Configure delivery, then send a test report to an owner-controlled mailbox. Local tests fake mail and do not prove real delivery.

## Deliberately separate future releases

- Billing and self-serve public signup, invitations, customer permissions, branded reports, timezone preferences, password reset, alerts, and richer agency administration.
- Additional AI platforms and customer-facing scheduled AI PDF/email reports.
- Technical SEO crawling and assisted fixes as a distinct module with site ownership, preview, and rollback.

No Google rank tracker can guarantee a universal position: results can change by time, location, device, language, and personalization. This app records the measurement context and evidence for each check.
