<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Network Command panels (panellib/command.php). Queries are answered by the
 * bootstrap's scripted database; every panel's stored HTML and alarm colour is
 * read back from the save_panel_result() update it issues.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/thold.php';
require_once __DIR__ . '/../../panellib/command.php';
require_once __DIR__ . '/../../includes/countries.php';

/**
 * Answers queries by the first pattern found in the SQL.
 *
 * @param array<string, mixed> $routes SQL fragment => result (or callable($sql, $params)).
 */
function command_test_routes(array $routes): void {
	$GLOBALS['__test_query'] = function ($kind, $sql, $params) use ($routes) {
		foreach ($routes as $fragment => $result) {
			if (strpos($sql, $fragment) !== false) {
				return is_callable($result) ? $result($sql, $params) : $result;
			}
		}

		return $kind === 'assoc' || $kind === 'row' ? [] : '';
	};
}

/**
 * Returns the [data, alarm] a panel saved, or null when it saved nothing.
 */
function command_test_saved(): ?array {
	foreach (array_reverse($GLOBALS['__test_db_calls']) as $call) {
		if (strpos($call['sql'], 'UPDATE plugin_intropage_panel_data') !== false && strpos($call['sql'], 'SET data = ?') !== false) {
			return ['data' => $call['params'][0], 'alarm' => $call['params'][1], 'user' => $call['params'][2]];
		}
	}

	return null;
}

function command_test_panel(string $height = 'normal'): array {
	return ['id' => 7, 'data' => '', 'alarm' => 'grey', 'height' => $height, 'refresh' => 300];
}

function command_test_summary(array $row): array {
	return array_merge(['total' => 10, 'up' => 9, 'down' => 1, 'recovering' => 0, 'availability' => 99.5, 'latency' => 4.2], $row);
}

beforeEach(function () {
	$GLOBALS['__test_db_calls']        = [];
	$GLOBALS['__test_config']          = [];
	$GLOBALS['__test_user_setting']    = [];
	$GLOBALS['__test_simple_perms']    = true;
	$GLOBALS['__test_enabled_plugins'] = [];
	$GLOBALS['__test_hooks']           = [];
	$GLOBALS['__test_realms']          = [];
	$GLOBALS['config']['is_web']       = false;
	$_SESSION['sess_user_id']          = 5;

	$GLOBALS['__command_base_path'] = $GLOBALS['config']['base_path'];
});

afterEach(function () {
	$GLOBALS['config']['base_path'] = $GLOBALS['__command_base_path'];

	unset($GLOBALS['__test_query'], $GLOBALS['__test_allowed_devices']);
});

it('registers seven panels whose names and callbacks fit the definition columns', function () {
	$panels = register_command();

	expect(array_keys($panels))->toEqualCanonicalizing(command_preset_panels());

	foreach ($panels as $id => $panel) {
		expect(mb_strlen($panel['name']))->toBeLessThanOrEqual(30, $id)
			->and(strlen($panel['update_func']))->toBeLessThanOrEqual(30)
			->and(function_exists($panel['update_func']))->toBeTrue()
			->and($panel['class'])->toBe('command');

		foreach (['details_func', 'trends_func'] as $callback) {
			if ($panel[$callback] !== false) {
				expect(function_exists($panel[$callback]))->toBeTrue("$id $callback");
			}
		}
	}

	expect($panels['command_collectors']['level'])->toBe(PANEL_SYSTEM)
		->and($panels['command_site_map']['width'])->toBe('half-panel');
});

it('summarises only the devices a restricted user may see', function () {
	$GLOBALS['__test_simple_perms']    = false;
	$GLOBALS['__test_allowed_devices'] = [['id' => 3], ['id' => 8]];

	$seen = null;

	command_test_routes(['FROM host' => function ($sql) use (&$seen) {
		$seen = $sql;

		return ['total' => '2', 'up' => '1', 'down' => '1', 'recovering' => '0', 'availability' => '97.5', 'latency' => null];
	}]);

	expect(command_device_summary(5))->toBe(['total' => 2, 'up' => 1, 'down' => 1, 'recovering' => 0, 'availability' => 97.5, 'latency' => null])
		->and($seen)->toContain('AND id IN (3,8)')
		->and($seen)->toContain("deleted = ''")
		->and($seen)->toContain('availability_method != 0');
});

