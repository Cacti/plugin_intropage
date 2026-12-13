<?php
/* vim: ts=4
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group, Inc.                           |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 |                                                                         |
 | This program is distributed in the hope that it will be useful,         |
 | but WITHOUT ANY WARRANTY; without even the implied warranty of          |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the           |
 | GNU General Public License for more details.                            |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | This code is designed, written, and maintained by the Cacti Group. See  |
 | about.php and/or the AUTHORS file for specific developer information.   |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/*
 * Network Command panels: a headline view of the monitored estate. Four KPI
 * cards (availability, latency, incidents, monitored devices), a world or
 * country map of sites, a ranked list of degraded devices and the data
 * collector status.
 * Every query is limited to the devices the panel user may see.
 */

// Samples drawn in a KPI sparkline; longer trend series are averaged down.
const INTROPAGE_COMMAND_SPARK_POINTS = 48;

// Trend names written by command_collect() and purged with the other trends.
const INTROPAGE_COMMAND_TRENDS = ['cmd_avail', 'cmd_latency'];

/**
 * Registers the 'command' panel category.
 *
 * @return array The panel definitions provided by this file.
 */
function register_command(): array {
	global $registry;

	$registry['command'] = [
		'name'        => __('Network Command Panels', 'intropage'),
		'description' => __('Headline availability, latency, incident, site map and collector panels.', 'intropage')
	];

	$kpi = [
		'class'        => 'command',
		'level'        => PANEL_USER,
		'refresh'      => 300,
		'trefresh'     => false,
		'force'        => true,
		'width'        => 'quarter-panel',
		'height'       => 'normal',
		'height_fixed' => true,
		'alarm'        => 'grey',
		'requires'     => false,
		'details_func' => false,
		'trends_func'  => false
	];

	return [
		'command_availability' => array_merge($kpi, [
			'name'         => __('Network Availability', 'intropage'),
			'description'  => __('Average availability of the monitored devices and its change over the dashboard timespan.', 'intropage'),
			'priority'     => 99,
			'trefresh'     => 300,
			'update_func'  => 'command_availability',
			'trends_func'  => 'command_collect'
		]),
		'command_latency' => array_merge($kpi, [
			'name'         => __('Average Latency', 'intropage'),
			'description'  => __('Average ping time of the devices that are up, with its trend over the dashboard timespan.', 'intropage'),
			'priority'     => 98,
			'trefresh'     => 300,
			'update_func'  => 'command_latency',
			'trends_func'  => 'command_collect'
		]),
		'command_incidents' => array_merge($kpi, [
			'name'         => __('Active Incidents', 'intropage'),
			'description'  => __('Breached thresholds, or devices that are down or recovering, with the critical count.', 'intropage'),
			'priority'     => 97,
			'refresh'      => 60,
			'update_func'  => 'command_incidents',
			'details_func' => 'command_incidents_detail'
		]),
		'command_endpoints' => array_merge($kpi, [
			'name'         => __('Monitored Devices', 'intropage'),
			'description'  => __('Number of enabled devices and how many of them are up.', 'intropage'),
			'priority'     => 96,
			'update_func'  => 'command_endpoints'
		]),
		'command_site_map' => array_merge($kpi, [
			'name'         => __('Site Map', 'intropage'),
			'description'  => __('World map of the sites that have coordinates, coloured by the worst device status at each site.', 'intropage'),
			'priority'     => 95,
			'width'        => 'half-panel',
			'height'       => 'double',
			'height_fixed' => false,
			'update_func'  => 'command_site_map',
			// Narrowed by the dashboard's Site and Device filters (includes/filters.php)
			'request_vars' => [
				['name' => 'site', 'type' => 'numeric_list', 'default' => '-1'],
				['name' => 'device', 'type' => 'numeric_list', 'default' => '-1'],
			],
		]),
		'command_degraded' => array_merge($kpi, [
			'name'         => __('Degraded Devices', 'intropage'),
			'description'  => __('Devices that are down, recovering, or below the availability or above the ping alarm levels.', 'intropage'),
			'priority'     => 94,
			'height'       => 'double',
			'height_fixed' => false,
			'update_func'  => 'command_degraded',
			// Narrowed by the dashboard's Site and Device filters (includes/filters.php)
			'request_vars' => [
				['name' => 'site', 'type' => 'numeric_list', 'default' => '-1'],
				['name' => 'device', 'type' => 'numeric_list', 'default' => '-1'],
			],
		]),
		'command_collectors' => array_merge($kpi, [
			'name'         => __('Data Collector Status', 'intropage'),
			'description'  => __('Whether every enabled data collector has reported within three polling intervals.', 'intropage'),
			'priority'     => 93,
			'level'        => PANEL_SYSTEM,
			'refresh'      => 60,
			'update_func'  => 'command_collectors'
		])
	];
}

/**
 * Panel ids of the Network Command dashboard preset, in display order. The
 * two double-height panels follow the first row, so on a three-column
 * dashboard they share a row instead of stretching a normal panel beside them.
 *
 * @return array<int, string>
 */
function command_preset_panels(): array {
	return [
		'command_availability',
		'command_latency',
		'command_incidents',
		'command_site_map',
		'command_degraded',
		'command_endpoints',
		'command_collectors'
	];
}

/**
 * Splits a 'first/second' alarm level setting into floats. The ping setting
 * stores red/yellow and the availability setting yellow/red; callers name the
 * parts.
 *
 * @param string $option  The intropage setting name.
 * @param string $default The value used when the setting is empty or malformed.
 *
 * @return array{0: float, 1: float}
 */
