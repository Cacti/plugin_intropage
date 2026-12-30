# Changelog

--- develop ---

* issue#560: Send the dashboard add and remove redirects as plain URLs, show the non-shared dashboard message at error level and the custom timespan message at warning level, and use Cacti's message level values in the unit test bootstrap
* issue#572: Show the selected dashboard after one is added, removed or copied on the console page instead of stopping with a TypeError
* issue#568: Average only numeric dataset values and leave the average unset when there are no measurements
* issue#569: Keep the dashboard, date and upgrade tests independent of Pest execution order
* issue#575: Show each panel of a dashboard once and in the user's own order when another user has the same system panel on the dashboard with the same number
* issue#575: Remove a favourite graph with the Remove from Dashboard link instead of adding it again at once
* issue#575: Encode the search text and source of the Panel Library filter, so a text with & or # is searched for as typed
* issue#575: Enable and disable panels in the Panel Library by a submitted form only, not by opening a link

--- 5.1 ---

* issue#499: Fit graph images to dashboard cards and handle graph clicks and failed poller refreshes
* issue#537: Keep the dashboard site and device filters when opening Top 5 details
* issue#541: Treat a failed panel, user or dashboard query as no rows; the poller stopped with a TypeError in intropage_poller_due_panels() when its query failed
* issue#554: Preserve user and group panel permissions when panel queries fail and report unsuccessful saves
* issue#556: Keep new dashboard panel heights and refresh on the first poll, even with incomplete metric settings
* feature#539: Add a Sites panel with device, threshold and maintenance counts per site
* feature#540: Switch dashboards with a dropdown instead of tabs, with the dashboard filters beside it
* feature#540: Keep Site and Device filter changes for the session, with a Save button that keeps them for the dashboard and a Default button that sets the dashboard shown first after login
* feature#542: Open the dashboard settings (dashboard names and panel update frequencies) from the cog in a dialog instead of replacing the page

--- 5.0.2 ---

