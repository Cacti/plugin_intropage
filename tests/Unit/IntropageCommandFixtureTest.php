<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Renders every Network Command panel state with the real panel functions
 * into tests/fixtures/Ui/command-panels.html, which the browser tests style
 * with each theme. The test fails when the stored fixture no longer matches
 * the panel output; set UPDATE_COMMAND_FIXTURE=1 to rewrite it.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/command.php';

/**
 * Runs a panel function with scripted queries and returns the HTML it saved.
 *
 * @param callable             $panel  The panel update function.
 * @param array<string, mixed> $routes SQL fragment => result.
 * @param string               $height The panel height.
 *
 * @return array{string, string} The panel HTML and alarm colour.
 */
function command_fixture_render(callable $panel, array $routes, string $height = 'normal'): array {
	$GLOBALS['__test_db_calls'] = [];
	$GLOBALS['__test_query']    = function ($kind, $sql, $params) use ($routes) {
		foreach ($routes as $fragment => $result) {
			if (strpos($sql, $fragment) !== false) {
				return $result;
			}
		}

		return $kind === 'assoc' || $kind === 'row' ? [] : '';
	};

	$panel(['id' => 1, 'data' => '', 'alarm' => 'grey', 'height' => $height], 5, 86400);

	foreach (array_reverse($GLOBALS['__test_db_calls']) as $call) {
		if (strpos($call['sql'], 'SET data = ?') !== false) {
			return [$call['params'][0], $call['params'][1]];
		}
	}

	return ['', 'grey'];
}

/**
 * Renders with the Site Map Area setting set to $area.
 *
 * @param string   $area   The setting value.
 * @param callable $render Returns the render result.
 *
 * @return array{string, string} The panel HTML and alarm colour.
 */
function command_fixture_area(string $area, callable $render): array {
	$GLOBALS['__test_config']['intropage_site_map_area'] = $area;

	$result = $render();

	unset($GLOBALS['__test_config']['intropage_site_map_area']);

	return $result;
}

function command_fixture_trend(array $values): array {
	return array_map(static fn ($value) => ['value' => (string) $value], $values);
}

function command_fixture_summary(array $row): array {
	return array_merge(['total' => 1420, 'up' => 1412, 'down' => 2, 'recovering' => 6, 'availability' => 99.98, 'latency' => 24.0], $row);
}