it('does not query devices for a user who may see none', function () {
	$GLOBALS['__test_simple_perms']    = false;
	$GLOBALS['__test_allowed_devices'] = [];

	command_test_routes(['FROM host' => fn () => throw new RuntimeException('queried')]);

	expect(command_device_summary(5)['total'])->toBe(0);
});

it('falls back to the default alarm levels when a setting is malformed', function ($stored, $expected) {
	$GLOBALS['__test_config']['intropage_alert_worst_ping'] = $stored;

	expect(command_alarm_levels('intropage_alert_worst_ping', '20/10'))->toBe($expected);
})->with([
	['50/20', [50.0, 20.0]],
	['', [20.0, 10.0]],
	['0.5/more', [20.0, 10.0]],
	['1/2/3', [20.0, 10.0]],
]);

it('averages a long trend down to the sparkline width, oldest first', function () {
	command_test_routes(['FROM plugin_intropage_trends' => array_map(fn ($v) => ['value' => (string) $v], range(1, 96))]);

	$trend = command_trend('cmd_latency', 5, 3600, 48);

	expect($trend)->toHaveCount(48)
		->and($trend[0])->toBe(1.5)
		->and($trend[47])->toBe(95.5);
});

it('reads a short trend unchanged and skips empty samples', function () {
	command_test_routes(['FROM plugin_intropage_trends' => [['value' => '2'], ['value' => null], ['value' => '4.5']]]);

	expect(command_trend('cmd_avail', 5, 3600))->toBe([2.0, 4.5]);
});

it('formats the change between the first and last samples', function ($values, $expected) {
	expect(command_change($values, 2, '%'))->toBe($expected);
})->with([
	[[99.9, 99.92], '+0.02%'],
	[[99.9, 99.5], '−0.40%'],
	[[50.0, 50.0], '±0.00%'],
	[[50.0], ''],
]);

it('colours availability by the yellow/red levels and shows the change', function ($availability, $alarm) {
	$GLOBALS['__test_config']['intropage_alert_worst_availability'] = '99/95';

	command_test_routes([
		'FROM host'                    => command_test_summary(['availability' => $availability]),
		'FROM plugin_intropage_trends' => [['value' => '99.00'], ['value' => (string) $availability]],
	]);

	command_availability(command_test_panel(), 5);

	$saved = command_test_saved();

	expect($saved['alarm'])->toBe($alarm)
		->and($saved['data'])->toContain(number_format($availability, 2) . '%')
		->and($saved['user'])->toBe(5);
})->with([
	[99.5, 'green'],
	[97.0, 'yellow'],
	[90.0, 'red'],
]);

it('shows a grey availability card when no device has an availability method', function () {
	command_test_routes(['FROM host' => command_test_summary(['availability' => null])]);

	command_availability(command_test_panel(), 5);

	expect(command_test_saved()['alarm'])->toBe('grey');
});

it('draws the latency trend over the dashboard timespan', function () {
	$GLOBALS['__test_config']['intropage_alert_worst_ping'] = '20/10';
	$GLOBALS['__test_user_setting']['intropage_timespan']   = 7200;

	$window = null;

	command_test_routes([
		'FROM host'                    => command_test_summary(['latency' => 12.4]),
		'FROM plugin_intropage_trends' => function ($sql, $params) use (&$window) {
			$window = $params[2];

			return [['value' => '9'], ['value' => '12'], ['value' => '11']];
		},
	]);

	command_latency(command_test_panel(), 5);

	$saved = command_test_saved();

	expect($window)->toBe(7200)
		->and($saved['alarm'])->toBe('yellow')
		->and($saved['data'])->toContain('12 ms')
		->and($saved['data'])->toContain('ccSparkLine--warn')
		->and($saved['data'])->toContain('aria-label="Average latency trend"');
});

it('uses the timespan the dashboard selector passes', function () {
	$window = null;

	command_test_routes([
		'FROM host'                    => command_test_summary([]),
		'FROM plugin_intropage_trends' => function ($sql, $params) use (&$window) {
			$window = $params[2];

			return [];
		},
	]);

	command_latency(command_test_panel(), 5, 3600);

	expect($window)->toBe(3600)
		->and(command_test_saved()['data'])->toContain('ccSpark--empty');
});