* security#519: Copy only the panels the receiving user may see when a shared dashboard is used; system panels are placed by reference to their shared row instead of being copied into a per-user row, and copied user panels start empty and due so they are rendered for the receiving user rather than showing the owner's stored result
* security#519: Render and store the panel data row that is due or requested, looked up by its row id and rendered as its owner, in the poller, the dashboard reload and the timespan selector; a lookup by panel id could pick another row of the same panel and re-assign its owner
* security#521: List the Last Threshold Events through Thold's own permission query, limited to the devices the user may see, and only for users holding the View Thresholds realm
* security#521: Check the Threshold and MacTrack realms of the panel user, not of the poller session, when the poller renders these panels for each user
* security#521: Read the Threshold, failed poll and host error trends of the panel user only
* security#523: Check MacTrack and the MacTrack realms in the MacTrack Sites detail view, as the panel does
* security#523: List only the enabled devices the user may see in the Analyze Tree, Graphs, Hosts duplicate hostname and description lists, and link each device to its own edit page
* security#523: Escape the configured NTP and DNS servers in the NTP/DNS panel and the system name in the Info panel, and pass the Spine path through cacti_escapeshellcmd()
* security#525: Quote the poller script path passed to the background poller command
* security#525: Store the console start page only for users with the console realm, and write the login option with a write query
* security#525: Read the panel order only from a list of panel_<id> items
* security#527: Escape panel names, descriptions and the alarm colour in the panel settings form and the detail view
* security#529: Clear cached permission and user-setting data between users when the poller renders per-user panels
* security#530: Record each user's Threshold trend with that user's own graph permissions when the poller collects trends for all users
* issue#519: Reuse the shared row of a system panel when a dashboard adds it (as the Network Command dashboard does) instead of adding another user 0 row each time
* issue#521: Sum host errors by host_id for the Extreme polling trend; the query used a column host_errors does not have
* issue#522: Remove a panel only from the dashboard it was removed on; the panel was taken off every dashboard of the user, and its data row was deleted while other dashboards still placed it
* issue#522: Save only the panel update intervals shown in the settings form; intervals of panels not on the form were reset to 0, so their trends were collected on every poller run
* issue#522: Open the copied dashboard after Use shared dashboard; the redirect URL was HTML-escaped, which dropped the dashboard id
* issue#522: Enforce the limit of nine dashboards when a dashboard is added or a shared dashboard is used, not only in the Actions menu
* issue#522: Place a favourite graph added from the graph pages on the user's first dashboard when Intropage has not been opened in the session, and remove the placements of a replaced favourite graph
* issue#522: Rename only the exact ntp permission key when upgrading from 4.0.2, and repair the ntp_dns_dns key an earlier upgrade from 4.0.2 wrote, which removed the NTP/DNS panel from dashboards
* issue#522: Grant the default panel permissions to users created in User Management on their first dashboard view; the defaults were stored for user 0 because the save hook runs before the new user has an id. No per-user defaults are granted to a user whose group has a saved Intropage permission set (even with every panel unticked), since group and user permissions add up
* issue#524: Colour the Host Alerts panel by its most severe row and list down, falling, recovering and up hosts in that order
* issue#524: Cut device names by character in the Host Alerts and Top5 panels so multibyte names are no longer shown empty
* issue#524: Fix the All count of the Devices detail view and show a message to a user without devices
* issue#524: Add in to out in the Busiest traffic average and take it and the Busiest interface error average over the listed devices
* issue#524: Turn the Syslog panel yellow on alerts, the Boost panel red above 95% of its threshold, and draw the Poller 24h average as an average
* issue#525: Treat a stored panel permission set that cannot be decoded as granting nothing, instead of raising a PHP warning
* issue#525: Leave an existing placement as it is when the same panel is placed on a dashboard again, instead of failing on the primary key
* issue#526: Declare the dashboard table's primary key when it is created, and add the panel placement key in the 3.0.0 upgrade only when it is missing, so a reinstall over existing tables no longer fails
* issue#526: Give last_trend_update a default on install and on existing installs that lack one; a strict-mode server refused panel data rows that did not name it
* issue#526: Run the legacy include/ cleanup once instead of on every request, and log a directory that cannot be removed once
* issue#527: Delete a removed user's dashboards and auto-refresh marker, and purge those of users that no longer exist
* issue#527: Remove the unused Maintenance panel branch of the panel reload, and build the remove-panel URL without a slash after the page
* issue#528: List the log of every enabled URL in the Webseer panel and detail view, not only the first URL
* issue#528: Count only enabled Servcheck tests that ran as OK or error; disabled and never-run tests are no longer errors
* issue#528: Limit the Servcheck and Syslog information_schema lookups to the current database
* issue#528: Show every row of the 48 Hour Extreme Polling detail and count every poller in the Poller Information panel and detail
* issue#528: Close the Host Alerts table once, and link the Analyze Cacti Log counts to clog.php under the Cacti URL path
* issue#528: Replace the Top5 poll ratio 0.5/more choice, which had no yellow level, with 0.5 / 0.8 Yellow / Red
* issue#528: Leave data sources without traffic in out of the Busiest traffic average and show each interface's peak utilization
* issue#531: Step the dashboard panel grid down on narrower screens again: 3 columns up to 1200px, 2 up to 960px and one panel per row up to 760px, in the standard and dense layouts, with full-width panels spanning the row and row spans kept
* feature#508: Add a full-width panel size and a dense layout that each dashboard can switch to from the Actions list, with tighter gaps, aligned rows, 4 or 6 columns and Card API colours mapped for Midwinter
* feature#510: Add the Data Source Ticker panel, showing pinned or the busiest traffic, CPU and ping data sources with their DSStats value and change against the daily average, limited to the devices and graphs the user may see
* feature#518: Let a Data Source Ticker pin be marked lower is better by a tilde after its entry in Ticker Data Sources (for example `20:ping~`), so a falling polling time or latency shows green and a rise red; the arrow still shows the real direction, and pins without the tilde colour as before
* feature#532: Add a Device filter beside the Site filter of a dashboard, listing only the devices the user may view within the chosen sites; the Top/Bottom 5 panels, Degraded Devices and the Site Map follow the dashboard's site and device, and other panels are unaffected
* feature#533: Add a panel palette, a side drawer listing the panels a user may add, grouped by category and searchable, that adds a panel on click, on Enter or when dragged onto the dashboard; and resize a panel by dragging its edges, snapping to quarter, half or full width and 1 to 3 rows, saved for that dashboard

--- 5.0.1 ---

