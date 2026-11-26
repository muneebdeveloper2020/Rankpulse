# Operations runbook

## Every day

Check `/health`: organic and AI completed versus submitted/failed/unknown tasks, cost today, separate task caps, and upcoming volume. Confirm the Hostinger cron job is running once per minute and inspect `storage/logs/laravel.log` for exceptions. A `submission_unknown` task requires provider task-ID reconciliation before manual retry; do not blindly repost it.

## Provider costs

The global daily cap is `RANKPULSE_DAILY_TASK_BUDGET`; the per-run cap is `RANKPULSE_BATCH_SIZE`. Each site/keyword/location/language/device combination is a separate provider task. Depth is fixed at 20 in Release 1. Estimate monthly tasks as `sum(ceil(30 / frequency_days))` over active combinations, then apply the provider's current unit price. The health page displays task count and recorded spend; verify actual charges in the provider dashboard.

AI tasks use separate `RANKPULSE_AI_DAILY_TASK_BUDGET` and `RANKPULSE_AI_BATCH_SIZE` caps. Each prompt/platform/location/language check is a paid task. Weekly prompts cost fewer tasks than daily prompts. Compare recorded AI spend and provider task IDs in `/health` with the DataForSEO billing dashboard; the cap controls task count, not an exact dollar amount. The API may charge a task whose submission response timed out.

## Backups and recovery

Back up MySQL daily using the hosting control panel or `mysqldump`, and retain a protected copy of `.env` and uploaded source version. `.env` contains secrets and must not be stored in a public folder. Test restoring a backup to a separate database/site, running `php artisan migrate:status`, signing in, and opening a PDF. Do not test a restore over live data.

## Errors

- **No new checks:** confirm cron output, PHP CLI version, credentials, daily cap, and active keywords with `next_check_at` due.
- **Submitted stays pending:** check provider task status with the stored ID, then run the collector. Provider downtime or quota may delay completion.
- **Submission unknown:** search provider task history/tag `rankpulse-check-<id>` and compare the task ID before deciding whether any retry is safe. The collector also attempts `tasks_ready` reconciliation.
- **AI submission unknown:** search provider task history/tag `rankpulse-ai-<id>`. The AI collector checks `tasks_ready` for tagged completed tasks. A still-unknown task is held and never automatically reposted.
- **AI answer missing or malformed:** inspect the task ID and downloaded evidence if available. Failed or pending checks do not count as absent brand mentions or absent citations. Run `php artisan rankpulse:sync-ai-catalog` after enabling the provider credentials or when market support changes.
- **Email not delivered:** verify SMTP credentials, `MAIL_MAILER`, recipient, cron, and `report_deliveries`. Failed deliveries retry on a later hourly run; check for duplicate emails if a mail provider timed out after accepting a message. `MAIL_MAILER=log` writes messages locally and does not deliver.
- **Report positions missing:** check the report date range and whether the ranking check completed. Outside-depth and failed states are intentionally distinct.

Raw SERP and AI evidence are removed after 30 days by their collectors. Derived history remains. Changes to retention, budget, or provider should be tested in staging before applying them to production.