it('records one trend sample per user per poller run and shares simple-permission summaries', function () {
	$GLOBALS['__test_simple_perms'] = true;

	$summaries = 0;

	command_test_routes([
		'FROM user_auth' => [['id' => 1], ['id' => 2]],
		'FROM host'      => function () use (&$summaries) {
			$summaries++;

			return command_test_summary(['availability' => 99.1234567, 'latency' => 3.5]);
		},
	]);

	command_collect();
	command_collect();

	$inserts = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'INSERT INTO plugin_intropage_trends') !== false));

	expect($summaries)->toBe(1)
		->and(array_column($inserts, 'params'))->toBe([
			['cmd_avail', 99.12346, 1], ['cmd_latency', 3.5, 1],
			['cmd_avail', 99.12346, 2], ['cmd_latency', 3.5, 2],
		]);
});

it('purges the command trends with the other two-day trends', function () {
	expect(plugin_test_read_source('poller_intropage.php'))->toContain("'cmd_avail', 'cmd_latency'");
});

describe('incidents', function () {
	beforeEach(function () {
		$base = sys_get_temp_dir() . '/intropage-command-thold-' . uniqid();

		mkdir($base . '/plugins/thold/includes', 0777, true);
		file_put_contents($base . '/plugins/thold/includes/functions.php', '<?php
			if (!function_exists("get_allowed_thresholds")) {
				function get_allowed_thresholds($sql_where = "", $order_by = "td.name", $sql_limit = "", &$total_rows = 0, $user_id = 0) {
					if (isset($GLOBALS["__test_threshold_hook"])) {
						return $GLOBALS["__test_threshold_hook"]($sql_where, $total_rows, $user_id);
					}

					$GLOBALS["__test_thresholds"][] = [$sql_where, $order_by, $sql_limit, $user_id];
					$total_rows = strpos($sql_where, "fail_trigger") !== false ? 2 : 5;

					return $GLOBALS["__test_threshold_rows"] ?? [];
				}
			}');

		$GLOBALS['config']['base_path']   = $base;
		$GLOBALS['__test_thresholds']     = [];
		$GLOBALS['__test_threshold_rows'] = [];
	});

	it('chooses the incident source from the setting and Thold availability', function ($setting, $thold, $expected) {
		$GLOBALS['__test_config']['intropage_command_incident_source']  = $setting;
		$GLOBALS['__test_enabled_plugins']['thold']                     = $thold;

		expect(command_incident_source())->toBe($expected);
	})->with([
		['auto', true, ['thold', false]],
		['auto', false, ['hosts', false]],
		['thold', true, ['thold', false]],
		['thold', false, ['hosts', true]],
		['hosts', true, ['hosts', false]],
	]);

	it('counts breached thresholds and treats triggered ones as critical', function () {
		$GLOBALS['__test_config']['intropage_command_incident_source']  = 'thold';
		$GLOBALS['__test_enabled_plugins']['thold']                     = true;

		command_incidents(command_test_panel(), 5);

		$saved = command_test_saved();

		expect($saved['alarm'])->toBe('red')
			->and($saved['data'])->toContain('<span class="cmdKpiValue">5</span>')
			->and($saved['data'])->toContain('2 Critical')
			->and(array_column($GLOBALS['__test_thresholds'], 3))->toBe([5, 5])
			->and($GLOBALS['__test_thresholds'][0][0])->toContain('td.thold_alert != 0 OR td.bl_alert > 0');
	});

	it('counts devices down or recovering when reading from devices', function () {
		$GLOBALS['__test_config']['intropage_command_incident_source'] = 'hosts';

		command_test_routes(['FROM host' => command_test_summary(['down' => 0, 'recovering' => 3])]);

		command_incidents(command_test_panel(), 5);

		$saved = command_test_saved();

		expect($saved['alarm'])->toBe('yellow')
			->and($saved['data'])->toContain('<span class="cmdKpiValue">3</span>')
			->and($saved['data'])->not->toContain('Critical')
			->and($GLOBALS['__test_thresholds'])->toBe([]);
	});

	it('says when a Thold setting had to fall back to devices', function () {
		$GLOBALS['__test_config']['intropage_command_incident_source'] = 'thold';

		command_test_routes(['FROM host' => command_test_summary(['down' => 0, 'recovering' => 0])]);

		command_incidents(command_test_panel(), 5);

		expect(command_test_saved()['alarm'])->toBe('green')
			->and(command_test_saved()['data'])->toContain('Thold is not available');
	});

	it('lists threshold incidents in the detail window with escaped names', function () {
		$GLOBALS['__test_config']['intropage_command_incident_source']  = 'thold';
		$GLOBALS['__test_enabled_plugins']['thold']                     = true;
		$GLOBALS['__test_threshold_rows']                               = [
			['name_cache' => 'Core <b>CPU</b>', 'thold_alert' => 2, 'thold_fail_count' => 3, 'thold_fail_trigger' => 1, 'bl_alert' => 0, 'bl_fail_count' => 0, 'bl_fail_trigger' => 0],
			['name_cache' => 'Edge RTT', 'thold_alert' => 1, 'thold_fail_count' => 0, 'thold_fail_trigger' => 3, 'bl_alert' => 0, 'bl_fail_count' => 0, 'bl_fail_trigger' => 0],
		];

		$panel = command_incidents_detail();

		expect($panel['alarm'])->toBe('red')
			->and($panel['detail'])->toContain('Core &lt;b&gt;CPU&lt;/b&gt;')
			->and($panel['detail'])->toContain('Triggered')
			->and($panel['detail'])->toContain('Breached');
	});
});

it('lists down devices in the incident detail, linked only with console access', function ($console) {
	$GLOBALS['__test_config']['intropage_command_incident_source'] = 'hosts';

	command_test_routes([
		'FROM user_auth_realm' => $console ? [['realm_id' => 8]] : [],
		'status IN (1, 2)'     => [['id' => 4, 'description' => 'edge-01', 'status' => 1]],
	]);

	$panel = command_incidents_detail();

	expect($panel['detail'])->toContain('edge-01')
		->and(str_contains($panel['detail'], 'host.php?action=edit&amp;id=4'))->toBe($console);
})->with(['with console access' => [true], 'without console access' => [false]]);

it('counts monitored devices', function () {
	command_test_routes(['FROM host' => command_test_summary(['total' => 1420, 'up' => 1400, 'down' => 20])]);

	command_endpoints(command_test_panel(), 5);

	expect(command_test_saved()['data'])->toContain('1,420')
		->and(command_test_saved()['data'])->toContain('1,400 up, 20 down');
});

describe('site map', function () {
	it('pins sites by their worst device status and counts sites without coordinates', function () {
		command_test_routes([
			'FROM user_auth_realm' => [['realm_id' => 8]],
			'FROM sites'           => [
				['id' => 1, 'name' => 'San Francisco', 'latitude' => '37.77', 'longitude' => '-122.42', 'devices' => 3, 'down' => 1, 'recovering' => 0, 'up' => 2],
				['id' => 2, 'name' => 'Tokyo', 'latitude' => '35.68', 'longitude' => '139.69', 'devices' => 2, 'down' => 0, 'recovering' => 1, 'up' => 1],
				['id' => 3, 'name' => 'London', 'latitude' => '51.5', 'longitude' => '-0.12', 'devices' => 2, 'down' => 0, 'recovering' => 0, 'up' => 2],
				['id' => 4, 'name' => 'Lab', 'latitude' => '1', 'longitude' => '1', 'devices' => 1, 'down' => 0, 'recovering' => 0, 'up' => 0],
				['id' => 5, 'name' => 'Nowhere', 'latitude' => '0.0000000000', 'longitude' => '0.0000000000', 'devices' => 4, 'down' => 0, 'recovering' => 0, 'up' => 4],
			],
		]);

		command_site_map(command_test_panel('double'), 5);

		$saved = command_test_saved();

		expect($saved['alarm'])->toBe('red')
			->and(substr_count($saved['data'], '<circle'))->toBe(4)
			->and($saved['data'])->toContain('cmdMapPin--down"><title>San Francisco: 3 devices, 1 down, 0 recovering</title><circle cx="-122.42" cy="-37.77"')
			->and($saved['data'])->toContain('cmdMapPin--warn')
			->and($saved['data'])->toContain('cmdMapPin--up')
			->and($saved['data'])->toContain('cmdMapPin--none')
			->and($saved['data'])->toContain('href="/cacti/host.php?site_id=1"')
			->and($saved['data'])->toContain('Sites without coordinates: 1')
			->and($saved['data'])->toContain('<path class="cmdMapLand" d="M');
	});

	it('limits sites to visible devices and escapes site names', function () {
		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [['id' => 9]];

		$seen = '';

		command_test_routes(['FROM sites' => function ($sql) use (&$seen) {
			$seen = $sql;

			return [['id' => 1, 'name' => '<script>x</script>', 'latitude' => '10', 'longitude' => '10', 'devices' => 1, 'down' => 0, 'recovering' => 0, 'up' => 1]];
		}]);

		command_site_map(command_test_panel('double'), 5);

		$data = command_test_saved()['data'];

		expect($seen)->toContain('AND h.id IN (9)')
			->and($data)->not->toContain('<script>')
			->and($data)->toContain('&lt;script&gt;')
			->and($data)->not->toContain('href=');
	});

	it('clamps pins to the visible latitudes', function () {
		expect(command_map_point(-77.8, 166.7))->toBe([166.7, 60.0])
			->and(command_map_point(89.0, 200.0))->toBe([180.0, -84.0]);
	});

	it('draws valid arcs from the hook and drops malformed ones', function () {
		$GLOBALS['__test_hooks']['intropage_site_map_arcs'] = function ($data) {
			expect($data['user_id'])->toBe(5);

			$data['arcs'] = [
				['from' => [37.77, -122.42], 'to' => [51.5, -0.12], 'severity' => 'warn', 'label' => 'SF <-> LON'],
				['from' => [100, 0], 'to' => [0, 0]],
				['from' => ['x', 0], 'to' => [0, 0]],
				['from' => [1, 2]],
				'nonsense',
				['from' => [0, 1], 'to' => [1, 2], 'severity' => '"><script>'],
			];

			return $data;
		};

		command_test_routes(['FROM sites' => [['id' => 1, 'name' => 'A', 'latitude' => '10', 'longitude' => '10', 'devices' => 1, 'down' => 0, 'recovering' => 0, 'up' => 1]]]);

		command_site_map(command_test_panel('double'), 5);

		$data = command_test_saved()['data'];

		expect(substr_count($data, 'class="cmdMapArc'))->toBe(2)
			->and($data)->toContain('cmdMapArc cmdMapArc--warn')
			->and($data)->toContain('<title>SF &lt;-&gt; LON</title>')
			->and($data)->toContain('cmdMapArc cmdMapArc--none')
			->and($data)->not->toContain('<script>');
	});

	it('caps the arcs a hook can add', function () {
		$arcs = array_fill(0, 500, ['from' => [1, 1], 'to' => [2, 2]]);

		expect(command_valid_arcs($arcs))->toHaveCount(200)
			->and(command_valid_arcs('x'))->toBe([]);
	});

	it('says so when no site holds a visible device', function () {
		command_test_routes(['FROM sites' => []]);

		command_site_map(command_test_panel('double'), 5);

		expect(command_test_saved()['data'])->toBe('No sites with visible devices')
			->and(command_test_saved()['alarm'])->toBe('grey');
	});
});

describe('degraded devices', function () {
	it('lists degraded devices worst first and colours by the red levels', function () {
		$GLOBALS['__test_config']['intropage_alert_worst_ping']         = '20/10';
		$GLOBALS['__test_config']['intropage_alert_worst_availability'] = '99/95';

		$seen = null;

		command_test_routes(['FROM host' => function ($sql, $params) use (&$seen) {
			$seen = [$sql, $params];

			return [
				['id' => 1, 'description' => 'slow-gw', 'status' => 3, 'disabled' => '', 'availability' => '98', 'cur_time' => '15', 'avg_time' => '6'],
			];
		}]);

		command_degraded(command_test_panel('double'), 5);

		$saved = command_test_saved();

		expect($saved['alarm'])->toBe('yellow')
			->and($saved['data'])->toContain('slow-gw')
			->and($saved['data'])->toContain('98.00%')
			->and($saved['data'])->toContain('15.0 ms')
			->and($seen[1])->toBe([99.0, 10.0])
			->and($seen[0])->toContain('status IN (1, 2) OR availability < ?');
	});

	it('turns red for a down device and shows no ping time for it', function () {
		command_test_routes(['FROM host' => [['id' => 1, 'description' => 'core', 'status' => 1, 'disabled' => '', 'availability' => '99.5', 'cur_time' => '0', 'avg_time' => '1']]]);

		command_degraded(command_test_panel('double'), 5);

		expect(command_test_saved()['alarm'])->toBe('red')
			->and(command_test_saved()['data'])->toContain('<td class="right">—</td>')
			->and(command_test_saved()['data'])->not->toContain(' ms');
	});

	it('reports a healthy estate', function () {
		command_test_routes(['FROM host' => []]);

		command_degraded(command_test_panel('double'), 5);

		expect(command_test_saved()['alarm'])->toBe('green')
			->and(command_test_saved()['data'])->toContain('All devices are within their alarm levels');
	});
});

it('reports collectors that are down or late', function ($rows, $alarm, $text) {
	$GLOBALS['__test_config']['poller_interval'] = 60;

	$params = null;

	command_test_routes(['FROM poller' => function ($sql, $p) use (&$params, $rows) {
		$params = $p;

		return $rows;
	}]);

	command_collectors(command_test_panel(), 0);

	expect($params)->toBe([180])
		->and(command_test_saved()['alarm'])->toBe($alarm)
		->and(command_test_saved()['data'])->toContain($text);
})->with([
	[[['id' => 1, 'name' => 'Main', 'status' => 2, 'last_update' => 'now', 'offline' => 0]], 'green', 'All collectors online (1)'],
	[[['id' => 1, 'name' => 'Main', 'status' => 2, 'last_update' => 'now', 'offline' => 0], ['id' => 2, 'name' => 'Remote <1>', 'status' => 3, 'last_update' => '2026-12-01 10:00:00', 'offline' => 1]], 'red', 'Remote &lt;1&gt;'],
	[[], 'grey', 'No enabled data collectors'],
	[[['id' => 3, 'name' => 'New', 'status' => 0, 'last_update' => '0000-00-00 00:00:00', 'offline' => 1]], 'red', 'New <span class="cmdMuted">never reported</span>'],
]);

it('summarises each restricted user separately when recording trends', function () {
	$GLOBALS['__test_simple_perms']    = false;
	$GLOBALS['__test_allowed_devices'] = [['id' => 4]];

	$summaries = 0;

	command_test_routes(['FROM host' => function () use (&$summaries) {
		$summaries++;

		return command_test_summary(['latency' => null]);
	}]);

	command_record_trends([['id' => 1], ['id' => 2]]);

	$inserts = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'INSERT INTO plugin_intropage_trends') !== false));

	// a user without an up device records no latency sample
	expect($summaries)->toBe(2)
		->and(array_column($inserts, 'params'))->toBe([['cmd_avail', 99.5, 1], ['cmd_avail', 99.5, 2]]);
});