* security#506: Escape the log lines shown in the Analyze Cacti Log Details view
* security#507: Check the graph permission when a favourite graph is added and each time the Favourite Graph panel is shown; a graph the user may no longer view shows a placeholder without its title or image
* issue#491: Sync js/cards.js with the Cacti core Card API controller (Cacti/cacti#8928): defer a card refresh until an in-flight grow or shrink settles so it no longer reverts the resize, target drops by row start so a taller card no longer captures a drop in a later row and a dragged card alone in its row no longer jumps up a row, and bind the add-card control once so a re-initialised grid receives added cards
* issue#491: Return the resize request and its follow-up panel reload from the Card API onResize hook so a refresh of that panel waits until the resize has landed
* issue#492: Read the Bottom Availability alarm levels in their stored yellow/red order; devices between the two levels were shown red and devices below both levels yellow
* issue#493: Register panels added to the library after install on upgrade and at the next poll, so they can be added to a dashboard without a manual library refresh
* issue#496: Keep the Network Command captions, Site Map notes and empty-state text legible on the Sunrise and Paper Plane themes; their dimmed colour could stay black on a dark panel
* issue#498: Bundle css/card-widgets.css, a byte-identical copy of the Cacti core Card API chart-widget stylesheet (Cacti/cacti#9322, Cacti/cacti#9323), and load it only on cores that do not ship include/css/card-widgets.css, so card bodies can use the shared .cc* chart widgets, including the CSS-only progress ring, on older cores
* issue#503: Style the Panel Library Enabled/Disabled pills like the core device status pills, with per-theme colors for Deepness, Dark, Midwinter, Sentinel and Sunrise, and show Disabled in grey rather than red
* issue#504: Make the Midwinter light dashboard tabs and breadcrumb legible on Cacti 1.2.x; the selected tab showed near-black text on a dark tab and the links were a pale blue on white
* issue#512: Publish, at the next poll, panels a plugin registered during its own install, before its plugin_config row existed
* issue#512: Seed a newly published registered panel as due, so the next poll fills it instead of showing "No Data Present" for a full refresh interval
* issue#512: Store rendered panel data as MEDIUMTEXT so larger panels are no longer truncated
* issue#513: Show a panel's content at the height it has on the dashboard being viewed; a panel resized on one dashboard kept the rows rendered for the stored height (by the poller or another dashboard), so a panel set to normal showed double-height content. When the heights differ the panel is now rendered live without storing the result, and a resize of a panel's only placement also updates the stored height
* issue#513: Keep a panel's card in place when its up/down height arrow is used; the resize hook resolved with the reloaded header and body, which the Card API took as replacement markup for the whole card, so the card was replaced by the bare fragment until the page was reloaded
* issue#514: Record the Boost History memory trend as the summed size of every Boost table, and zero while Boost is renaming its tables, and draw older empty samples as zero; an empty sample stopped the poller with a TypeError and Cacti disabled the plugin
* issue#514: Fall back to the one hour default when the Important Period setting was never saved; the empty value broke the host alert SQL, stopped the poller with a TypeError and Cacti disabled the plugin
* issue#515: Render a system panel as user 0, the same as the poller, when a dashboard view renders it for a filter or for the dashboard's own height (and on a forced reload); the result is cached and shown to every viewer, so it ran in the session of whichever viewer rendered it first. The viewer's per-user session caches (realms, user settings, tree and simple permissions) are set aside while it renders, so it gets user 0's realms and settings too, and the viewer's session is restored afterwards, also when the panel fails. Creating the Network Command dashboard and changing the timespan no longer render system panels in the viewer's session; the poller keeps them current
* issue#515: Drop the cached renders of a user's panels when the user picks another timespan, so resized or filtered trend charts follow the new timespan at once instead of when the cache expires
* issue#515: Reuse cached renders of resized or filtered chart panels within their refresh interval; charts were forced to re-render on every load and auto refresh, which skipped the render cache but still rewrote it each time
* feature#493: Add the Network Command panels - Network Availability and Average Latency with trend sparklines over the dashboard timespan, Active Incidents (read from breached thresholds when Thold is enabled, or from device status, chosen by the new Incident Source setting), Monitored Devices, a Site Map of Cacti sites drawn on a built-in world outline with no external requests, Degraded Devices and Data Collector Status - and an Actions entry that adds them as a "Network Command" dashboard
* feature#493: Let plugins draw links between sites on the Site Map through the `intropage_site_map_arcs` hook
* feature#493: Let the Site Map show the extent of the sites or one country with its neighbours' borders, chosen by the new Site Map Area setting, from bundled Natural Earth country outlines
* feature#493: Add a stylesheet for the Sentinel theme
* feature#512: Support dashboard cards shared by other plugins: the cards that apcupsd, mikrotik, servcheck, hmib, mactrack, flowview, topx, syslog, alarmmanager and restapi register as Intropage panels can be filtered by Site, keep their own order and height on every dashboard, and are filled by the poller without crashing it
* feature#512: Show a Site multi-select in the toolbar of a dashboard holding a registered panel that declares the `site` request variable (an exclusive All Sites option first; core's select2 "N Selected" multi-select where Cacti ships select2, else jQuery UI MultiSelect), save the selection per user and dashboard without a Save button, and pass it to the panel's update function as `$panel['vars']`; a filtered panel is rendered for the viewer without storing the result and shows a funnel glyph listing the selected sites
* feature#512: Add the `numeric_list` request-variable type for registered panels, validated like Cacti's numeric lists and returned as a list of integers
* feature#512: Add a panel without reloading the dashboard: only the new card is appended and loaded, and the filter bar and the Panels menu refresh on their own (also after removing a panel), with a full reload as the fallback
* feature#513: Reuse a panel render made for a dashboard's own height or an active filter until the panel's refresh interval has passed (new table `plugin_intropage_panel_render_cache`, keyed by panel, height and filter values), so costly panels no longer run on every reload and auto-refresh of each viewer; a forced reload still renders anew
* feature#513: Keep a separate layout on every dashboard: the order and height of a panel are stored on its dashboard placement (new nullable `height` column on `plugin_intropage_panel_dashboard`, seeded from the panel data on upgrade), so moving or resizing a panel no longer changes the other dashboards that show it; new placements start from the panel's default order and height, and "Use shared dashboard" copies the shared order and heights
* feature#516: Add an Emerald theme stylesheet (css/emerald.css) that matches the Emerald core theme's www.cacti.net palette

--- 5.0 ---

