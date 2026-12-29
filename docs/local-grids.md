# RankPulse local ranking grids

## Developer handoff

Start on a clean integration branch based on the deployment revision. Use either GitHub or the enclosed patch, once.

    git fetch origin codex/local-grids
    git cherry-pick 080f6f2
    git cherry-pick FETCH_HEAD

For the offline ZIP, extract the files and run `git am /path/to/local-grids.patch` instead. Test with an isolated test database using `php artisan test --filter LocalGridTest` and the team access suite. Back up the live database before deploying, include the new public assets, and run the following on the server.

    php artisan migrate --force
    php artisan config:clear
    php artisan route:clear
    php artisan view:clear

The migration adds local_grids and local_grid_usage. Reverting the code can leave both tables intact. Rolling the migration back deletes grid history and usage. No new npm build, queue, or scheduler is required.

Skip the first cherry-pick if the original local grids module is already installed. For an existing install using the ZIP, apply only the second patch in the mailbox with git am after splitting the messages, or use the GitHub update. The second migration adds nullable profile_id. Existing grids keep their matching behavior.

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
