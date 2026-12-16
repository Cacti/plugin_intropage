# plugin_intropage

Intropage adds dashboards made of panels to Cacti. A panel shows one piece of
information, for example the state of the devices, the poller statistics, an
analysis of the Cacti log, the worst ping times or the last threshold events,
or a graph that a user has added. The dashboards are shown on the console page
or on a separate tab. A script that the Cacti poller starts after every
polling cycle collects the data the panels show.

## Versions and compatibility

This README describes the `develop` source branch.

| Code | Plugin version | Minimum Cacti declared in `INFO` |
| --- | --- | --- |
| [Source branch](https://github.com/Cacti/plugin_intropage/blob/develop/INFO) | 5.1 | 1.2.29 |
| [Published v5.0.2](https://github.com/Cacti/plugin_intropage/releases/tag/v5.0.2) | 5.0.2 | 1.2.29 |
| [Published v5.0.1](https://github.com/Cacti/plugin_intropage/releases/tag/v5.0.1) | 5.0.1 | 1.2.29 |
| [Published v5.0](https://github.com/Cacti/plugin_intropage/releases/tag/v5.0) | 5.0 | 1.2.29 |
| [Published v4.0.4](https://github.com/Cacti/plugin_intropage/releases/tag/v4.0.4) | 4.0.4 | 1.2.17 |

Use the published release’s assets and tagged documentation when installing that
package. Branch code can include later changes, even when its version number
matches the release. Cacti’s own PHP and database requirements also apply.

Install this plugin in **`<cacti-root>/plugins/intropage`**, using the directory
name `intropage` rather than `plugin_intropage`.

See [CHANGELOG.md](https://github.com/Cacti/plugin_intropage/blob/develop/CHANGELOG.md) for the version history.

## Original Author

All thanks goes to Petr Macek (petr.macek@kostax.cz) the original author of
Intropage! He has turned over the Intropage Plugin to the broader Cacti
community for long term management.  We would like to thank him for all his
contributions past, present and future.

## Screenshot

![Intropage dashboard with nine panels](images/intropage-dashboard.png)

A dashboard with nine panels: host alerts, an analysis of the Cacti objects,
devices by template and by status, poller information, and the five worst
devices by ping, availability, polling time and polling ratio. The screenshot
was taken on Cacti 1.2.32 with demo devices.

![Cacti theme dashboard with seeded devices, measurements, and alerts](tests/images/cacti-theme-dashboard.png)

The Cacti theme browser E2E fixture uses synthetic device data to exercise
severity indicators on light table rows and dark details titlebars. See
[Cacti theme validation](docs/cacti-theme.md) for the details screenshot and
reproduction commands.

![Carrot theme dashboard with seeded device measurements and alerts](tests/images/carrot-theme-dashboard.png)

The Carrot fixture checks status markers on light rows and a contrasting
details badge that works with existing coral titlebars. See
[Carrot theme validation](docs/carrot-theme.md) for screenshots and tests.

![Dark theme dashboard with seeded measurements and alerts](tests/images/dark-theme-dashboard.png)

The Dark fixture includes a visible red row marker for the failed device.
See [Dark theme validation](docs/dark-theme.md) for screenshots and tests.

![Deepness dashboard with seeded measurements and alerts](tests/images/deepness-theme-dashboard.png)

The Deepness fixture checks contrasting green and red row markers on dark
surfaces. See [Deepness theme validation](docs/deepness-theme.md) for screenshots
and reproduction commands.

![Hollyberry dashboard with seeded measurements and alerts](tests/images/hollyberry-theme-dashboard.png)

The Hollyberry fixture checks readable details dots and row markers. See
[Hollyberry theme validation](docs/hollyberry-theme.md) for screenshots and tests.

![Midwinter dark dashboard with seeded monitoring data](tests/images/midwinter-dark-theme-dashboard.png)

![Midwinter light dashboard with seeded monitoring data](tests/images/midwinter-light-theme-dashboard.png)

Midwinter's dark and light fixtures check panel text, row markers, and alert colors
in real details dialogs. See [Midwinter theme validation](docs/midwinter-theme.md)
for screenshots and reproduction commands.

![Modern dashboard with seeded device measurements and alerts](images/modern-theme-dashboard.png)

The Modern fixture checks contrasting details dots and row markers. See
[Modern theme validation](docs/modern-theme.md) for screenshots and tests.

![Paw dashboard with seeded device measurements and alerts](images/paw-theme-dashboard.png)

The Paw fixture checks darker amber and grey row markers on light tables. See
[Paw theme validation](docs/paw-theme.md) for screenshots and tests.

![Raspberry dashboard with seeded device measurements and alerts](images/raspberry-theme-dashboard.png)

The Raspberry fixture checks contrasting details dots and row markers. See
[Raspberry theme validation](docs/raspberry-theme.md) for screenshots and tests.

![Sunrise dashboard with seeded device measurements and alerts](images/sunrise-theme-dashboard.png)

The Sunrise fixture checks readable panel headings on dark surfaces. See
[Sunrise theme validation](docs/sunrise-theme.md) for screenshots and tests.

![Paper Plane dashboard with seeded device measurements](images/paper-plane-theme-dashboard.png)

The Paper Plane fixture checks panel text and failed-device markers on dark
surfaces. See [Paper Plane theme validation](docs/paper-plane-theme.md) for
screenshots and tests.

![Sentinel dashboard with seeded device measurements and alerts](tests/images/sentinel-theme-dashboard.png)

The Sentinel fixture checks the navy panels, their status bars and row markers,
and the Network Command panels. It runs when the Cacti checkout has the
Sentinel theme. See [Sentinel theme validation](docs/sentinel-theme.md) for
screenshots and tests.

## Requirements

- Cacti 1.2.29 or later (the `compat` value in the `INFO` file). The plugin is
  tested in CI against the 1.2.x branch of Cacti, and it installs, enables and
  runs its poller script on the Cacti development branch (1.3).
- PHP 8.0 or later for the plugin code. The Cacti release you run decides
  the PHP version you need: Cacti 1.2.32 refuses to start below PHP 8.2 and the
  Cacti development branch below PHP 8.3.
- The Cacti poller has to run. The panel data comes from
  `poller_intropage.php`, which Cacti starts in the background at the end of
  each polling cycle with the PHP binary from Console > Configuration >
  Settings > Paths (`php` when that is empty).
- Data Source Statistics (Console > Configuration > Settings > Data) for the
  "Busiest ..." panels and "Analyze DS stats". The panels show a notice and a
  link to the setting while it is off.
- The PHP `sockets` extension for the NTP check of the "NTP/DNS Status" panel.
  Cacti itself lists it as required.

### Other plugins

Intropage works without any other plugin. These panels are only offered when
the plugin they need is installed, and they show a message when it is
installed but not enabled:

| Plugin | Panels |
| --- | --- |
| thold | Last Threshold Events, Threshold, 24 Hour Extremes |
| syslog | Syslog Details, Syslog Top Devices, Syslog Message levels |
| mactrack | MacTrack Plugin, MacTrack Sites |
| maint | Maint Plugin Details |
| webseer | Webseer Details |
| servcheck | Servcheck plugin Details |

Two checks in the "Analyze Cacti Objects" panel use plugins as well: the
count of devices without monitoring needs the monitor plugin to be enabled, and
the list of thresholds that only log needs thold to be enabled.

If the Maint plugin is enabled and "Upcoming Maint Schedule warning days" is
not "Never warn", the Maint panel of a user who has it is shown first on the
first dashboard of that user.

With "Automatically Uninstall Panels" checked, the stored panels of a plugin
that is no longer installed are removed.

## Installation

- Copy the directory `intropage` to the Cacti `plugins` directory. The
  directory name has to be `intropage`.

- Check the file permissions (Linux/unix - readable for the web server)

- Install and enable the plugin (Console > Configuration > Plugins). Installing
  creates the tables, the three realms and the hooks; the plugin is not active
  until it is enabled.

  The same from the command line, in the Cacti directory:

      php cli/plugin_manage.php --plugin=intropage --install --enable

- Configure the plugin (Console > Configuration > Settings > Intropage tab)

- Give the users access to panels (Console > Configuration > Users > (edit) >
  Intropage tab, or Console > Configuration > User Groups > (edit) > Intropage
  tab). A user can use a panel when the user or one of the groups of the user
  has it.

Who has what after the installation:

- Only the Cacti admin user (user 1) gets the three realms listed below. Give the
  other users the "Intropage Viewer" realm under Plugin Permissions on the
  Permissions tab of the user or of a group (Console > Configuration > Users or
  User Groups).
- The user who installs the plugin from the web gets every panel. For an
  installation from the command line this is the Cacti admin user.
- A user created or copied later gets all user level panels and "Favorite
  Graphs". The system level panels have to be granted one by one.
- Users that exist already see an empty dashboard until they are given panels.

The plugin adds three realms. "Intropage Viewer" opens the dashboard and is part
of the Normal User role. "Intropage Administration" is part of the System
Administration role; it allows "Reload Panel Definitions" and changing the
update frequencies of the system panels. "Intropage Panel Library" guards the
Panel Library page (`intropage_panels.php`); it is not added to any role, so
grant it under Plugin Permissions where it is needed.

More information about installation and upgrade of plugins:
https://docs.cacti.net/Plugins.md

## Upgrade

- Replace the files of the plugin directory with the new version (or update the
  git checkout).

- Keep your own panel libraries. If you remove the old directory, copy the
  files you added to `panellib` back.

- Disable and enable the plugin in the console (Console > Configuration >
  Plugins), or just open the dashboard. When the version in `INFO` is newer
  than the version stored in Cacti, the plugin changes its tables and stores
  the new version. Cacti runs this check when the plugin is installed or
  enabled, and the dashboard runs it on every load.

- Check the settings (Console > Configuration > Settings > Intropage tab).

The upgrade also cleans the plugin directory according to `manifest.json`:
the old `include` and `themes` directories, the `tests` directory and
`phpunit.xml` are removed. Any other file or directory in the top level of
the plugin directory that `manifest.json` does not list is left in place and
reported in the Cacti log.

## Uninstall

Disable and uninstall the plugin (Console > Configuration > Plugins), or run
the command line with `--disable` and then `--uninstall`. Uninstalling drops
the tables below, removes the plugin hooks, realms and the settings that start
with `intropage_`, and sets the login option of users who had the Intropage tab
back to the console. The personal settings of users (rows in `settings_user`
that start with `intropage_`) are not removed.

## Using the dashboards

A user can have up to 9 dashboards. The first one cannot be removed. Dashboards
are chosen with the tabs above the panels. The tools are in the bar above:

- The "Panels" list adds a panel. Panels the user is not allowed to use are
  disabled in the list.
- The cog icon opens the page to name the dashboards and to change how often a
  panel is updated. Administrators can also change the system panels there.
- The "Actions" list adds and removes dashboards, sets the number of lines of
  the panels (5, 10 or 15), the automatic page refresh, the period that is
  highlighted as important, the sort order (by severity or as arranged), and
  wider panels, and it shares a dashboard. The timespan list next to it sets
  the timespan of the trend charts. These choices are stored per user and the
  defaults come from the Intropage tab of the Cacti settings.
- The "Actions" list also switches the current dashboard between the standard
  and the dense layout. The dense layout puts 4 columns on a line (6 with more
  panels on a line), uses narrower gaps and lines the panels up on a common
  row height. Each dashboard keeps its own layout, and using a shared dashboard
  copies its layout. A full-width panel always fills a row of its own, so the
  panels before it keep their order and any cells left in their row stay empty.
- Panels can be moved by dragging, made higher or lower, opened in a larger
  detail window, reloaded (if the panel allows it) and disabled. The icon with
  the two squares turns dragging off so text can be copied from a panel, and
  the icon with the minus sign hides or shows the red, yellow and green
  squares.

Each dashboard keeps its own layout. Moving a panel or making it higher or
lower is saved at once and changes only the dashboard it was done on, so the
same panel can sit in a different place, or have a different height, on
another dashboard. A panel added to a dashboard starts with the panel's default
order and height. The content of a panel follows its height on the dashboard
being viewed: when that differs from the height the stored result was made
for, the panel is rendered for the dashboard when it is shown, without
replacing the stored result. Resizing a panel that is on only one dashboard
also changes its stored height.

A shared dashboard shows up in the Actions list of the other users as "Use
shared dashboard". Using it copies the panels with their current data, order
and heights into a new dashboard of that user; panels the user has no
permission for are removed again when the dashboard is opened. A dashboard
without panels cannot be shared.

The Actions list can also move the dashboard: "Display Intropage in Console"
shows it below the Cacti console, "Display Intropage in Tab as Default Page"
shows it on its own tab and makes it the page after login.

### Network Command dashboard

"Add Network Command Dashboard" in the Actions list creates a dashboard named
"Network Command" with the Network Command panels the user may see:

![Network Command panels in the Sentinel theme, with a world and a country Site Map](tests/images/sentinel-theme-command.png)

- Network Availability and Average Latency show the average over the devices
  the user can see, with the change or a sparkline over the timespan chosen in
  the timespan list. Their colours follow the "Alarm Red/Yellow Worst
  Availability" and "Alarm Red/Yellow Ping" settings. The poller records one
  sample of each per run.
- Active Incidents counts breached thresholds, and triggered ones as critical,
  or devices that are down or recovering, and down ones as critical. The
  Incident Source setting on the Intropage settings tab chooses between them;
  Automatic uses thresholds when Thold is enabled. A Thresholds setting falls
  back to devices, and says so, while Thold is not available.
- Site Map places each Cacti site that has a latitude and longitude on a world
  outline that ships with the plugin, so the page makes no external requests.
  A pin takes the worst status of the site's devices and, for users with
  console access, links to the site's device list. The Site Map Area setting
  shows the whole world (the default), the extent of the sites (Fit to Sites),
  or one country with its borders and neighbours. A zoomed map counts the
  sites outside it below the map. Country names follow the user's language
  when PHP's intl extension is installed.
- Degraded Devices lists devices that are down, recovering, or past the
  availability or ping alarm levels, worst first.
- Data Collector Status (a system panel) reports data collectors that are down
  or have not reported for three polling intervals.

Another plugin can draw links between places on the Site Map from the
`intropage_site_map_arcs` hook. It receives `['user_id' => int, 'arcs' => []]`
and returns it with arcs added, each
`['from' => [lat, lon], 'to' => [lat, lon], 'severity' => 'up'|'warn'|'down', 'label' => string]`.
Arcs with coordinates out of range are dropped, as are arcs past the first 200.

The world outline is Natural Earth 1:110m land and the country outlines are
Natural Earth 1:50m Admin 0 Countries, both in the public domain. The country
outlines are one file, `images/countries.svg`, that the browser fetches once
and caches; the panel refers to it, so a zoomed map adds little to the stored
panel data. `tools/build_countries.py` rebuilds it and `images/countries.json`
from the Natural Earth GeoJSON.

### Favorite graphs

To add a graph, open it and click the eye icon next to it. The graph appears as
a panel with the timespan that was selected. The icon is shown to users who
have the "Favorite Graphs" panel and it does not work for a custom (zoomed)
timespan. The graph is shown in the image format of the graph (PNG or SVG), as
Cacti serves it.

## Settings

Console > Configuration > Settings > Intropage. Users can change the display
choices for themselves in the Actions list.

| Setting | Default | Values |
| --- | --- | --- |
| Important things will be at the top | off | on, off |
| Display more panels on a line | off | on, off |
| Automatically Uninstall Panels | off | on, off |
| Automatic Page Refresh | Every Minute | Automatically by poller, Never, Every Minute, Every 5 Minutes, Every Hour |
| Important period | 1 hour | Disabled, 15 minutes, 1 hour, 4 hours, 1 day |
| Number of panel lines | 5 | 5, 10, 15 |
| Trend Timespan | Last 4 Hours | 1, 2, 3, 4, 6, 12 hours, 1 day, 2 days |
| Poller Timeout | 30 Minutes | 1, 5, 10, 15, 20, 30, 40, 60 minutes |
| Analyze Log - number of lines | 500 | up to 5 digits |
| Analyze DB - Level of db check | Changed | Quick, Fast, Changed, Medium, Extended |
| NTP Time Check - IP or DNS name of NTP server | pool.ntp.org | an IP address or name, up to 50 characters |
| DNS Check - Any DNS name | dns.google | a name, up to 50 characters |
| Admin Information Panel | empty | text of up to 1000 characters, shown as plain text in a panel at the top of the first dashboard when longer than 3 characters |
| Upcoming Maint Schedule warning days | 1 Day Before | Never warn, When maintenance starts, 1, 3, 7 days before |
| Network stats in | Bits | Bytes, Bits |
| Ticker Data Sources | empty | data source ids, each optionally followed by `:` and a data source name, separated by commas; empty shows the busiest interface traffic, CPU and ping latency data sources |

The "Alarm Settings" choose the colour (red, yellow or green) of the panel for
each analysis result, such as aborted database clients, orphaned data
sources, devices without a tree, graph or monitoring, or non-empty poller
output, and the thresholds for the polling time, polling ratio, ping and
availability panels.

"How often analyze DB", "How often check NTP" and "How often check DNS" are
shown on the page but nothing reads them. How often those panels run is set
with the update frequency of the panel (the cog icon): by default 1 day for
"Database Checks" and 2 hours for "NTP/DNS Status", which does both checks.

## The poller script

`poller_intropage.php` is started by the hook `poller_bottom` after each
polling cycle. It can also be run by hand from the plugin directory:

    php poller_intropage.php [--force] [--debug]
    php poller_intropage.php --version
    php poller_intropage.php --help

- `--debug` prints each step and its duration.
- `--force` is accepted and listed in the help, but the script does not read
  it, so it changes nothing.

It runs for every panel row that is due, as the owner of the row, and stores
the result in the database. Only one copy runs at a time and a second start
ends quietly; the "Poller Timeout" setting limits how long a copy may run. On
each run the script also moves the plugin to the first place in the order of
the Cacti plugins. Trend values are kept for 2 days.

Each panel has its own update frequency and, for trend panels, its own trend
frequency. The defaults are part of the panel and a user can change the ones
for their own panels with the cog icon.

## Panels

| Group | Panel | Level | Needs |
| --- | --- | --- | --- |
| Alerts | Host alerts | user | |
| Analysis | Analyze Logins, Analyze Logs, Database Checks, Analyze DS stats | system | Analyze DS stats: Data Source Statistics |
| Analysis | Analyze Cacti Objects | user | |
| The busiest | Busiest CPU, Busiest ucd/net - Load, Busiest Hard Drive Space, Busiest uptime, Busiest Interface in/out traffic, Busiest Interface error, Busiest Interface utilization | user | Data Source Statistics |
| Graphical | Data Sources, Device Templates, Devices by Status | user | |
| Miscellaneous | NTP/DNS Status | system | |
| Miscellaneous | Maint Plugin Details | user | maint |
| Miscellaneous | Webseer Details | system | webseer |
| Miscellaneous | Servcheck plugin Details | system | servcheck |
| Poller | Poller Information, Poller Statistics, Poller Output Items | system | |
| System | Information, Administrative Alerts, Boost Statistics, Boost History, CPU Utilization | system | |
| System | 24 Hour Extremes | user | thold |
| Top/Bottom 5 | Bottom Ping, Bottom Availability, Bottom Polling Time, Bottom Polling Ratio | user | |
| Syslog | Syslog Details, Syslog Top Devices, Syslog Message levels | system | syslog |
| Threshold | Last Threshold Events, Threshold | user | thold |
| MacTrack | MacTrack Plugin, MacTrack Sites | user | mactrack |
| Favorite Graphs | graphs added with the eye icon | user | |
| Network Command | Network Availability, Average Latency, Active Incidents, Monitored Devices, Site Map, Degraded Devices | user | Active Incidents can read from thold |
| Network Command | Data Collector Status | system | |
| Overview | Data Source Ticker (full width; reads DSStats) | user | |

System level panels show the same to every user. User level panels are
limited to what the user is allowed to see in Cacti.

The Data Source Ticker shows up to 12 data sources across the full width of
the dashboard, wrapping onto more lines when they do not fit, each with its
latest value and its change against the daily average, marked with an arrow.
It reads the DSStats tables, so DSStats must be enabled, and it shows only the
data sources on devices the user may see that at least one graph the user may
view draws.

## Tables

The installation creates these tables: `plugin_intropage_panel_definition`,
`plugin_intropage_panel_data`, `plugin_intropage_panel_dashboard`,
`plugin_intropage_dashboard`, `plugin_intropage_user_auth`,
`plugin_intropage_user_group_auth`, `plugin_intropage_panel_registration`,
`plugin_intropage_dashboard_filter`, `plugin_intropage_panel_render_cache` and
`plugin_intropage_trends`.
`plugin_intropage_panel_registration` holds panels published by other plugins
through the [registration API](#registering-panels-from-another-plugin), and
`plugin_intropage_dashboard_filter` the dashboard filter values of each user
(see [Dashboard filters](#dashboard-filters-and-panelvars)). The rendered panel
data (`plugin_intropage_panel_data.data`) is a `MEDIUMTEXT` column.
`plugin_intropage_panel_dashboard` places a panel on a dashboard and holds its
order (`priority`) and `height` there; an empty height uses the height stored
in `plugin_intropage_panel_data`, which, with its priority, is the default for
new placements. Upgraded installations copy those values into the placements
that exist already. `plugin_intropage_panel_render_cache` keeps the renders
made for a dashboard's own height or an active filter, per panel, height and
filter values, so a reload within the panel's refresh interval reuses them
instead of running the panel again; a forced reload renders anew. The poller
removes renders older than a day.

## How to add new Panel Libraries and Panels?

Panels are defined in the files of the `panellib` directory. Copy one of the
existing files to a new file name and change it; every `.php` file in the
directory is loaded. Each file has a registration function named
`register_` plus the file name without `.php`, for example
`register_example()` in `example.php`. It returns the array of panels of the
file, and it names the group of the panels in the global `$registry`.

Use unique panel ids. A minimal file, tested on Cacti 1.2.32 and on the
development branch:

    <?php
    function register_example(): array {
        global $registry;

        $registry['example'] = [
            'name'        => __('Example Panels', 'intropage'),
            'description' => __('Panels of the example', 'intropage')
        ];

        return [
            'example_panel' => [
                'name'         => __('Example Panel', 'intropage'),
                'description'  => __('Example', 'intropage'),
                'class'        => 'example',
                'level'        => PANEL_USER,
                'refresh'      => 900,
                'trefresh'     => false,
                'force'        => true,
                'width'        => 'quarter-panel',
                'height'       => 'normal',
                'height_fixed' => true,
                'priority'     => 28,
                'alarm'        => 'green',
                'requires'     => false,
                'update_func'  => 'example_panel',
                'details_func' => false,
                'trends_func'  => false
            ]
        ];
    }

    function example_panel($panel, $user_id): void {
        $panel['alarm'] = 'green';
        $panel['data']  = 'hello';

        save_panel_result($panel, $user_id);
    }

After adding or changing a file, an administrator runs "Reload Panel
Definitions" in the Actions list; then the panel can be given to users and
added to a dashboard. The keys are described in `panellib/README.md`.

`intropage_add_panel()` and `intropage_remove_panel()` in `setup.php` do not
work with the current tables and are not a way to add a panel. A panel library
file in `panellib` is the only way to ship panels *inside* Intropage. Another
plugin that wants to contribute panels *from its own directory*, without
copying a file into `panellib`, uses the
[registration API](#registering-panels-from-another-plugin) described below.

## Registering panels from another plugin

Any Cacti plugin can publish its own Intropage dashboard panels at runtime
through a small, stable API. The panels behave exactly like the built-in
`panellib` panels once registered: Intropage polls them, users can be granted
them and add them to dashboards, and they are automatically removed from every
dashboard when the owning plugin is uninstalled.

Because the API only exists while Intropage is installed, always guard each
call with `function_exists()` so your plugin degrades gracefully when Intropage
is absent:

    if (function_exists('intropage_register_panel')) {
        intropage_register_panel($panel);
    }

The typical place to call it is your plugin's `*_config_arrays` (or install /
enable) hook. Intropage defines the API in its `setup.php`, which Cacti loads
for every enabled plugin during start-up (before plugin hooks such as
`config_arrays` run), so the `function_exists()` guard succeeds regardless of
plugin order. Registration is idempotent, so re-registering on every page load
is safe and keeps the definition in sync with your code.

Every registration is stored in the `plugin_intropage_panel_registration`
table and merged into the live panel library by `initialize_panel_library()`.

Registrations are also validated and protected on write:

* a `panel_id` must not be purely numeric (Intropage treats numeric ids as
  panel-data row ids) and must be unique;
* a `panel_id` that already names a built-in Intropage panel, or one already
  registered by a *different* plugin, is rejected — only the owning plugin may
  re-register or withdraw its own panels;
* string attributes are capped at the live panel-definition column widths
  (`name`/callback names 30, `description` 200, `class` 30, `requires` 128,
  `width` 20), so a registration can never overflow or truncate on write.

### Panel registration schema

A registration is an associative array passed to `intropage_register_panel()`.
Only `panel_id`, `plugin`, `name` and `update_func` are mandatory; every other
attribute has the default shown below.

| Attribute | Type | Required | Default | Description |
|-----------|------|----------|---------|-------------|
| `panel_id` | string | **yes** | — | Globally unique panel id, 1-50 chars of `[A-Za-z0-9_]`, not purely numeric. Prefix it with your plugin name to avoid collisions (e.g. `myplugin_status`). This is the primary key of the registration. |
| `plugin` | string | **yes** | — | The registering plugin's directory name (the `directory` value in `plugin_config`). Intropage uses it to detect when your plugin is uninstalled and to prune the panel. |
| `name` | string | **yes** | — | Human-readable panel title (max 30 chars) shown on the dashboard. Wrap in `__( , 'yourplugin')` for translation. |
| `update_func` | string | **yes** | — | Name of the function that collects/renders the panel's data. Called by the poller as `update_func($panel, $user_id)`; it should call `save_panel_result()`. Must be defined in `include_file` (or already loaded). |
| `description` | string | no | `''` | Longer description shown in the panel picker. |
| `class` | string | no | *plugin name* | Category/grouping key for the panel. |
| `level` | int | no | `PANEL_USER` (1) | `PANEL_SYSTEM` (0) = one shared panel for every user, rendered as user 0 (its output must not depend on the session user); `PANEL_USER` (1) = a per-user panel honoring per-user permissions. |
| `priority` | int | no | `50` | Sort priority on the dashboard (higher sorts first). 0-255. |
| `alarm` | string | no | `grey` | Initial severity bubble color: `red`, `yellow`, `green` or `grey`. |
| `width` | string | no | `quarter-panel` | Panel width class (e.g. `quarter-panel`, `half-panel`, `full-panel`). |
| `height` | string | no | `normal` | Panel height: `normal`, `double` or `triple`. |
| `height_fixed` | bool | no | `false` | When true the user cannot grow/shrink the panel height. |
| `force` | bool | no | `true` | Whether the user may trigger a forced (immediate) update instead of waiting for the poller. |
| `requires` | string | no | *plugin name* | Comma-separated list of plugin directory names that must be **enabled** for the panel to render. Defaults to the owning plugin. Set to `''` for no runtime dependency. |
| `include_file` | string | no | `''` | Path (relative to the Cacti base path) of the PHP file that defines your `update_func`/`details_func`/`trends_func`, e.g. `plugins/myplugin/intropage_panels.php`. Must live under `plugins/` and end in `.php`; Intropage includes it before calling your functions. Omit it only if the functions are already loaded on every request. |
| `details_func` | string | no | `''` | Name of the function rendering the panel's "details" dialog. Empty = no details link. |
| `trends_func` | string | no | `''` | Name of the function collecting long-term trend data. Empty = none. |
| `refresh` | int | no | `3600` | Data collection interval in seconds. |
| `trefresh` | int | no | `3600` | Trend collection interval in seconds. |
| `request_vars` | array | no | `[]` | Declares the request variables the details function consumes and their types (see below). |
| `enabled` | bool | no | `true` | Whether the registration is active immediately. A disabled registration is stored but not published. |

### Request variable schema (`request_vars`)

`request_vars` is a list of associative arrays, one per request variable your
details function reads. Intropage stores them and can sanitize the incoming
request for you via `intropage_validate_request_vars($panel_id)`.

| Key | Type | Required | Description |
|-----|------|----------|-------------|
| `name` | string | **yes** | Request variable name, `[A-Za-z0-9_]`. |
| `type` | string | **yes** | One of `integer`, `numeric`, `boolean`, `alphanumeric`, `string`, `numeric_list` (see table below). |
| `required` | bool | no | When true, a missing value is logged as a warning. |
| `default` | mixed | no | Value returned when the variable is absent or fails validation. |

Supported request variable types:

| `type` | Validation |
|--------|------------|
| `integer` | Signed integer (`FILTER_VALIDATE_INT`). |
| `numeric` | Float or integer (`FILTER_VALIDATE_FLOAT`). |
| `boolean` | `1/0`, `true/false`, `on/off`, `yes/no`. |
| `alphanumeric` | ASCII letters and digits only (`^[A-Za-z0-9]+$`). |
| `string` | Free text with HTML tags and control characters stripped. |
| `numeric_list` | Comma separated list of numbers (or an array of them), validated like Cacti's `FILTER_VALIDATE_IS_NUMERIC_LIST`: empty pieces are skipped and every other piece must pass `is_numeric()`, otherwise the `default` is used. Returned as a list of integers, duplicates removed, order kept. An empty value also falls back to the `default`, which is normalized the same way. |

### Dashboard filters and `$panel['vars']`

Some `request_vars` names are dashboard filters Intropage knows how to render.
Today those are `site` and `device`, which together form the dashboard's
context. `site` is a multi-select whose options are "All Sites", "No Site"
and then the Cacti sites ordered by name; a user without simple device
permissions is offered only the sites holding a device the user may view.
`device` is a multi-select of "All Devices" and the devices the user may view,
limited to the chosen sites. A dashboard shows a filter in its
toolbar, next to the dashboard dropdown, only while at least one panel placed on it
comes from a registration declaring that variable name; other names are not
rendered. On Cacti versions that ship select2 the filter is core's
"N Selected" multi-select (class `select2-multi-count`); older versions get
jQuery UI MultiSelect without its check/uncheck-all header.

A filter change applies for the rest of the user's session. The **Save**
button next to the filters keeps the dashboard's current values for later
sessions, and the **Default** button sets the dashboard shown first after
login. Within a session, the Main Console returns to the dashboard the user
last viewed.

* **Site values** — `-1` (All Sites, also an empty selection) means no
  filter, `0` means devices without a site and a positive number is a site id;
  `0` and site ids can be combined. Choosing All Sites clears the other
  options, choosing any other option clears All Sites, and clearing every
  option selects All Sites again.
* **Device values** — `-1` (All Devices) means no filter, otherwise device ids.
  A device the user may not view is refused when saved, and a saved device the
  user can no longer view, or one outside the chosen sites, is left out when
  the value is shown or passed to a panel (it stays saved, so choosing its
  site again brings it back). Changing the Site refreshes the
  Device list and reloads the panels declaring either filter.
* **Device scope** — a panel that declares the context narrows its host
  queries with `intropage_device_filter($user_id, $column, $panel['vars'] ?? [])`:
  the scope becomes the devices at the chosen sites and among the chosen
  devices that the user may also see, and `allowed` is `false` when none is
  left. Built-in panels declare the context with the same `request_vars` key
  in their panellib definition (see `panellib/README.md`).
* **Saving** — the selection is saved as soon as the multi-select closes (no
  Save button), per user and dashboard, in
  `plugin_intropage_dashboard_filter`. Removing the dashboard or the user
  removes its filters; taking over a shared dashboard copies the owner's.
  After saving, the panels on the dashboard that declare the filter reload.
* **Adding and removing panels** — the filter area is its own container
  (`<span id='intropage_filterbar'>`, empty when no filter applies). Adding a
  panel from the Panels menu does not reload the dashboard: a POST of
  `intropage_action=addpanelcard` adds it (same checks as before) and returns
  only its card, which is appended last and loaded on its own; then
  `intropage_action=filterbar` (GET) refreshes just the filter area and the
  Panels menu is refreshed. Removing a panel refreshes both the same way, so
  the Site filter disappears with the last panel declaring it. If any step
  fails the dashboard falls back to a full reload.
* **Passing values** — whenever Intropage runs `update_func($panel, $user_id)`
  for a dashboard view (panel load, Reload Panel, auto refresh), it sets
  `$panel['vars']` to the dashboard's saved filter values for the variables the
  registration declares. A `numeric_list` declaration receives a list of
  integers (e.g. `[0, 3]`); a `string` declaration receives the normalized comma
  separated string (e.g. `'0,3'`). Variables without a saved value are left out,
  so treat a missing value as the `default` (All Sites). The poller passes no
  `vars`, so the stored result is always unfiltered.
* **Transient rendering** — when a filter value differs from its default (for
  `site`, anything other than All Sites), or the panel's height on the
  dashboard differs from the height of its stored result, Intropage sets
  `$panel['transient'] = true` and renders the panel for that dashboard. Call
  `save_panel_result($panel, $user_id)` as usual: for a transient panel it keeps
  the `data` and `alarm` for the current request only and does not touch the
  stored row (data, alarm and last update stay as the poller left them). The
  transient render is cached per panel, height and filter values until the
  panel's refresh interval has passed, so later loads and auto refreshes reuse
  it; a forced reload (Reload Panel) renders anew. A filtered panel shows a
  funnel glyph in its title bar whose tooltip lists the selected values.
* **System panels are shared** — a `PANEL_SYSTEM` panel is rendered as user 0,
  the same as in the poller, both for its stored result and for its transient
  renders, and those results are shown to every viewer. While it renders, the
  session user is 0 and the viewer's per-user session caches (realms, user
  settings, tree and simple permissions) are set aside, so `is_realm_allowed()`
  and `read_user_setting()` answer for user 0 (the defaults); the viewer's
  session is restored afterwards. Its output must
  therefore not depend on the session user (`$_SESSION['sess_user_id']`) or the
  viewer's settings; register data scoped to the viewer, such as the devices a
  user may see, as a `PANEL_USER` panel, which renders in the viewer's own
  session. Choosing another timespan drops the cached renders of the user's
  own panels and re-renders their trends; system panels keep the timespan of
  user 0.

A site-aware panel declares:

    'request_vars' => [
        ['name' => 'site', 'type' => 'numeric_list', 'required' => false, 'default' => '-1'],
    ],

and reads `$panel['vars']['site'] ?? [-1]` in its update function. Existing
`'type' => 'string'` declarations keep working and receive `'0,3'`.

### API calls

All functions live in `includes/registration.php` and are available once
Intropage's `includes/functions.php` is loaded (it is on every Intropage and
poller request).

- **Register / replace** — `intropage_register_panel(array $panel)`
  Validates and stores the panel, then (when enabled and the owning plugin is
  installed) immediately publishes it: upserts the panel definition, seeds a
  data row and grants the admin user permission so it is pollable and grantable
  at once. Re-registering an existing `panel_id` fully replaces it. Returns
  `true` on success, or an **array of validation error strings** on failure.

- **Update selected attributes** — `intropage_update_panel_registration(string $panel_id, array $fields)`
  Changes only the attributes present in `$fields` (e.g. just `priority`,
  `alarm`, `refresh` or `request_vars`) and leaves the rest untouched. Returns
  `true`, or an array of error strings (including when `panel_id` is unknown).

- **Enable** — `intropage_enable_panel_registration(string $panel_id)`
  Marks a disabled registration active and republishes it. Returns `bool`.

- **Disable** — `intropage_disable_panel_registration(string $panel_id)`
  Deactivates the panel: removes it from the live library, from every
  dashboard and from the definition/data tables, but keeps the registration
  row so it can be re-enabled later. Returns `bool`.

- **Delete** — `intropage_unregister_panel(string $panel_id)`
  Permanently removes the registration and its entire footprint (definition,
  data, dashboard placements and per-user/group permissions). Call this from
  your plugin's uninstall hook. Returns `bool`.
  `intropage_unregister_plugin_panels(string $plugin)` removes every panel a
  plugin registered in one call and returns the count.

- **Introspect** — `intropage_get_panel_registration(string $panel_id)` returns
  one registration (with `request_vars` decoded), and
  `intropage_get_panel_registrations(string $plugin = '')` returns all of them
  (optionally limited to one plugin).

- **Read request variables** — `intropage_validate_request_vars(string $panel_id)`
  returns the panel's declared request variables read from the current request
  and sanitized by their declared types, each falling back to its `default`.

### Automatic cleanup

On every poller cycle and every dashboard view Intropage calls
`intropage_prune_stale_registrations()`, which deletes any registration whose
owning plugin is no longer present in `plugin_config` and strips the panel from
all dashboards, data, definitions and permissions. A plugin that is merely
*disabled* (still installed) keeps its registration; its panels simply stop
rendering until the plugin — listed in `requires` — is enabled again.

A plugin that registers its panels from its own install hook does so before
Cacti writes its `plugin_config` row, so the registration is stored but not
published. On each poller cycle `intropage_publish_pending_registrations()`
publishes every enabled registration whose plugin is present but that has no
panel definition yet.

### The registration table is the single panel catalog

The `plugin_intropage_panel_registration` table holds **every** panel — the
built-in `panellib/` panels as well as third-party ones. Built-in panels are
owned by the reserved `intropage` plugin name and are kept in sync
automatically: on each poller cycle `intropage_sync_core_registrations()`
compares every `panellib/*.php` file's modification time against the last sync
and, when a file has changed (or is new or removed), re-runs that file's
`register_<basename>()` function and upserts its panels into the table. This
means the panel catalog is read from the table instead of being rebuilt from
disk on every web request; editing a panellib file is picked up on the next
poller run without any manual "Reload Panel Definitions".

### Panel source prefixes

Panel titles are prefixed by their source wherever they are shown (dashboard
cards and the detail dialog): Intropage's own panels are prefixed `Core - `,
and panels registered by another plugin are prefixed with the plugin's name in
title case, e.g. `Mactrack - `. The prefix is derived from the owning plugin
recorded in the registration table.

### Panel Library management page

**Console > Intropage > Panel Library** (`intropage_panels.php`, guarded by the
*Intropage Panel Library* realm) lists every registered panel in a filterable,
sortable table with a free-text search, a **Source** dropdown (filter by the
providing plugin, with Intropage shown as *Core*) and **Enable**/**Disable**
bulk actions. Disabling a panel is non-destructive: it is hidden from
dashboards and skipped by the poller, but its stored data and dashboard
placements are retained, so re-enabling restores it unchanged. The columns are
Panel Name, Source, Category, Level (System/User), Requires, Refresh, Update
Function and Status.

### Example

A file `plugins/myplugin/intropage_panels.php` shipped by a plugin named
`myplugin`:

    <?php
    function myplugin_register_intropage_panels(): void {
        if (!function_exists('intropage_register_panel')) {
            return;
        }

        intropage_register_panel([
            'panel_id'     => 'myplugin_status',
            'plugin'       => 'myplugin',
            'name'         => __('My Plugin Status', 'myplugin'),
            'description'  => __('Current status reported by My Plugin.', 'myplugin'),
            'class'        => 'myplugin',
            'level'        => PANEL_SYSTEM,
            'priority'     => 60,
            'alarm'        => 'green',
            'width'        => 'quarter-panel',
            'height'       => 'normal',
            'refresh'      => 300,
            'include_file' => 'plugins/myplugin/intropage_panels.php',
            'update_func'  => 'myplugin_intropage_update',
            'details_func' => 'myplugin_intropage_details',
            'request_vars' => [
                ['name' => 'device_id', 'type' => 'integer', 'required' => true, 'default' => 0],
            ],
        ]);
    }

    function myplugin_intropage_update($panel, $user_id): void {
        $panel['alarm'] = 'green';
        $panel['data']  = __('All systems nominal', 'myplugin');

        save_panel_result($panel, $user_id);
    }

    function myplugin_intropage_details() {
        $vars = intropage_validate_request_vars('myplugin_status');

        return [
            'name'   => __('My Plugin Status', 'myplugin'),
            'alarm'  => 'green',
            'detail' => __('Details for device %d', $vars['device_id'], 'myplugin'),
        ];
    }

Call `myplugin_register_intropage_panels()` from your plugin's
`config_arrays` or install hook, and call
`intropage_unregister_plugin_panels('myplugin')` from your uninstall hook.

## Translations

The texts use the text domain `intropage`. The sources are in `locales/po`
(`cacti.pot` and one `.po` file per language) and the compiled files Cacti
loads are in `locales/LC_MESSAGES` as `<language>.mo`. After changing a text,
run `sh locales/build_gettext.sh` from the plugin directory. It needs the GNU
gettext tools (`xgettext`, `msgmerge`, `msgfmt`) and writes `cacti.pot`,
updates every `.po` file and compiles the `.mo` files. `sh locales/build_mo.sh`
run from `locales` only compiles the `.mo` files again. The language files in
this version: ar-SA, bg-BG, de-DE, el-GR, es-ES, fr-FR, he-IL, hi-IN, it-IT,
ja-JP, ka-GE (no compiled file yet), ko-KR, nl-NL, pl-PL, pt-BR, pt-PT,
ru-RU, sv-SE, tr-TR, vi-VN, zh-CN, zh-TW.

## Development and tests

The tests run inside a Cacti installation with its Composer packages
installed, with the plugin in its `plugins/intropage` directory. They use stub
functions for the database and the Cacti API and do not need a database. The
file `tests/.cacti-version` holds `1.2.x`, which accepts any Cacti release;
any other value has to be equal to `include/cacti_version`.

From the Cacti directory:

    include/vendor/bin/pest --configuration=plugins/intropage/phpunit.xml

Add `--coverage-clover=plugins/intropage/coverage/clover.xml` to write a
coverage report (needs Xdebug). From the plugin directory:

    php tests/bin/validate-manifest.php
    php tests/bin/check-i18n-pot.php origin/develop
    php tests/bin/patch-coverage.php coverage/clover.xml origin/develop 100

- `validate-manifest.php` checks that `manifest.json` lists what is in the
  plugin directory.
- `check-i18n-pot.php` fails when translatable strings changed and
  `locales/po/cacti.pot` did not.
- `patch-coverage.php` fails when less than the given percent of the changed
  lines is covered.

The CI workflow `.github/workflows/plugin-ci-workflow.yml` installs Cacti 1.2.x
with MariaDB, installs the plugin with `plugin_manage.php`, checks the syntax
of every PHP file, runs these checks and the tests, and runs a poller cycle.

## Possible Bugs?

If you find a problem, open an issue at
https://github.com/Cacti/plugin_intropage/issues or write to
https://forums.cacti.net/viewtopic.php?f=5&t=51920

## Thanks

Tomas Macek, Peter Michael Calum, Trevor Leadley, Earendil

-----------------------------------------------
Copyright (c) 2004-2026 - The Cacti Group, Inc.