* security#383: Escape panel output (device, data-source, service-check, webseer, maint, host-description and admin-alert values, and the shared-dashboard name) that was rendered without html_escape
* security#397: Add a version-safe CSP nonce (`plugin_intropage_csp_nonce()`) to every inline `<script>` tag so pages stay compatible with Cacti's Content-Security-Policy nonce enforcement, while falling back cleanly on older Cacti releases that lack the `CactiSecureHeaders` class
* security#432: Encode pie and treemap chart columns as JSON so device template names can no longer end the string in the inline chart script
* security#432: Check the panel permission when a panel is added, reloaded or opened in the detail dialog, not only when the dashboard renders
* security#432: Accept dashboard actions that change data (add, remove, resize, settings, sharing, login option) only as POST so they carry Cacti's CSRF token; the favorite-graph button and the panel tools now post
* issue#316: Fix php error when db check skip huge db
* issue#318: Fix NTP time does not function in Windows environment
* issue#327: Move Timespan from action menu
* issue#330: Fix cannot add favourite graph to dashboard
* issue#344: Fix navigation
* issue#353: Add CI workflow and Custom Agents
* issue#358: Fix servcheck plugin panel
* issue#369: Fix invalid paths in plugin_hooks
* issue#383: Fix correctness bugs in the extrem, alert, top5, thold and syslog panels and the settings action handler
* issue#399: Rename `tests/Security/Php81FunctionGuardTest.php` to `tests/Security/PhpCompatibilityTest.php` to match the naming convention used across the Cacti plugin fleet; the test content (guarding post-8.0 function usage for this plugin's PHP 8.0 floor) is unchanged
* issue#400: Bring every PHP file to PHPStan level 8 with zero errors and add native parameter/return type declarations, fixing several latent bugs uncovered in the process (a fatal maintenance-panel render that called a two-argument function with none, undefined column counters that misaligned the 48-hour extremes table, a misplaced parenthesis in the per-user/group save button, un-narrowed database-row accesses, and a log-size threshold that only detected 2GB overflow on 32-bit builds)
* issue#403: Enforce patch coverage of changed lines in CI and remove the inert COMPOSER_ROOT_VERSION env from the Pest step
* issue#404: Measure CI coverage with xdebug instead of pcov so the plugin's own sources are instrumented (pcov auto-scopes to the Composer root and skipped cacti/plugins/, leaving the patch-coverage gate with nothing to measure)
* issue#407: Rename the plugin's stylesheet directory from `themes/` to `css/`; the old directory is tombstoned in `manifest.json` and removed on upgrade
* issue#407: Move the plugin's library directory from `include/` to `includes/` and re-register the affected hooks on upgrade (a `plugin_hooks` file repoint in `intropage_upgrade_database()`) so existing installations load them from the new path
* issue#409: Load Thold's relocated function library from `includes/functions.php` (with a legacy `thold_functions.php` fallback) and skip the threshold poller when Thold's API is unavailable, so intropage no longer fatals after Thold moved its functions out of the plugin root
* issue#415: Fix a fatal `Cannot redeclare intropage_get_allowed_devices()` that disabled the plugin on installs upgraded from the old `include/` layout; `intropage_config_arrays()` now repoints any stale `plugin_hooks` row and removes the leftover `include/` directory on the earliest per-page hook, before a stale hook can load a second copy of the library
* issue#419: Align the panel titlebar height with Cacti's `html_start_box` per theme and vertically center the panel action icons within the titlebar
* issue#419: Add intropage stylesheets for the remaining Cacti themes (cacti, carrot, hollyberry, raspberry) and align the panel titlebar severity colors (green good, red bad, grey unknown) with each parent theme's device-status palette
* issue#419: Give each theme a self-contained severity palette (warning now follows `deviceRecovering`, red deepened for legible contrast) with a light-theme fallback kept in common.css
* issue#419: Repaint the intropage billboard.js panel charts onto the Deepness theme palette so axis, grid, legend and tooltip elements are legible on the dark theme
* issue#420: Keep the toolbar `Actions`/`Timespan`/`Panels` select2 menus on-screen by shifting the open dropdown left when it would overflow the right edge of the viewport (select2 only flips vertically, and Cacti core's `dropdownAutoWidth` widens the dropdown past the narrow control)
* issue#421: Tune the panel titlebar severity palette per theme so green (good), orange (warning) and red (bad) read as those colors but with theme-appropriate tone and legible text on every theme (replaces the garish/olive green, pure `yellow` and black-on-mid-green text that were copied across all themes); deepness already had this treatment and is unchanged
* issue#422: Show the panel "Reload Panel" glyph as a refresh icon (fa-sync-alt) that spins while the panel reloads, instead of the retweet glyph
* issue#423: Render dashboard panels with a shared, self-contained card chrome (bundled `css/cards.css` + `js/cards.js`, no cross-plugin dependency): a left-hand drag handle and unified per-card tools (grow/shrink height, maximize, reload, remove), replacing jQuery UI Sortable with a keyboard-accessible drag; growing/shrinking a panel now resizes it immediately before the persist+reload round-trip
* issue#424: Pin the CI database image and shared test dependencies, disable persisted checkout credentials, and limit workflow permissions and runtime
* issue#429: Fix the dashboard page not scrolling with the mouse wheel over chart panels: charts were sized from the whole card (header included) and overflowed the card body, turning it into a nested scroller that captured the wheel; charts now keep their server-sized height (which also stops pie/treemap charts growing on every window resize) and card bodies no longer scroll vertically
* issue#429: Keep long Panel Details content inside the dialog and scrollable, instead of spilling under the Close button pane, on themes (e.g. deepness) that force `.ui-dialog-content` to `overflow: visible`; the dialog height is also capped to the viewport
* issue#432: Fix the poller stopping with a TypeError, and Cacti disabling the plugin, when a system panel definition has no data row yet; poller rows without an owner now run as user 0
* issue#432: Fix the upgrade from 3.0.0 or older failing on PHP 8 while converting per-panel permissions
* issue#432: Fix deleting a user group leaving its Intropage permission row behind
* issue#432: Keep a dashboard's shared flag when dashboards are renamed in the settings form
* issue#432: Apply the Intropage Viewer realm check on online remote pollers as well as on the main poller
* issue#432: Delete a user's own panel data row when the panel is withdrawn from them
* issue#432: Restore the hide_disabled user setting when the device lookup fails
* issue#432: Join threshold event permissions for the viewing user only, so events are no longer repeated once per user holding a permission
* issue#432: Look up the panel row before building the details view, so an unknown panel id no longer logs a warning or creates a row
* issue#432: Add end-to-end tests that log in to a running Cacti and drive intropage.php, the poller, the graph_buttons hook and the upgrade, and run them in CI against the installed Cacti served by PHP's built-in server
* issue#432: Add tests/bin/e2e-coverage-report.php, which lists the tests that execute each changed line from the end-to-end Xdebug dumps and the unit XML coverage
* issue#432: Query NTP servers over IPv6 as well as IPv4: an IPv6 address (also in brackets) is used as it is, a name is resolved to its first AAAA and A address and both are tried; the check no longer needs the PHP sockets extension
* issue#432: Fix the first favourite graph of a user without panels not being stored (the priority came out as NULL)
* issue#432: `intropage_add_panel()` and `intropage_remove_panel()` could not work against the current schema; they now log a deprecation warning and return false. Register panels with a register_<name>() function in a panellib file
* issue#432: Stop the poller running panel code, and Cacti logging an authentication error each cycle, for panel rows of users that no longer exist; the rows and their dashboard links are deleted in bounded steps
* issue#440: Give Cacti theme severity indicators contrasting colors for dark details titlebars and light table rows
* issue#442: Keep Carrot theme status indicators legible on coral details titlebars and light table rows
* issue#444: Brighten Dark theme red row markers while preserving panel header colors
* issue#447: Improve Deepness green and red row marker contrast on dark surfaces
* issue#449: Contrast Hollyberry details dots against a neutral badge and darken amber and grey row markers
* issue#451: Improve Midwinter panel text and palette-specific indicators while preserving alert colors in details dialogs
* issue#453: Contrast Modern details dots against a neutral badge and darken amber and grey row markers
* issue#455: Darken Paw amber and grey row markers for contrast on light table rows
* issue#457: Contrast Raspberry details dots against a neutral badge and darken amber and grey row markers
* issue#459: Give Sunrise panel headings readable inherited text on dark backgrounds
* issue#461: Brighten Paper Plane failed-device row markers on dark panel cells
* issue#465: Size panel charts correctly on reload without waiting for a window resize. A panel's chart is drawn by an inline bb.generate() script that a strict Content-Security-Policy can run asynchronously, after reload_panel()'s resizeCharts() has already run; resizeCharts() was then a no-op and the chart kept its generated size until an unrelated window resize snapped it back. reload_panel() now watches the panel with a one-shot MutationObserver (and a wall-clock deadline) and resizes only that chart once it has actually rendered, and line/bar charts are sized from the server-rendered markup (configured height, container-fitted width) like pie and treemap instead of a fixed 100x150
* issue#466: Tolerate a small overshoot over 100% in the busiest Used Space panels so DSSTATS averaging artifacts (e.g. used reading 100.004% of total) no longer log a false "Problem with DSSTAT data" warning; only a meaningful overshoot (over 110%) now warns
* issue#468: Raise the minimum supported Cacti version (the `compat` value in `INFO`) from 1.2.17 to 1.2.29
* issue#468: Sync the built-in `panellib/` panels into the `plugin_intropage_panel_registration` table from the poller whenever a panel file's mtime changes, so the panel library is read from the table instead of being rebuilt from disk on every request
* issue#468: Prefix panel titles by their source in the UI (`Core -` for Intropage's own panels, `Plugin Name -` in title case for panels registered by other plugins)
* issue#468: Fix a typo in the panel auto-unregister cleanup that deleted from the non-existent `plugin_intropage_definition` table instead of `plugin_intropage_panel_definition`, leaving a stale definition row (and raising a SQL error) when a panel's required plugin was uninstalled
* issue#469: Run the CI poller with the shared runner group so RRD files and structured directories pass permission verification
* issue#471: Do not return a phantom empty row when tailing newline-terminated log files; return no rows for empty files
* issue#473: Relocate the shared dashboard card chrome to the standard `js/cards.js` + `css/cards.css` plugin asset paths (from `includes/cards/`) and move the plugin's `intropage.js` to `js/intropage.js`, so all JavaScript lives under `js/`, every plugin that adopts the card interface uses an identical file layout, and the bundle can be promoted to Cacti core unchanged
* issue#473: Load the shared card chrome from Cacti core on 1.2.32+ (`include/js/cards.js` + `include/css/cards.css`) and only bundle the plugin's own copy on older cores
* issue#474: Open the Syslog plugin's own database connection before the Syslog panels query it, so a Syslog database that is separate from Cacti's no longer fails with "Table 'cacti.syslog' doesn't exist"; the panels now skip cleanly when that connection cannot be opened
* issue#479: Refresh README release/source compatibility, installation guidance and source-checked behavior
* issue: Fix support for Cacti 1.3+
* issue: Intropage was not remembering the users desired panel order
* issue: When 'Important First' is set, do a full refresh
* issue: Trend Charts should always be recalculated
* issue: Bulk Walk warning should only be for SNMP devices with Data Queries
* feature#325: Add Boost graphs panels - memory usage, pending records
* feature#326: Add Syslog graphs panels - levels, number of messages
* feature#331: Add variable panel height
* feature#335: Add CPU cores/processes information
* feature#341: Add info about disabled notify admin
* feature#350: Add poller host errors (Cacti 1.3+)
* feature#468: Add a third-party panel registration API so other Cacti plugins can publish their own Intropage dashboard panels without shipping files into Intropage's `panellib/` directory. Plugins call `intropage_register_panel()` (plus `intropage_update_panel_registration()`, `intropage_enable_panel_registration()`, `intropage_disable_panel_registration()` and `intropage_unregister_panel()`) guarded by `function_exists()`; registrations are stored in the new `plugin_intropage_panel_registration` table (owning plugin, callback functions, declared request variables and their types, and the full panel attribute set), merged into the live panel library, and automatically pruned from every dashboard and the poller when their owning plugin is uninstalled. The API is exposed from `setup.php` so it is available to foreign `config_arrays` hooks regardless of plugin order, rejects numeric/over-length/built-in/cross-plugin panel ids, resolves the grant target from the configured admin user (never the current visitor), gates reload/detail dispatch on the `requires` plugin being enabled, seeds a fallback `$registry` category, and invalidates the panel-library cache on every mutation. The panel schema and all API calls are documented in `README.md`
* feature#468: Add a Panel Library management page (Console > Intropage Panels) that lists every registered panel in a filterable table with a source-plugin dropdown and Enable/Disable bulk actions, backed by the poller keeping the registration table in sync with the `panellib/` directory on file change
* feature: Add 24h averages for CPU and poller stats panel