it('matches the stored browser fixture', function () {
	$GLOBALS['__test_config'] = [
		'intropage_alert_worst_ping'         => '20/10',
		'intropage_alert_worst_availability' => '99/95',
		'intropage_command_incident_source'  => 'hosts',
		'poller_interval'                    => 300,
	];
	$GLOBALS['__test_simple_perms'] = true;
	$GLOBALS['__test_hooks']        = ['intropage_site_map_arcs' => function ($data) {
		$data['arcs'] = [
			['from' => [37.77, -122.42], 'to' => [51.5, -0.12], 'severity' => 'up', 'label' => 'San Francisco to London'],
			['from' => [51.5, -0.12], 'to' => [1.35, 103.82], 'severity' => 'warn', 'label' => 'London to Singapore'],
			['from' => [1.35, 103.82], 'to' => [-33.87, 151.21], 'severity' => 'down', 'label' => 'Singapore to Sydney'],
			['from' => [40.71, -74.0], 'to' => [-23.55, -46.63], 'label' => 'New York to São Paulo'],
		];

		return $data;
	}];

	$_SESSION['sess_user_id'] = 5;

	$console = ['FROM user_auth_realm' => [['realm_id' => 8]]];

	$panels = [
		['Global Availability', command_fixture_render('command_availability', [
			'FROM host'                    => command_fixture_summary([]),
			'FROM plugin_intropage_trends' => command_fixture_trend([99.96, 99.97, 99.98]),
		])],
		['Availability (falling)', command_fixture_render('command_availability', [
			'FROM host'                    => command_fixture_summary(['availability' => 93.5]),
			'FROM plugin_intropage_trends' => command_fixture_trend([97.1, 95.2, 93.5]),
		])],
		['Avg Latency', command_fixture_render('command_latency', [
			'FROM host'                    => command_fixture_summary(['latency' => 14.0]),
			'FROM plugin_intropage_trends' => command_fixture_trend([18, 22, 19, 27, 24, 26, 21, 24]),
		])],
		['Avg Latency (healthy)', command_fixture_render('command_latency', [
			'FROM host'                    => command_fixture_summary(['latency' => 4.2]),
			'FROM plugin_intropage_trends' => command_fixture_trend([5, 4, 4.5, 4.2]),
		])],
		['Avg Latency (slow)', command_fixture_render('command_latency', [
			'FROM host'                    => command_fixture_summary(['latency' => 48.0]),
			'FROM plugin_intropage_trends' => command_fixture_trend([30, 41, 48]),
		])],
		['Avg Latency (new)', command_fixture_render('command_latency', [
			'FROM host' => command_fixture_summary(['latency' => 6.0]),
		])],
		['Active Incidents', command_fixture_render('command_incidents', [
			'FROM host' => command_fixture_summary([]),
		])],
		['Monitored Endpoints', command_fixture_render('command_endpoints', [
			'FROM host' => command_fixture_summary([]),
		])],
		['Availability (no data)', command_fixture_render('command_availability', [
			'FROM host' => command_fixture_summary(['availability' => null]),
		])],
		['Site Map', command_fixture_render('command_site_map', $console + [
			'FROM sites' => [
				['id' => 1, 'name' => 'San Francisco', 'latitude' => '37.77', 'longitude' => '-122.42', 'devices' => 40, 'down' => 0, 'recovering' => 0, 'up' => 40],
				['id' => 2, 'name' => 'London', 'latitude' => '51.5', 'longitude' => '-0.12', 'devices' => 30, 'down' => 0, 'recovering' => 1, 'up' => 29],
				['id' => 3, 'name' => 'Singapore', 'latitude' => '1.35', 'longitude' => '103.82', 'devices' => 22, 'down' => 2, 'recovering' => 0, 'up' => 20],
				['id' => 4, 'name' => 'Sydney', 'latitude' => '-33.87', 'longitude' => '151.21', 'devices' => 3, 'down' => 0, 'recovering' => 0, 'up' => 0],
				['id' => 5, 'name' => 'Lab', 'latitude' => '0', 'longitude' => '0', 'devices' => 2, 'down' => 0, 'recovering' => 0, 'up' => 2],
			],
		], 'double')],
		['Site Map (United States)', command_fixture_area('US', fn () => command_fixture_render('command_site_map', $console + [
			'FROM sites' => [
				['id' => 1, 'name' => 'San Francisco', 'latitude' => '37.77', 'longitude' => '-122.42', 'devices' => 40, 'down' => 0, 'recovering' => 0, 'up' => 40],
				['id' => 6, 'name' => 'Chicago', 'latitude' => '41.88', 'longitude' => '-87.63', 'devices' => 12, 'down' => 0, 'recovering' => 1, 'up' => 11],
				['id' => 7, 'name' => 'New York', 'latitude' => '40.71', 'longitude' => '-74.0', 'devices' => 25, 'down' => 1, 'recovering' => 0, 'up' => 24],
				['id' => 2, 'name' => 'London', 'latitude' => '51.5', 'longitude' => '-0.12', 'devices' => 30, 'down' => 0, 'recovering' => 0, 'up' => 30],
			],
		], 'double'))],
		['Top Degraded Devices', command_fixture_render('command_degraded', $console + [
			'FROM host' => [
				['id' => 11, 'description' => 'branch-firewall-03', 'status' => 1, 'disabled' => '', 'availability' => '91.20', 'cur_time' => '0', 'avg_time' => '18'],
				['id' => 12, 'description' => 'core-router-sg', 'status' => 3, 'disabled' => '', 'availability' => '98.40', 'cur_time' => '64', 'avg_time' => '22'],
			],
		], 'double')],
		['Degraded (healthy)', command_fixture_render('command_degraded', ['FROM host' => []])],
		['Data Collectors', command_fixture_render('command_collectors', [
			'FROM poller' => [['id' => 1, 'name' => 'Main Poller', 'status' => 2, 'last_update' => '2026-10-26 09:30:00', 'offline' => 0]],
		])],
		['Data Collectors (offline)', command_fixture_render('command_collectors', [
			'FROM poller' => [
				['id' => 1, 'name' => 'Main Poller', 'status' => 2, 'last_update' => '2026-10-26 09:30:00', 'offline' => 0],
				['id' => 2, 'name' => 'Remote APAC', 'status' => 3, 'last_update' => '2026-10-26 08:55:00', 'offline' => 1],
			],
		])],
	];

	$items = '';

	foreach ($panels as [$name, [$data, $alarm]]) {
		$items .= "\t\t\t" . '<li class="grid_item panel_1_1"><div class="panel_wrapper"><header class="ccCardHeader color_' . $alarm . '"><h2 class="ccTitle">'
			. html_escape($name) . '</h2></header><div class="panel_data ccCardBody">' . $data . "</div></div></li>\n";
	}

	$html = "<!DOCTYPE html>\n<html lang=\"en\">\n<head><meta charset=\"utf-8\"><title>Network Command panels fixture</title></head>\n<body>\n"
		. "\t<main style=\"padding:20px;max-width:1080px;margin:auto\">\n"
		. "\t\t<h1>Intropage · Network Command</h1>\n"
		. "\t\t<ul id=\"panel_container\" class=\"container_col_3\">\n" . $items . "\t\t</ul>\n"
		. "\t</main>\n</body>\n</html>\n";

	$file = __DIR__ . '/../fixtures/Ui/command-panels.html';

	if (getenv('UPDATE_COMMAND_FIXTURE') === '1') {
		file_put_contents($file, $html);
	}

	expect(file_exists($file))->toBeTrue('generate it with UPDATE_COMMAND_FIXTURE=1')
		->and(file_get_contents($file))->toBe($html);

	unset($GLOBALS['__test_query'], $GLOBALS['__test_hooks']);
});