it('draws the fallback sparkline with the card_sparkline() markup', function () {
	expect(command_sparkline_markup([1.0, 3.0, 2.0], 'Trend <x>', 'warn'))->toBe(
		'<div class="ccSpark"><svg class="ccSparkSvg" viewBox="0 0 100 28" preserveAspectRatio="none" role="img" aria-label="Trend &lt;x&gt;">'
		. '<polygon class="ccSparkArea ccSparkArea--warn" points="0,28 0.00,26.00 50.00,2.00 100.00,14.00 100,28" />'
		. '<polyline class="ccSparkLine ccSparkLine--warn" points="0.00,26.00 50.00,2.00 100.00,14.00" fill="none" vector-effect="non-scaling-stroke" />'
		. '</svg></div>'
	)
		->and(command_sparkline_markup([5.0], 'Trend', 'up'))->toBe('<div class="ccSpark ccSpark--empty" role="img" aria-label="Trend"></div>')
		->and(command_sparkline([5.0], 'Trend', 'up'))->toBe(command_sparkline_markup([5.0], 'Trend', 'up'));
});

it('requires the per-threshold enable flag when Thold has one', function () {
	$GLOBALS['__test_columns'] = ['thold_data.thold_per_enabled' => true];

	expect(command_thold_conditions()['breached'])->toContain("td.thold_per_enabled = 'on'");

	$GLOBALS['__test_columns'] = [];

	expect(command_thold_conditions()['breached'])->not->toContain('thold_per_enabled');
});