--- 4.0.4 ---

* issue#272: Improve Intropage logging in two places to increase the ability to diagnose issues
* issue#274: Fix dashboard settings issues 
* issue#282: Fix shared dashboard detection 
* issue#284: Data gathering sometimes returns incorrect data   
* issue#290: Fix 24h extrem - failed polls
* issue#294: Fix maint - summer time
* issue#295: Incorrect count of tholds and bulk walk size devices
* issue#302: Incorrect message when DSStats are disabled
* issue#304: Fix incorrect panel color 
* issue#306: Duplicity in trends, gathering data are triggered more times
* issue: Intropage disables itself if syslog is not ordered first in the load order
* feature#31: Add group permission
* feature#259: improve all panels
* feature: Add red/yellow/green indicators to bussiest panels
* feature: Limit database check to size 1GB
* feature: add check for Device Bulk walk size
* feature: Simple permission - optimalization for large installations
* feature: New event highlighting system
* feature: DB check for used/max connections
* feature: Check last run date for reindex, rrdchecker, ...
* feature: Unification of the colour scheme in graphs
* feature: Add plugin servcheck panel

--- 4.0.3 ---

* issue#235: Bussiest panels do not respect permissions
* issue#237: Fix PHP 8.x warning - trim function
* issue#243: Fix PopUp - Error message of missing Intropage permissions 
* feature#226: Panel Devices - add what devices are down and fail date
* feature#228: Add Busiest panel - top utilized ports
* feature#350: Selectable number of lines in panel
* feature: Better trends - line graphs for hosts and tholds