function command_alarm_levels(string $option, string $default): array {
	$parts = explode('/', (string) read_config_option($option));

	if (count($parts) != 2 || !is_numeric($parts[0]) || !is_numeric($parts[1])) {
		$parts = explode('/', $default);
	}

	return [(float) $parts[0], (float) $parts[1]];
}

/**
 * Summarises the enabled devices one user may see.
 *
 * Devices without an availability method are left out of the availability and
 * latency averages, which would otherwise count them as always available.
 *
 * @param int $user_id The panel user.
 *
 * @return array{total: int, up: int, down: int, recovering: int, availability: float|null, latency: float|null}
 */
function command_device_summary(int $user_id): array {
	$summary = ['total' => 0, 'up' => 0, 'down' => 0, 'recovering' => 0, 'availability' => null, 'latency' => null];

	['simple' => $simple, 'allowed' => $allowed, 'cond' => $cond] = intropage_device_filter($user_id, 'AND id');

	if (!$simple && $allowed === false) {
		return $summary;
	}

	$row = db_fetch_row("SELECT COUNT(*) AS total,
		SUM(status = 3) AS up,
		SUM(status = 1) AS down,
		SUM(status = 2) AS recovering,
		AVG(CASE WHEN availability_method != 0 THEN availability END) AS availability,
		AVG(CASE WHEN availability_method != 0 AND status = 3 THEN cur_time END) AS latency
		FROM host
		WHERE disabled != 'on'
		AND deleted = ''
		$cond");

	if (!is_array($row) || !cacti_sizeof($row)) {
		return $summary;
	}

	foreach (['total', 'up', 'down', 'recovering'] as $key) {
		$summary[$key] = (int) ($row[$key] ?? 0);
	}

	foreach (['availability', 'latency'] as $key) {
		$summary[$key] = is_numeric($row[$key] ?? null) ? (float) $row[$key] : null;
	}

	return $summary;
}

/**
 * Trend function shared by the availability and latency panels: records the
 * averages each user sees. Users with simple permissions see the same devices,
 * so their summary is computed once.
 *
 * @return void
 */
function command_collect(): void {
	static $collected = false;

	// Both KPI panels name this function; one poller run records one sample.
	if ($collected) {
		return;
	}

	$collected = true;

	command_record_trends(get_user_list());
}

/**
 * Records the availability and latency samples of the given users. Users with
 * simple device permissions see the same devices and share one summary.
 *
 * @param array<int, array<string, mixed>> $users Rows with an 'id'.
 *
 * @return void
 */
function command_record_trends(array $users): void {
	$shared = null;

	foreach ($users as $user) {
		$user_id = (int) $user['id'];

		if (get_simple_device_perms($user_id)) {
			$shared ??= command_device_summary($user_id);
			$summary = $shared;
		} else {
			$summary = command_device_summary($user_id);
		}

		foreach (['cmd_avail' => 'availability', 'cmd_latency' => 'latency'] as $name => $key) {
			if ($summary[$key] !== null) {
				db_execute_prepared('INSERT INTO plugin_intropage_trends
					(name, value, user_id)
					VALUES (?, ?, ?)',
					[$name, round($summary[$key], 5), $user_id]);
			}
		}
	}
}

/**
 * Resolves the trend window: the timespan passed by the dashboard selector,
 * else the user's saved timespan, else the site default.
 *
 * @param int $user_id  The panel user.
 * @param int $timespan The timespan in seconds, or 0.
 *
 * @return int
 */
function command_timespan(int $user_id, int $timespan): int {
	if ($timespan <= 0) {
		$default  = read_config_option('intropage_timespan');
		$timespan = (int) ($user_id > 0 ? read_user_setting('intropage_timespan', $default, false, $user_id) : $default);
	}

	return $timespan > 0 ? $timespan : 86400;
}

/**
 * Reads one user's trend samples, oldest first, averaged down to at most
 * $points values.
 *
 * @param string $name     The trend name.
 * @param int    $user_id  The panel user.
 * @param int    $timespan The window in seconds.
 * @param int    $points   The most samples to return.
 *
 * @return array<int, float>
 */
function command_trend(string $name, int $user_id, int $timespan, int $points = INTROPAGE_COMMAND_SPARK_POINTS): array {
	$rows = db_fetch_assoc_prepared('SELECT value
		FROM plugin_intropage_trends
		WHERE name = ?
		AND user_id = ?
		AND cur_timestamp > DATE_SUB(NOW(), INTERVAL ? SECOND)
		ORDER BY cur_timestamp ASC',
		[$name, $user_id, $timespan]);

	$values = [];

	foreach ((array) $rows as $row) {
		if (is_numeric($row['value'])) {
			$values[] = (float) $row['value'];
		}
	}

	$count = count($values);

	if ($count <= $points) {
		return $values;
	}

	$averaged = [];

	for ($bucket = 0; $bucket < $points; $bucket++) {
		$slice      = array_slice($values, (int) floor($bucket * $count / $points), max(1, (int) (floor(($bucket + 1) * $count / $points) - floor($bucket * $count / $points))));
		$averaged[] = array_sum($slice) / count($slice);
	}

	return $averaged;
}

/**
 * Renders a sparkline through the core card API, with the same markup on
 * Cacti versions that predate card_sparkline().
 *
 * @param array<int, float> $values   The samples, oldest first.
 * @param string            $label    Accessible name of the trend.
 * @param string            $severity up, warn, down or none.
 *
 * @return string
 */
function command_sparkline(array $values, string $label, string $severity): string {
	return function_exists('card_sparkline') ? card_sparkline($values, $label, $severity) : command_sparkline_markup($values, $label, $severity);
}

/**
 * The card_sparkline() markup, for Cacti versions without it.
 *
 * @param array<int, float> $values   The samples, oldest first.
 * @param string            $label    Accessible name of the trend.
 * @param string            $severity up, warn, down or none.
 *
 * @return string
 */
function command_sparkline_markup(array $values, string $label, string $severity): string {
	$count = count($values);

	if ($count < 2) {
		return '<div class="ccSpark ccSpark--empty" role="img" aria-label="' . html_escape($label) . '"></div>';
	}

	$min  = min($values);
	$span = max($values) - $min;
	$line = [];

	foreach (array_values($values) as $index => $value) {
		$y      = ($span == 0) ? 14 : 26 - (($value - $min) / $span) * 24;
		$line[] = number_format(($index / ($count - 1)) * 100, 2, '.', '') . ',' . number_format($y, 2, '.', '');
	}

	$points = implode(' ', $line);

	return '<div class="ccSpark">'
		. '<svg class="ccSparkSvg" viewBox="0 0 100 28" preserveAspectRatio="none" role="img" aria-label="' . html_escape($label) . '">'
		. '<polygon class="ccSparkArea ccSparkArea--' . $severity . '" points="0,28 ' . $points . ' 100,28" />'
		. '<polyline class="ccSparkLine ccSparkLine--' . $severity . '" points="' . $points . '" fill="none" vector-effect="non-scaling-stroke" />'
		. '</svg></div>';
}

/**
 * Maps a panel alarm colour to a card severity token.
 *
 * @param string $alarm green, yellow, red or grey.
 *
 * @return string
 */
function command_severity(string $alarm): string {
	return ['green' => 'up', 'yellow' => 'warn', 'red' => 'down'][$alarm] ?? 'none';
}

/**
 * Builds a KPI card body: a large value, an optional coloured note beside it,
 * a caption and an optional trend line.
 *
 * @param string $value    The headline value, already formatted.
 * @param string $caption  The line beneath the value.
 * @param string $note     Short text beside the value (a change or a count), or ''.
 * @param string $severity Severity token of the note.
 * @param string $trend    Sparkline HTML, or ''.
 *
 * @return string
 */
function command_kpi(string $value, string $caption, string $note = '', string $severity = 'none', string $trend = ''): string {
	return '<div class="cmdKpi">'
		. '<div class="cmdKpiHead"><span class="cmdKpiValue">' . html_escape($value) . '</span>'
		. ($note !== '' ? '<span class="cmdKpiNote cmdKpiNote--' . $severity . '">' . html_escape($note) . '</span>' : '')
		. '</div>'
		. ($trend !== '' ? '<div class="cmdKpiTrend">' . $trend . '</div>' : '')
		. '<span class="cmdKpiCaption">' . html_escape($caption) . '</span>'
		. '</div>';
}

/**
 * Formats a change between the first and last trend samples, or '' when the
 * window holds fewer than two samples.
 *
 * @param array<int, float> $values   The samples, oldest first.
 * @param int               $decimals Decimal places.
 * @param string            $unit     Suffix such as '%' or ' ms'.
 *
 * @return string
 */
function command_change(array $values, int $decimals, string $unit): string {
	if (count($values) < 2) {
		return '';
	}

	$delta = round(end($values) - reset($values), $decimals);

	if ($delta == 0) {
		return '±' . number_format_i18n(0, $decimals) . $unit;
	}

	return ($delta > 0 ? '+' : '−') . number_format_i18n(abs($delta), $decimals) . $unit;
}

/**
 * Update function of the 'command_availability' panel.
 *
 * @param array $panel    The panel row.
 * @param int   $user_id  The panel user.
 * @param int   $timespan The trend window in seconds, or 0.
 *
 * @return void
 */
function command_availability($panel, $user_id, $timespan = 0): void {
	$user_id = (int) $user_id;
	$summary = command_device_summary($user_id);

	if ($summary['availability'] === null) {
		$panel['alarm'] = 'grey';
		$panel['data']  = command_kpi('—', __('No devices with an availability method', 'intropage'));

		save_panel_result($panel, $user_id);

		return;
	}

	[$yellow, $red] = command_alarm_levels('intropage_alert_worst_availability', '99/95');

	$availability   = $summary['availability'];
	$panel['alarm'] = $availability < $red ? 'red' : ($availability < $yellow ? 'yellow' : 'green');

	$window = command_timespan($user_id, (int) $timespan);
	$trend  = command_trend('cmd_avail', $user_id, $window);
	$change = command_change($trend, 2, '%');
	$rising = count($trend) >= 2 && end($trend) >= reset($trend);

	$panel['data'] = command_kpi(
		number_format_i18n($availability, 2) . '%',
		__('Average over %s devices', number_format_i18n($summary['total'], 0), 'intropage'),
		$change,
		$change === '' ? 'none' : ($rising ? 'up' : 'down')
	);

	save_panel_result($panel, $user_id);
}

/**
 * Update function of the 'command_latency' panel.
 *
 * @param array $panel    The panel row.
 * @param int   $user_id  The panel user.
 * @param int   $timespan The trend window in seconds, or 0.
 *
 * @return void
 */
function command_latency($panel, $user_id, $timespan = 0): void {
	$user_id = (int) $user_id;
	$summary = command_device_summary($user_id);

	if ($summary['latency'] === null) {
		$panel['alarm'] = 'grey';
		$panel['data']  = command_kpi('—', __('No devices are up', 'intropage'));

		save_panel_result($panel, $user_id);

		return;
	}

	[$red, $yellow] = command_alarm_levels('intropage_alert_worst_ping', '20/10');

	$latency        = $summary['latency'];
	$panel['alarm'] = $latency > $red ? 'red' : ($latency > $yellow ? 'yellow' : 'green');

	$window = command_timespan($user_id, (int) $timespan);
	$trend  = command_trend('cmd_latency', $user_id, $window);

	$panel['data'] = command_kpi(
		number_format_i18n($latency, $latency < 10 ? 1 : 0) . ' ms',
		__('Average of %s devices that are up', number_format_i18n($summary['up'], 0), 'intropage'),
		'',
		'none',
		command_sparkline($trend, __('Average latency trend', 'intropage'), command_severity($panel['alarm']))
	);

	save_panel_result($panel, $user_id);
}

/**
 * Chooses where incidents are read from. 'auto' uses Thold when it is enabled.
 * A configured 'thold' source falls back to devices when Thold is unavailable,
 * and says so through the second element.
 *
 * @return array{0: string, 1: bool} The source ('thold' or 'hosts') and whether
 *                                   a Thold setting had to fall back.
 */
function command_incident_source(): array {
	// Forced read: a web request otherwise serves the value cached in the session,
	// which stays stale for other users after an administrator changes the setting.
	$setting = read_config_option('intropage_command_incident_source', true);
	$thold   = api_plugin_is_enabled('thold')
		&& function_exists('intropage_load_thold_functions')
		&& intropage_load_thold_functions()
		&& function_exists('get_allowed_thresholds');

	if ($setting == 'hosts') {
		return ['hosts', false];
	}

	if ($thold) {
		return ['thold', false];
	}

	return ['hosts', $setting == 'thold'];
}

/**
 * SQL conditions for breached and triggered thresholds, matching the Thold
 * panel: breached is any alert state, triggered has also reached its fail count.
 *
 * @return array{breached: string, triggered: string}
 */
function command_thold_conditions(): array {
	if (db_column_exists('thold_data', 'thold_per_enabled')) {
		$enabled = "(td.thold_enabled = 'on' AND td.thold_per_enabled = 'on')";
	} else {
		$enabled = "td.thold_enabled = 'on'";
	}

	return [
		'breached'  => "h.status = 3 AND $enabled AND (td.thold_alert != 0 OR td.bl_alert > 0)",
		'triggered' => "h.status = 3 AND $enabled AND ((td.thold_alert != 0 AND td.thold_fail_count >= td.thold_fail_trigger)
			OR (td.bl_alert > 0 AND td.bl_fail_count >= td.bl_fail_trigger))"
	];
}