it('says there are no incidents in the detail window when nothing is down', function () {
	$GLOBALS['__test_config']['intropage_command_incident_source'] = 'hosts';

	command_test_routes(['status IN (1, 2)' => []]);

	$panel = command_incidents_detail();

	expect($panel['alarm'])->toBe('green')
		->and($panel['detail'])->toBe('No active incidents');
});

it('turns the site map yellow when a site is only recovering', function () {
	command_test_routes(['FROM sites' => [
		['id' => 1, 'name' => 'A', 'latitude' => '10', 'longitude' => '10', 'devices' => 2, 'down' => 0, 'recovering' => 1, 'up' => 1],
	]]);

	command_site_map(command_test_panel('double'), 5);

	expect(command_test_saved()['alarm'])->toBe('yellow');
});

describe('site map area', function () {
	it('ships a country index that matches the outline sprite', function () {
		$countries = intropage_countries();
		$sprite    = (string) file_get_contents(__DIR__ . '/../../images/countries.svg');

		preg_match_all('/<path id="([A-Z]{2})" vector-effect="non-scaling-stroke" d="M/', $sprite, $ids);

		expect(count($countries))->toBeGreaterThan(200)
			->and($ids[1])->toBe(array_keys($countries));

		foreach ($countries as $code => $country) {
			[$west, $south, $east, $north] = $country['view'];

			expect($west < $east && $south < $north)->toBeTrue("$code view")
				->and($west >= $country['bbox'][0] && $east <= $country['bbox'][2])->toBeTrue("$code view inside bbox");
		}
	});

	it('offers the world, the sites and every country by name', function () {
		$areas = intropage_map_areas();

		expect(array_slice($areas, 0, 2, true))->toBe(['world' => 'World', 'sites' => 'Fit to Sites'])
			->and($areas['DE'])->toBe('Germany')
			->and(count($areas))->toBe(count(intropage_countries()) + 2)
			->and(intropage_country_name('ZZ', 'Fallback'))->toBe('Fallback')
			->and(intropage_country_name('QQ', 'Fallback'))->toBe('Fallback');

		// sorted by name, not by code
		$names = array_slice(array_values($areas), 2);
		$order = $names;

		natcasesort($order);

		expect(array_values($order))->toBe($names);
	});

	it('shows the whole world unless a known area is chosen', function () {
		expect(command_map_view('world', [[10.0, 10.0]]))->toBeNull()
			->and(command_map_view('', [[10.0, 10.0]]))->toBeNull()
			->and(command_map_view('XX', [[10.0, 10.0]]))->toBeNull()
			->and(command_map_view('sites', []))->toBeNull();
	});

	it('frames a country in the map shape with its longitude narrowed', function () {
		$view = command_map_view('DE', []);

		[$west, $south, $east, $north] = intropage_countries()['DE']['view'];

		expect($view['focus'])->toBe('DE')
			->and($view['west'])->toBeLessThan($west)
			->and($view['east'])->toBeGreaterThan($east)
			->and($view['south'])->toBeLessThan($south)
			->and($view['north'])->toBeGreaterThan($north)
			->and($view['k'])->toEqualWithDelta(cos(deg2rad(($view['south'] + $view['north']) / 2)), 0.05)
			->and(($view['east'] - $view['west']) * $view['k'] / ($view['north'] - $view['south']))->toEqualWithDelta(2.5, 0.001);
	});

	it('fits the view around the sites', function () {
		$view = command_map_view('sites', [[37.77, -122.42], [40.71, -74.0]]);

		expect($view['focus'])->toBe('')
			->and($view['west'])->toBeLessThan(-122.42)
			->and($view['east'])->toBeGreaterThan(-74.0)
			->and($view['south'])->toBeLessThan(37.77)
			->and($view['north'])->toBeGreaterThan(40.71)
			->and(($view['east'] - $view['west']) * $view['k'] / ($view['north'] - $view['south']))->toEqualWithDelta(2.5, 0.001);

		// a single site still gets a few degrees around it
		$one = command_map_view('sites', [[52.37, 4.9]]);

		expect($one['north'] - $one['south'])->toBeGreaterThan(1.9);
	});

	it('draws a chosen country with its neighbours and counts the sites outside it', function () {
		$GLOBALS['__test_config']['intropage_site_map_area'] = 'US';

		command_test_routes(['FROM sites' => [
			['id' => 1, 'name' => 'San Francisco', 'latitude' => '37.77', 'longitude' => '-122.42', 'devices' => 2, 'down' => 0, 'recovering' => 0, 'up' => 2],
			['id' => 2, 'name' => 'New York', 'latitude' => '40.71', 'longitude' => '-74.0', 'devices' => 2, 'down' => 1, 'recovering' => 0, 'up' => 1],
			['id' => 3, 'name' => 'London', 'latitude' => '51.5', 'longitude' => '-0.12', 'devices' => 2, 'down' => 0, 'recovering' => 1, 'up' => 1],
		]]);

		command_site_map(command_test_panel('double'), 5);

		$saved = command_test_saved();
		$data  = $saved['data'];

		expect($data)->toContain('<use class="cmdMapLand cmdMapLand--country cmdMapLand--focus" href="/cacti/plugins/intropage/images/countries.svg#US" />')
			->and($data)->toContain('countries.svg#CA"')
			->and($data)->toContain('countries.svg#MX"')
			->and($data)->not->toContain('countries.svg#DE"')
			->and($data)->not->toContain('<path class="cmdMapLand"')
			->and($data)->not->toContain('viewBox="-180 -84 360 144"')
			->and(substr_count($data, '<circle'))->toBe(2)
			->and($data)->not->toContain('London')
			->and($data)->toContain('Sites outside this map: 1')
			// the alarm follows the sites on the map
			->and($saved['alarm'])->toBe('red');

		// pins keep their world-map size: r = 2.6 x view width / 360
		preg_match('/viewBox="(\S+) (\S+) (\S+) (\S+)"/', $data, $box);
		preg_match('/ r="([\d.]+)"/', $data, $radius);

		expect((float) $radius[1])->toEqualWithDelta(2.6 * (float) $box[3] / 360, 0.001);
	});

	it('still shows the map when every site is outside the chosen country', function () {
		$GLOBALS['__test_config']['intropage_site_map_area'] = 'JP';

		command_test_routes(['FROM sites' => [
			['id' => 3, 'name' => 'London', 'latitude' => '51.5', 'longitude' => '-0.12', 'devices' => 2, 'down' => 0, 'recovering' => 0, 'up' => 2],
		]]);

		command_site_map(command_test_panel('double'), 5);

		$saved = command_test_saved();

		expect($saved['data'])->toContain('countries.svg#JP"')
			->and($saved['data'])->toContain('Sites outside this map: 1')
			->and($saved['alarm'])->toBe('grey');
	});

	it('projects hook arcs into a zoomed view', function () {
		$GLOBALS['__test_config']['intropage_site_map_area'] = 'sites';
		$GLOBALS['__test_hooks']['intropage_site_map_arcs']  = function ($data) {
			$data['arcs'] = [['from' => [37.77, -122.42], 'to' => [40.71, -74.0], 'severity' => 'up']];

			return $data;
		};

		command_test_routes(['FROM sites' => [
			['id' => 1, 'name' => 'San Francisco', 'latitude' => '37.77', 'longitude' => '-122.42', 'devices' => 1, 'down' => 0, 'recovering' => 0, 'up' => 1],
			['id' => 2, 'name' => 'New York', 'latitude' => '40.71', 'longitude' => '-74.0', 'devices' => 1, 'down' => 0, 'recovering' => 0, 'up' => 1],
		]]);

		command_site_map(command_test_panel('double'), 5);

		$view = command_map_view('sites', [[37.77, -122.42], [40.71, -74.0]]);
		$x    = number_format(-122.42 * $view['k'], 3, '.', '');

		expect(command_test_saved()['data'])->toContain('<path class="cmdMapArc cmdMapArc--up" vector-effect="non-scaling-stroke" d="M' . $x . ' -37.770 Q');
	});
});