--- 4.0.2 ---

* issue#220: Fix php warning config_form does not exists
* issue: Clear warnings issued on 'busiest' panel when interface traffic is zero
* issue: Ensure that panels with links use callbacks
* issue: Vertical scroll bar was not appearing on some themes
* issue: Fix javascript for displaying topX graph
* feature#203: Add dashboard sharing
* feature#208: Add select all to permissions tab
* feature: Add DNS resolving check
* feature: Change default permission - allow user level panels for new user

--- 4.0.1 ---

* issue#181: Fix autorefresh
* issue#191: Adding panels does not work as expected
* issue#192: Human Readable calculations can result in offset errors
* issue#194: Fix busiest panel display after dsstats reset
* feature#180: Add Mb/MB option
* feature#182: Selectable number of panels per line
* feature#188: Poller output items graph panel

--- 4.0.0 ---

* issue: Attempt to cleanup more memory leaks
* issue: Properly keep panels that have plugin requirements from being selectable
* issue: Don't run the polling functions for the panel if the required plugins are not enabled
* issue: Trend function in panellib analyze requires thold but was not indicated
* issue#143: Swapping out c3 for billboard
* issue#157: No panel can be added after install Intropage
* issue#159: Fix missing fav_graph permission
* issue#162: When user is not logged in, wrong panel data key can cause errors to appear
* issue#165: Fix PHP warning division by zero
* issue#166: Division by zero error
* issue#167: Duplicate attempts to insert user panel settings when no panels allocated
* issue#168: Fix typo in variable name
* issue#169: Shortening the panel name Favourite graph
* issue#171: Better TOP/Bottom5 panel styles
* issue#172: Fix PHP notice when favourite graph exists and timespan changes
* issue#177: Fix PHP error during update from 3.x
* issue#178: Fix missing panel name in log message
* feature#161: Add busiest panels (DS Stats)
* feature#164: Line graph add zoom, pie graph add tooltip percentage
* feature#174: New panel for DSstats (all/null)