/**
 * Counts incidents for one user.
 *
 * @param int    $user_id The panel user.
 * @param string $source  'thold' or 'hosts'.
 *
 * @return array{total: int, critical: int}
 */
function command_incident_counts(int $user_id, string $source): array {
	if ($source == 'thold') {
		$breached  = 0;
		$triggered = 0;
		$where     = command_thold_conditions();

		get_allowed_thresholds($where['breached'], 'null', '1', $breached, $user_id);
		get_allowed_thresholds($where['triggered'], 'null', '1', $triggered, $user_id);

		return ['total' => (int) $breached, 'critical' => (int) $triggered];
	}

	$summary = command_device_summary($user_id);

	return ['total' => $summary['down'] + $summary['recovering'], 'critical' => $summary['down']];
}

/**
 * Update function of the 'command_incidents' panel.
 *
 * @param array $panel   The panel row.
 * @param int   $user_id The panel user.
 *
 * @return void
 */
function command_incidents($panel, $user_id): void {
	$user_id             = (int) $user_id;
	[$source, $fellback] = command_incident_source();
	$counts              = command_incident_counts($user_id, $source);

	if ($counts['critical'] > 0) {
		$panel['alarm'] = 'red';
	} elseif ($counts['total'] > 0) {
		$panel['alarm'] = 'yellow';
	} else {
		$panel['alarm'] = 'green';
	}

	$note = $counts['critical'] > 0 ? __('%s Critical', number_format_i18n($counts['critical'], 0), 'intropage') : '';

	if ($source == 'thold') {
		$caption = __('Breached thresholds; critical ones have triggered', 'intropage');
	} elseif ($fellback) {
		$caption = __('Thold is not available; showing devices down or recovering', 'intropage');
	} else {
		$caption = __('Devices down or recovering; critical ones are down', 'intropage');
	}

	$panel['data'] = command_kpi(number_format_i18n($counts['total'], 0), $caption, $note, 'down');

	save_panel_result($panel, $user_id);
}

