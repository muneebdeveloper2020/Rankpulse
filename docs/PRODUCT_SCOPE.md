# Product scope and next releases

## Release 1: rank tracking and reports

The billable unit is a site + keyword + Google organic + location + language + device combination. One provider task checks a top-20 SERP; competitor domains are extracted from that same response. The dashboard reports only successful checks. A domain absent in the checked depth is `not_found`, and provider errors are separate from rank 100 or zero.

This release serves solo SEO consultants and small agencies that need country/device positions, movement, competitor comparisons, CSV/PDF exports, and scheduled client reports. It caps provider submissions globally and per workspace. It does not promise live ranking data where no collection has completed.

Current pilot controls include private owner provisioning, editable profile/password/workspace name, keyword pause/frequency/archive/restore, competitor removal, and report schedule edit/pause/archive. Raw SERP JSON can be downloaded during the retention window. Public registration is disabled by default in production.

## Release 2: paid access and agency workflow

Add billing, per-plan entitlements, invitations, customer-facing report branding, timezone preferences, multiple owners, password reset, and a dedicated audit/admin interface. Keep registration closed until a customer can be authorized and charged safely. Add alert thresholds and report templates after the core data is trusted.

## AI answer visibility module

ChatGPT and Gemini prompt checks run through DataForSEO Standard AI scraper tasks. Each prompt is tied to a site, brand and optional aliases, platform, country, language, and frequency. A completed answer yields separate brand-mention and own-site-citation observations, cited source URLs, answer text, cost, and downloadable raw evidence. Retrieved search results alone do not count as answer citations. AI checks have their own daily budget and prompt limit. The UI and CSV exports keep these observations separate from Google organic rank.

The module still requires live provider acceptance checks for each target market and language. It does not measure all AI platforms or guarantee identical answers across runs. Billing and customer-facing AI PDF/email reports are later work.

## Separate products or modules

- **Additional AEO/GEO sources**: add platforms only after their data access and source semantics are verified. Keep provider-specific evidence and context.
- **Technical SEO**: crawl pages, identify broken links, indexability, metadata, Core Web Vitals integrations, and structured data. Keep automatic fixes out of the tracker. A fix tool would need site ownership, preview, rollback, and explicit publishing controls.

No automated claim of “100% accurate rankings” is possible: SERPs vary by time, location, personalization, language, and provider. The product records the exact location/device/depth and provider evidence for every check so customers can understand a result.