--- 3.0.3 ---

* Add user selectable timespan for timeseries charts
* Convert Charting from Chart.js to C3.js
* Add Trend Intervals to gathering sampling data frequency separate from rendering
* Add Windows to Timeseries charts and provide peak and average values for some
* Allow Poller Runtimes to have fractional values stored in trend table
* More fine tuning for mobile devices
* When dropping a panel, update panel dropdowns to show that it can be added again
* Force chart resize on more actions inside the browser, like dropping a panel
* Update Line chart API to allow the user to specify the left or right axes by series name
* Add some dividers between action types in Actions... dropdown
* Fix GUI issues where Administrators lost their ability to set refresh intervals for Admin panels
* Fix database issue where dropping a panel did not remove the data record for user level panels
* Fix some issues where undefined variable errors could be logged
* Bump minimum required version to Cacti 1.2.17
* Force Intropage to have load order 1 always so that it can inspect key tables
* Add support for Midwinter theme
* Support Poller intervals down to every 10 seconds
* Make panel definitions trend interval aware
* Convert many details pages to table rendering
* Block page refresh when a dialog is active

--- 3.0.2 ---

* Reduce the width of some titles to conserve space
* Reduce the length of hostnames to conserve space
* Make switching between tab and console view instantaneous
* CSS Corrections in modern theme to properly place content
* Missing some critical includes
* Correct issues with alarm coloring rule adherence
* Adjust boost settings to work with latest and legacy boost
* Fix a number of SQL errors
* Support Midwinter Theme
* QA on a number of reworked panels
* Remove inline styles where possible
* issue#133 - Add favourite graph is not possible in 3.0.x
* issue#138 - Copy text from panel is broken

--- 3.0.1 ---

* Correct syntax error in functions.php

--- 3.0.0 ---

* Redesign for sustainability and extensibility
* New 'Panellib' design to allow for easy customization
* Revamp permission system to allow easier extensibility
* Separate panel libraries into classes
* Add additional core functions to reduce code duplication
* New table columns
* Allow Panels to not allow 'Forced Refresh'
* Fix erratic behavior when moving panels on page
* Better support for mobile browsers
* Support panel widths

--- 2.0.6 ---

* Add dashboard names
* Add panel config
* User can rename dashboards
* Fix favourite graphs with zoomed/custom timespan

--- 2.0.5 ---

* Add panel webseer plugin
* User can set red/yellow/green alarm for checks
	
--- 2.0.4 ---