/**
 * Detail window of the 'command_incidents' panel: the incidents themselves.
 *
 * @return array
 */
function command_incidents_detail(): array {
	global $config;

	$user_id = (int) $_SESSION['sess_user_id'];

	$panel = [
		'name'   => __('Active Incidents', 'intropage'),
		'alarm'  => 'green',
		'detail' => ''
	];

	[$source] = command_incident_source();

	$rows = [];

	if ($source == 'thold') {
		$total = 0;
		$where = command_thold_conditions();
		$items = get_allowed_thresholds($where['breached'], 'td.thold_fail_count DESC', '50', $total, $user_id);

		foreach ((array) $items as $item) {
			$critical = ($item['thold_alert'] != 0 && $item['thold_fail_count'] >= $item['thold_fail_trigger'])
				|| ($item['bl_alert'] > 0 && $item['bl_fail_count'] >= $item['bl_fail_trigger']);

			$rows[] = [
				'name'     => $item['name_cache'] ?? ($item['name'] ?? ''),
				'state'    => $critical ? __('Triggered', 'intropage') : __('Breached', 'intropage'),
				'critical' => $critical,
				'url'      => api_plugin_user_realm_auth('thold_graph.php') ? $config['url_path'] . 'plugins/thold/thold_graph.php?tab=thold&triggered=1' : ''
			];
		}
	} else {
		['simple' => $simple, 'allowed' => $allowed, 'cond' => $cond] = intropage_device_filter($user_id, 'AND id');

		if ($simple || $allowed !== false) {
			$hosts = db_fetch_assoc("SELECT id, description, status
				FROM host
				WHERE disabled != 'on'
				AND deleted = ''
				AND status IN (1, 2)
				$cond
				ORDER BY status ASC, description ASC
				LIMIT 50");

			$console = get_console_access($user_id);

			foreach ((array) $hosts as $host) {
				$rows[] = [
					'name'     => $host['description'],
					'state'    => $host['status'] == 1 ? __('Down', 'intropage') : __('Recovering', 'intropage'),
					'critical' => $host['status'] == 1,
					'url'      => $console ? $config['url_path'] . 'host.php?action=edit&id=' . $host['id'] : ''
				];
			}
		}
	}

	if (!cacti_sizeof($rows)) {
		$panel['detail'] = __('No active incidents', 'intropage');

		return $panel;
	}

	$panel['detail'] = '<table class="cactiTable"><tr class="tableHeader"><th class="left">' . __('Incident', 'intropage') . '</th><th class="left">' . __('State', 'intropage') . '</th></tr>';

	foreach ($rows as $index => $row) {
		$panel['alarm'] = $row['critical'] ? 'red' : ($panel['alarm'] == 'red' ? 'red' : 'yellow');

		$name = html_escape($row['name']);

		if ($row['url'] != '') {
			$name = '<a class="linkEditMain" href="' . html_escape($row['url']) . '">' . $name . '</a>';
		}

		$panel['detail'] .= '<tr class="' . ($index % 2 == 0 ? 'even' : 'odd') . '"><td class="left">' . $name . '</td>'
			. '<td class="left"><span class="inpa_sq color_' . ($row['critical'] ? 'red' : 'yellow') . '"></span>' . html_escape($row['state']) . '</td></tr>';
	}

	$panel['detail'] .= '</table>';

	return $panel;
}

/**
 * Update function of the 'command_endpoints' panel.
 *
 * @param array $panel   The panel row.
 * @param int   $user_id The panel user.
 *
 * @return void
 */
function command_endpoints($panel, $user_id): void {
	$user_id = (int) $user_id;
	$summary = command_device_summary($user_id);

	$panel['alarm'] = $summary['total'] > 0 ? 'green' : 'grey';
	$panel['data']  = command_kpi(
		number_format_i18n($summary['total'], 0),
		__('%s up, %s down', number_format_i18n($summary['up'], 0), number_format_i18n($summary['down'], 0), 'intropage')
	);

	save_panel_result($panel, $user_id);
}

/**
 * Returns the land outline path of images/world-land.svg: Natural Earth 1:110m,
 * equirectangular, x = longitude, y = -latitude.
 *
 * @return string The SVG path data, or '' when the file is missing.
 */
function command_world_path(): string {
	static $path = null;

	if ($path === null) {
		$svg  = @file_get_contents(__DIR__ . '/../images/world-land.svg');
		$path = ($svg !== false && preg_match('/<path d="([^"]+)"/', $svg, $match)) ? $match[1] : '';
	}

	return $path;
}

/**
 * Projects a latitude and longitude onto the map, clamped to its 84N..60S view.
 *
 * @param float $latitude  Degrees north.
 * @param float $longitude Degrees east.
 *
 * @return array{0: float, 1: float} The x and y map coordinates.
 */
function command_map_point(float $latitude, float $longitude): array {
	return [max(-180.0, min(180.0, $longitude)), -max(-60.0, min(84.0, $latitude))];
}

/**
 * Returns the part of the map the Site Map Area setting asks for, or null for
 * the whole world. A zoomed view is [west, south, east, north] in degrees,
 * widened to the world map's 5:2 shape, with 'k' the factor that narrows
 * longitude at the view's latitude so countries keep their shape (x =
 * longitude * k, y = -latitude) and 'focus' the country it was chosen for.
 *
 * @param string                                $area   'world', 'sites' or an ISO 3166-1 code.
 * @param array<int, array{0: float, 1: float}> $points The sites' [latitude, longitude].
 *
 * @return array{west: float, south: float, east: float, north: float, k: float, focus: string}|null
 */
function command_map_view(string $area, array $points): ?array {
	require_once __DIR__ . '/../includes/countries.php';

	if ($area === 'sites') {
		if (!cacti_sizeof($points)) {
			return null;
		}

		$lats  = array_column($points, 0);
		$lons  = array_column($points, 1);
		$pad   = max(1.0, (max($lats) - min($lats) + max($lons) - min($lons)) * 0.1);
		$box   = [min($lons) - $pad, min($lats) - $pad, max($lons) + $pad, max($lats) + $pad];
		$focus = '';
	} else {
		$country = intropage_countries()[$area] ?? null;

		if ($country === null) {
			return null;
		}

		$view  = array_map('floatval', $country['view']);
		$pad   = max(0.5, ($view[2] - $view[0] + $view[3] - $view[1]) * 0.03);
		$box   = [$view[0] - $pad, $view[1] - $pad, $view[2] + $pad, $view[3] + $pad];
		$focus = $area;
	}

	[$west, $south, $east, $north] = $box;

	$k = max(0.2, cos(deg2rad(($south + $north) / 2)));

	// widen the short side to the 5:2 panel shape
	$width  = ($east - $west) * $k;
	$height = $north - $south;

	if ($width < $height * 2.5) {
		$grow  = ($height * 2.5 - $width) / $k / 2;
		$west -= $grow;
		$east += $grow;
	} else {
		$grow   = ($width / 2.5 - $height) / 2;
		$south -= $grow;
		$north += $grow;
	}

	return ['west' => $west, 'south' => $south, 'east' => $east, 'north' => $north, 'k' => $k, 'focus' => $focus];
}

/**
 * Projects a latitude and longitude onto a map view: the world map when the
 * view is null, otherwise the zoomed view of command_map_view().
 *
 * @param float      $latitude  Degrees north.
 * @param float      $longitude Degrees east.
 * @param array|null $view      The view.
 *
 * @return array{0: float, 1: float} The x and y map coordinates.
 */
function command_view_point(float $latitude, float $longitude, ?array $view): array {
	return $view === null ? command_map_point($latitude, $longitude) : [$longitude * $view['k'], -$latitude];
}

/**
 * Returns the outline of a zoomed view: a <use> of images/countries.svg for
 * every country that reaches into it, the chosen country marked.
 *
 * @param array $view The view of command_map_view().
 *
 * @return string The SVG markup.
 */
function command_view_land(array $view): string {
	global $config;

	require_once __DIR__ . '/../includes/countries.php';

	$sprite = $config['url_path'] . 'plugins/intropage/images/countries.svg';
	$uses   = '';

	foreach (intropage_countries() as $code => $country) {
		[$west, $south, $east, $north] = array_map('floatval', $country['bbox']);

		if ($east < $view['west'] || $west > $view['east'] || $north < $view['south'] || $south > $view['north']) {
			continue;
		}

		$class = 'cmdMapLand cmdMapLand--country' . ($code === $view['focus'] ? ' cmdMapLand--focus' : '');
		$uses .= '<use class="' . $class . '" href="' . html_escape($sprite . '#' . $code) . '" />';
	}

	return '<g transform="scale(' . number_format($view['k'], 4, '.', '') . ' 1)">' . $uses . '</g>';
}

/**
 * Validates the arcs another plugin supplies through the
 * 'intropage_site_map_arcs' hook. Each arc is an array with 'from' and 'to'
 * as [latitude, longitude], an optional 'severity' (up, warn, down, none) and
 * an optional 'label'. Anything else is dropped.
 *
 * @param mixed $arcs The hook result.
 *
 * @return array<int, array{from: array{0: float, 1: float}, to: array{0: float, 1: float}, severity: string, label: string}>
 */
function command_valid_arcs($arcs): array {
	$valid = [];

	if (!is_array($arcs)) {
		return $valid;
	}

	foreach ($arcs as $arc) {
		if (!is_array($arc)) {
			continue;
		}

		$ends = [];

		foreach (['from', 'to'] as $end) {
			$point = $arc[$end] ?? null;

			if (!is_array($point) || count($point) != 2 || !is_numeric($point[0] ?? null) || !is_numeric($point[1] ?? null)
				|| abs((float) $point[0]) > 90 || abs((float) $point[1]) > 180) {
				continue 2;
			}

			$ends[$end] = [(float) $point[0], (float) $point[1]];
		}

		$severity = in_array($arc['severity'] ?? 'none', ['up', 'warn', 'down', 'none'], true) ? $arc['severity'] ?? 'none' : 'none';

		$valid[] = [
			'from'     => $ends['from'],
			'to'       => $ends['to'],
			'severity' => $severity,
			'label'    => is_scalar($arc['label'] ?? null) ? (string) $arc['label'] : ''
		];

		if (count($valid) >= 200) {
			break;
		}
	}

	return $valid;
}

/**
 * Update function of the 'command_site_map' panel.
 *
 * Sites show only when they hold at least one device the user may see, so the
 * map never reveals a site the user cannot otherwise find. Each pin takes the
 * worst status at its site: down, then recovering, then unknown, then up.
 *
 * @param array $panel   The panel row.
 * @param int   $user_id The panel user.
 *
 * @return void
 */
function command_site_map($panel, $user_id): void {
	global $config;

	$user_id        = (int) $user_id;
	$panel['alarm'] = 'grey';

	['simple' => $simple, 'allowed' => $allowed, 'cond' => $cond] = intropage_device_filter($user_id, 'AND h.id', $panel['vars'] ?? []);

	$sites = [];

	if ($simple || $allowed !== false) {
		$sites = db_fetch_assoc("SELECT s.id, s.name, s.latitude, s.longitude,
			COUNT(h.id) AS devices,
			SUM(h.status = 1) AS down,
			SUM(h.status = 2) AS recovering,
			SUM(h.status = 3) AS up
			FROM sites AS s
			INNER JOIN host AS h
			ON h.site_id = s.id
			WHERE h.disabled != 'on'
			AND h.deleted = ''
			$cond
			GROUP BY s.id, s.name, s.latitude, s.longitude
			ORDER BY s.name");
	}

	$pins    = [];
	$missing = 0;
	$outside = 0;
	$counts  = ['up' => 0, 'warn' => 0, 'down' => 0, 'none' => 0];
	$console = get_console_access($user_id);
	$placed  = [];

	foreach ((array) $sites as $site) {
		if ((float) $site['latitude'] == 0 && (float) $site['longitude'] == 0) {
			$missing++;

			continue;
		}

		$placed[] = $site;
	}

	$view = command_map_view((string) read_config_option('intropage_site_map_area'),
		array_map(static fn ($site) => [(float) $site['latitude'], (float) $site['longitude']], $placed));

	// pins keep their world-map size in a zoomed view, which needs finer coordinates
	$scale  = $view === null ? 1.0 : ($view['east'] - $view['west']) * $view['k'] / 360;
	$number = static fn (float $value): string => number_format($value, $view === null ? 2 : 3, '.', '');

	foreach ($placed as $site) {
		if ($view !== null && ($site['latitude'] < $view['south'] || $site['latitude'] > $view['north']
			|| $site['longitude'] < $view['west'] || $site['longitude'] > $view['east'])) {
			$outside++;

			continue;
		}

		if ($site['down'] > 0) {
			$severity = 'down';
		} elseif ($site['recovering'] > 0) {
			$severity = 'warn';
		} elseif ($site['up'] == $site['devices']) {
			$severity = 'up';
		} else {
			$severity = 'none';
		}

		$counts[$severity]++;

		[$x, $y] = command_view_point((float) $site['latitude'], (float) $site['longitude'], $view);

		$title = __('%s: %s devices, %s down, %s recovering', $site['name'], $site['devices'], (int) $site['down'], (int) $site['recovering'], 'intropage');
		$pin   = '<g class="cmdMapPin cmdMapPin--' . $severity . '"><title>' . html_escape($title) . '</title>'
			. '<circle cx="' . $number($x) . '" cy="' . $number($y) . '" r="' . ($view === null ? '2.6' : $number(2.6 * $scale)) . '" /></g>';

		if ($console) {
			$pin = '<a href="' . html_escape($config['url_path'] . 'host.php?site_id=' . $site['id']) . '">' . $pin . '</a>';
		}

		$pins[] = $pin;
	}

	$arcs = command_valid_arcs(api_plugin_hook_function('intropage_site_map_arcs', ['user_id' => $user_id, 'arcs' => []])['arcs'] ?? []);

	$lines = '';

	foreach ($arcs as $arc) {
		[$x1, $y1] = command_view_point($arc['from'][0], $arc['from'][1], $view);
		[$x2, $y2] = command_view_point($arc['to'][0], $arc['to'][1], $view);

		// lift the midpoint north by a quarter of the distance for a great-circle feel
		$lift = hypot($x2 - $x1, $y2 - $y1) / 4;
		$cx   = ($x1 + $x2) / 2;
		$cy   = ($y1 + $y2) / 2 - $lift;

		$lines .= '<path class="cmdMapArc cmdMapArc--' . $arc['severity'] . '" vector-effect="non-scaling-stroke" d="M' . implode(' ', array_map($number, [$x1, $y1])) . ' Q'
			. implode(' ', array_map($number, [$cx, $cy, $x2, $y2])) . '">'
			. ($arc['label'] !== '' ? '<title>' . html_escape($arc['label']) . '</title>' : '') . '</path>';
	}

	if ($counts['down'] > 0) {
		$panel['alarm'] = 'red';
	} elseif ($counts['warn'] > 0) {
		$panel['alarm'] = 'yellow';
	} elseif ($counts['up'] > 0) {
		$panel['alarm'] = 'green';
	}

	$label = __('Map of %s sites', number_format_i18n(count($pins), 0), 'intropage');

	if ($view === null) {
		$box  = '-180 -84 360 144';
		$land = '<path class="cmdMapLand" d="' . html_escape(command_world_path()) . '" />';
	} else {
		$box = implode(' ', array_map($number, [
			$view['west'] * $view['k'], -$view['north'], ($view['east'] - $view['west']) * $view['k'], $view['north'] - $view['south']
		]));
		$land = command_view_land($view);
	}

	$panel['data'] = '<div class="cmdMap">'
		. '<svg class="cmdMapSvg" viewBox="' . $box . '" role="img" aria-label="' . html_escape($label) . '">'
		. $land
		. $lines . implode('', $pins)
		. '</svg>'
		. '<div class="cmdMapLegend">'
		. '<span><span class="cmdMapKey cmdMapKey--up"></span>' . __('%s up', number_format_i18n($counts['up'], 0), 'intropage') . '</span>'
		. '<span><span class="cmdMapKey cmdMapKey--warn"></span>' . __('%s recovering', number_format_i18n($counts['warn'], 0), 'intropage') . '</span>'
		. '<span><span class="cmdMapKey cmdMapKey--down"></span>' . __('%s down', number_format_i18n($counts['down'], 0), 'intropage') . '</span>'
		. ($counts['none'] > 0 ? '<span><span class="cmdMapKey cmdMapKey--none"></span>' . __('%s unknown', number_format_i18n($counts['none'], 0), 'intropage') . '</span>' : '')
		. ($outside > 0 ? '<span class="cmdMapMissing">' . __('Sites outside this map: %s', number_format_i18n($outside, 0), 'intropage') . '</span>' : '')
		. ($missing > 0 ? '<span class="cmdMapMissing">' . __('Sites without coordinates: %s', number_format_i18n($missing, 0), 'intropage') . '</span>' : '')
		. '</div></div>';

	if (!cacti_sizeof($pins) && !$missing && !$outside) {
		$panel['data'] = __('No sites with visible devices', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

/**
 * Update function of the 'command_degraded' panel: devices that are down,
 * recovering, below the availability alarm level or above the ping alarm
 * level, worst first.
 *
 * @param array $panel   The panel row.
 * @param int   $user_id The panel user.
 *
 * @return void
 */
function command_degraded($panel, $user_id): void {
	global $config;

	$user_id        = (int) $user_id;
	$panel['alarm'] = 'green';

	[$ping_red, $ping_yellow]   = command_alarm_levels('intropage_alert_worst_ping', '20/10');
	[$avail_yellow, $avail_red] = command_alarm_levels('intropage_alert_worst_availability', '99/95');

	['simple' => $simple, 'allowed' => $allowed, 'cond' => $cond] = intropage_device_filter($user_id, 'AND id', $panel['vars'] ?? []);

	$hosts = [];

	if ($simple || $allowed !== false) {
		$lines = get_panel_lines_count($panel['height'] ?? 'double', $user_id);

		$hosts = db_fetch_assoc_prepared("SELECT id, description, status, disabled, availability, cur_time, avg_time
			FROM host
			WHERE disabled != 'on'
			AND deleted = ''
			AND availability_method != 0
			AND (status IN (1, 2) OR availability < ? OR (status = 3 AND cur_time > ?))
			$cond
			ORDER BY FIELD(status, 1, 2) = 0, status, availability ASC, cur_time - avg_time DESC
			LIMIT " . (int) $lines,
			[$avail_yellow, $ping_yellow]);
	}

	if (!$simple && $allowed === false) {
		// No visible device, or none in the dashboard's site and device context.
		$panel['data'] = '<div class="cmdEmpty">' . __('No devices to show', 'intropage') . '</div>';

		save_panel_result($panel, $user_id);

		return;
	}

	if (!cacti_sizeof($hosts)) {
		$panel['data'] = '<div class="cmdEmpty">' . __('All devices are within their alarm levels', 'intropage') . '</div>';

		save_panel_result($panel, $user_id);

		return;
	}

	$console = get_console_access($user_id);

	$panel['data'] = '<table class="cactiTable cmdDegraded"><tr class="tableHeader">'
		. '<th class="left">' . __('Device', 'intropage') . '</th>'
		. '<th class="left">' . __('Status', 'intropage') . '</th>'
		. '<th class="right">' . __('Availability', 'intropage') . '</th>'
		. '<th class="right">' . __('Latency', 'intropage') . '</th></tr>';

	foreach ($hosts as $index => $host) {
		if ($host['status'] == 1 || $host['availability'] < $avail_red || $host['cur_time'] > $ping_red) {
			$panel['alarm'] = 'red';
		} elseif ($panel['alarm'] == 'green') {
			$panel['alarm'] = 'yellow';
		}

		$name = html_escape($host['description']);

		if ($console) {
			$name = '<a class="linkEditMain" href="' . html_escape($config['url_path'] . 'host.php?action=edit&id=' . $host['id']) . '">' . $name . '</a>';
		}

		// a down device has no current ping time
		$latency = $host['status'] == 1 ? '—' : number_format_i18n((float) $host['cur_time'], 1) . ' ms'
			. ' <span class="cmdMuted">(' . __('avg %s', number_format_i18n((float) $host['avg_time'], 1), 'intropage') . ')</span>';

		$panel['data'] .= '<tr class="' . ($index % 2 == 0 ? 'even' : 'odd') . '">'
			. '<td class="left">' . $name . '</td>'
			. '<td class="left">' . get_colored_device_status($host['disabled'] == 'on', (int) $host['status']) . '</td>'
			. '<td class="right">' . number_format_i18n((float) $host['availability'], 2) . '%</td>'
			. '<td class="right">' . $latency . '</td></tr>';
	}

	$panel['data'] .= '</table>';

	save_panel_result($panel, $user_id);
}

/**
 * Update function of the 'command_collectors' panel. A collector counts as
 * offline when its status is down or it has not reported within three polling
 * intervals.
 *
 * @param array $panel   The panel row.
 * @param int   $user_id The panel user.
 *
 * @return void
 */
function command_collectors($panel, $user_id): void {
	$interval = (int) read_config_option('poller_interval');
	$interval = $interval > 0 ? $interval : 300;

	$pollers = db_fetch_assoc_prepared("SELECT id, name, status, last_update,
		(status = 3 OR UNIX_TIMESTAMP(last_update) < UNIX_TIMESTAMP() - ?) AS offline
		FROM poller
		WHERE disabled = ''
		ORDER BY id",
		[$interval * 3]);

	$offline = array_values(array_filter((array) $pollers, static fn ($poller) => (bool) $poller['offline']));
	$total   = cacti_sizeof($pollers);

	if ($total == 0) {
		$panel['alarm'] = 'grey';
		$panel['data']  = command_kpi('—', __('No enabled data collectors', 'intropage'));
	} elseif (!cacti_sizeof($offline)) {
		$panel['alarm'] = 'green';
		$panel['data']  = '<div class="cmdBadge cmdBadge--up">' . __('All collectors online (%s)', number_format_i18n($total, 0), 'intropage') . '</div>';
	} else {
		$panel['alarm'] = 'red';
		$panel['data']  = '<div class="cmdBadge cmdBadge--down">' . __('Collectors offline: %s of %s', number_format_i18n(count($offline), 0), number_format_i18n($total, 0), 'intropage') . '</div><ul class="cmdList">';

		foreach (array_slice($offline, 0, 5) as $poller) {
			// a collector that never reported keeps the zero date
			$seen = strtotime((string) $poller['last_update']);
			$seen = $seen === false || $seen <= 0 ? __('never reported', 'intropage') : __('last seen %s', html_escape((string) $poller['last_update']), 'intropage');

			$panel['data'] .= '<li>' . html_escape($poller['name']) . ' <span class="cmdMuted">' . $seen . '</span></li>';
		}

		$panel['data'] .= '</ul>';
	}

	save_panel_result($panel, $user_id);
}
