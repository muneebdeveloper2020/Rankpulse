# RankPulse local ranking grids

## Developer handoff

Start on a clean integration branch based on the deployment revision. Use either GitHub or the enclosed patch, once.

    git fetch origin codex/local-grids
    git cherry-pick 080f6f2
    git cherry-pick 899cf14
    git cherry-pick 46b4f0a
    git cherry-pick 708827a
    git cherry-pick FETCH_HEAD

For the offline ZIP, extract the files and run `git am /path/to/local-grids.patch` instead. Test with an isolated test database using `php artisan test --filter LocalGridTest` and the team access suite. Back up the live database before deploying, include the new public assets, and run the following on the server.

    php artisan migrate --force
    php artisan config:clear
    php artisan route:clear
    php artisan view:clear

The migration adds local_grids and local_grid_usage. Reverting the code can leave both tables intact. Rolling the migration back deletes grid history and usage. No new npm build, queue, or scheduler is required.

Skip commits already installed. For v3 apply the last two cherry-picks. The ZIP contains all five commits for a fresh installation. The second migration adds nullable profile_id. The third creates local_grid_profiles and adds the workbook flag. Existing grids keep their original spacing calculations. No AI integration or spreadsheet upload is needed. Customer data belongs in the project database and is excluded from this distribution.

For v4 installations, apply only the last commit. The simplified setup uses the existing database. Deploy the Blade view, JavaScript and CSS together and clear compiled views. Saved businesses open with a keyword and a 5 × 5 default. Grid settings contains the centre, language, spacing and size controls.

## Serper Maps (optional, v4)

Keep the existing SERPER_API_KEY private on the server. Set the following only when paid grid checks are desired. Clear or rebuild Laravel's config cache after editing.

    LOCAL_GRID_PROVIDER=serper
    LOCAL_GRID_LIVE=true
    LOCAL_GRID_DAILY_POINTS=100

This setting is independent of the regular keyword provider. The default grid provider remains dataforseo. Serper mode supports Maps grids and business search only. Each confirmed lookup or point uses one POST to https://google.serper.dev/maps with q, hl and ll. Check the provider dashboard for credit charges per request. A lookup plus a 10 × 10 scan requires 101 requests, so a daily cap of 100 can pause collection. Resume pending points after reset. Avoid switching providers during a scan. Start with a small grid and check the listing ID and locations before scaling.

Serper mode reads the first page up to rank 20. Map centre is a viewport, not a simulated GPS location. A missing match with fewer than 20 distinct usable positions is marked incomplete (?) and excluded from scores. Empty or invalid responses pause the scan. A provider response that contains the target uses its reported position. Manual and historical results remain available with live collection disabled.

## Business directory and worksheet mode

Select New grid, find or paste an exact listing, check the area label, language and centre, then add keywords one per line. Save profile & keywords adds or updates the location within the current project. The active ranking keyword is also included. Cancel closes the editor while keeping the saved profile. Filter the directory by name, address or ID. Select the business and keyword to see its latest saved worksheet or start a fresh check. The latest worksheet may have a different spacing or centre. Check the area and date before comparing. The example grid uses fictional businesses.

Worksheet mode starts at 5 × 5, with 1,500 m between points and 3 km from centre to edge. Change spacing to adjust coverage. Coordinates use 111.32 km per degree latitude and scale longitude by cosine of centre latitude. A1 is northwest, C3 is centre and E5 is southeast. Google Maps links use zoom 14 and the selected language. Opening a link sets the map view, and Google may still personalise results. A direct business redirect has no numeric position. Leave that point unchecked.

Manual mode accepts ranks 1–20 or NF (0 in CSV) for completed searches beyond the top 20. Blank means unchecked. Save observations to record the snapshot. Top 3 share (SoLV) is top-three points divided by checked points. NF percentage uses the same denominator. Top 10 includes the top three. Average rank excludes NF. Paid worksheet scans use depth 20 and zoom 14. The custom Maps grid retains depth 100 and zoom 15. The daily limit counts both business lookups and grid points. The public release has no customer profiles preloaded.

## Choosing a branch

In New grid, enter the business name and city. Search Google Maps opens the Google Maps search in a new tab. Open a specific business, copy the full browser URL and choose Use profile. Supported links include a Place ID or a listing CID. The browser extracts the listing coordinates when present. Short links need to be expanded manually. If using the Google Place ID finder, check the label and manually position the map. The identifier is used as supplied and is not verified by a separate API call.

With live checks enabled, Find here searches near the grid centre and costs one request against the shared daily cap. Choose the correct address. The grid uses the selected ID exclusively, even for duplicate names. Set the ranking keyword separately. Repeat grid reuses the selected ID.

## Using the module

Open a project → Local grids. The Oslo demonstration uses fictional businesses. Choose New grid, enter one term, choose Maps or organic, set the location by coordinates or clicking the map and pick spacing and size. The area name is a label. Use an exact Maps listing name or preferably a Place ID for a specific branch. Organic searches match the project domain and its subdomains. Analysts can view and export accessible projects. Tracking editors can save and run scans.

Select a marker and use Set & next. Alternatively export the blank CSV, keep its point order and coordinates, fill ranks from actual observations and import it. Save observations creates a dated snapshot. Use 1–100 for rank, 0 for absent and blank for unchecked. Use Repeat grid to collect a new snapshot and Compare with to show a previous scan. Use matching settings for meaningful comparisons. Manual scans store a single target. Provider results can also show competitors and listing locations where supplied.

Found and Top 3 use all completed points as denominator. Average rank uses only found positions. Failed, pending and in-flight points are excluded. Coordinates use a local planar approximation. Closely spaced searches can produce identical results.

## Optional live collection

Manual mode makes no SERP requests. Map tiles come from OpenStreetMap and disclose the viewed area to the tile host. Review https://operations.osmfoundation.org/policies/tiles/ before scaling and use a suitable commercial or hosted tile service for high traffic. Leaflet 1.9.4 is bundled with its license.

For paid checks configure DATAFORSEO_LOGIN and DATAFORSEO_PASSWORD privately on the server, set LOCAL_GRID_LIVE=true and LOCAL_GRID_DAILY_POINTS=100, then refresh configuration. This enables paid access for tracking editors across the installation. The daily cap is shared and counts attempts, including failures. One 5×5 grid can make 25 paid requests. Depth and provider pricing affect costs. Verify a small scan first. Keep the tab open. Continue scan only submits pending points. Failed or interrupted requests are never retried automatically. There is no scheduled scanning.

Maps requests use zoom 15 and depth 100. Organic requests use a 100 m radius and depth 20. Both read rank_group. Provider responses can vary by geographic coverage and language. See [Maps](https://docs.dataforseo.com/v3/serp/google/maps/live/advanced/) and [organic](https://docs.dataforseo.com/v3/serp/google/organic/live/advanced/).

## Design references

[Localo](https://localo.com/) and [BrightLocal](https://www.brightlocal.com/) informed the local visibility view. [Whitespark](https://whitespark.ca/) inspired the comparison layout and [Nightwatch](https://nightwatch.io/) the project-based tracking workflow. Business group rollups and multi-keyword scheduled campaigns are outside this version.