* Better work with panels (#115)
* Compatibility with RHEL7/old php (#115)

--- 2.0.3 ---

* Poller speed up
* Fix a lot of small bugs

--- 2.0.2 ---

* All panels with user permission
* Fix public/private community warning (#110)

--- 2.0.1 ---

* Fix wrong path (#100)
* Fix remove permission (#102)

--- 2.0 ---

* Fix few bugs

--- 1.9.2 ---

* Move user auth to own table

--- 1.9 ---

* Speed-up
* Multiple dashboards
* Third party panels
* New gathering data in separated poller process

--- 1.8.4 ---

* Speed-up
* Fix automatic refresh after poller finish

--- 1.8.3 ---

* Add logonly tholds
* Add DB check disable option
* Add NTP server check (domain name or IP)
* Add automatic refresh after poller finish
* Detail to the new window
* Fix panel reload - Cigamit
* Fix save panel order
* Fix Admin alert panel - not working with ajax
* Fix maint panel - not working with ajax
* A lot of optimalization, speed-up

--- 1.8.2 ---

* Add panel with worst polling time
* Add panel with worst failed/total polling cycles
* Add db check week and month interval
* Add DS - bad indexes
* Add remark for disable original console dashboard
* Fix few bugs with permissions, more users, ...

--- 1.8.1 ---

* Add test for poller_output_table
* Add check for thold notigy global list only
* Add test Cacti and poller version
* Load/reload of panels now via ajax callbacks
* Fix javascript/jquery error (MSIE11 fix)
* Fix problem with host permission
* Move Analyse DB and NTP to poller and run periodically
* Better themes support
        
--- 1.8 ---

* Add check for cacti and spine version
* Add panel for Mactrack plugin (again)
* Add panel for Top5 Mactrack sites
* Add panel Maintenace alert
* Fix number of errors in snmp default community test
* Add test for extrems, trends - is thold plugin installed and running?
* Fix PHP noticed if thold isnt installed
* Fix Top5 display if no data
* Change error/warning in analyse tree/host/graph
* Better themes support

--- 1.7 ---

* Add Awesome icons (close, reload, show detail,...)
* Add user permissions
* Add default snmp community (public/private) check
* Improve favourite graphs - you can set more than 2 graphs
* Improve ntp - add time difference
* Fix blank login page if intropage in console is default page
* Fix show/hide detail
* Fix db check - Ok tables are reported as damaged if check level is "Changed"
* Fix drag and drop
* Fix sorting panels

--- 1.6 ---

* Add user setting directly on intropage (close/add panel, autorefresh, ...)
* Add permissions (admin can enable/disable panel for all users)
* Add Favourite graphs panel
* Add option for cahnge default page for users without console
* Add detail panel of up/down/recovering hosts
* Fix error and warnings count in Analyse log panel
* Fix ajax double displaying

--- 1.5.1 ---

* Fix top5 - add device disabled test
* Fix display in IE10 and IE11
* Fix display in all themes

--- 1.5 ---

* Add Boost statistics panel
* Add Orphaned DS to analyze tree/host/graph
* Add Last thold events panel
* Add Gray panel for panels without tests and alarms
* Add save panel order (drag and drop)

--- 1.4 ---

* Add 24 hour extrem panel
* Ajax reload
* Ajax view/hide details
* Fix analyse log messages
* Join panels analyse log and analyse log size

--- 1.3 ---

* Add drag and drop panel
* Add monitor plugin check again
* Fix poller graph - incorect times
* Fix install script
* Fix a lot of typo/small errors

--- 1.2 ---

* Add poller graph for more pollers
* Add poller statistics for all pollers
* Add CPU load graph instead of text information
* Add yellow alarm for ping > 1000ms or < 75% availability
* Add last poller time to poller info
* Add plugin monitor check
* Add links for setting for users without console
* Fix host, thold count (wrong permission)
* Fix DB check level
* Fix displaying details
* Fix panel size
* Fix alarm in analyse DB
* CSS optimalization
	
--- 1.1 ---

* CSS optimalization for all themes
* Add graph colors
* Fix tab image in classic theme

--- 1.0 ---

* Completely new design and function - Dashboard
* Add automatic refresh page
* Add CPU monitoring (linux/unix)
* Add trends
* Add poller stats and info
* Add mysql db connection check
* Add checks for IP and description duplicity (thank you BigAl101)
	
--- 0.9 ---

* Rewrite all for Cacti 1.0.x (thank you Earendil!)

--- 0.8 ---

* Add set default setting after plugin install
* Add few settings (host without graph, host without tree, ...)
* Add Subtree name in "Devices in more then one tree" (thank you, Hipska)
* Add debug option
* Add db check level
* Fix warning and notices (thank you, Ugo Guerra)
* Fix thold graph - triggered, breached (Thank you, Hipska)
* Fix last x lines log lines (thank you, Ugo Guerra)

--- 0.7 ---

* Add number rounding
* Add switch for default page setting for users without console access
* Add layout Best fit
* Fix layout
* Fix database check - memory tables cause false warnings
* Fix redirect function
* Fix return default page after unistall plugin
* Fix displaying links if user hasn't right
* Redesign Pie graphs (author: Trevor Leadley)

--- 0.6 ---

* Add separated Tab for plugin
* Add Cacti user rights (limited user cannot see all statistics but statistics of authorized equipment)
* Add cacti database check
* Add more information in logs
* Add Search FATAL errors in log
* Fix NTP function (infinite loops if wrong ntp server is used)
* Redesign Pie graphs (author: Trevor Leadley)
* Redesign (author: Tomas Macek)

--- 0.5 ---

* Change time check (now via NTP)
* Add settings to Console -> Settings -> Intropage
* Add Mactrack
* Add more pie graphs
* Redesign

--- 0.4 ---

* Add pie graphs (need PHP GD library)
* Add checks for:
  - device with the same name
  - device without tree
  - device more times in tree
  - device without graphs
* Add Top 5:
  - the worst ping response
  - the lowest availability
* Fix php notices and warnings
* Redesign

--- 0.3 ---

* Add OS and poller information
* Add time check
* Add control poller duration
* Add icons

--- 0.2 ---

* Fix error - number of all tholds

--- 0.1 ---

* Beginning

-----------------------------------------------
Copyright (c) 2004-2026 - The Cacti Group, Inc.
