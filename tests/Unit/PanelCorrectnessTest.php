<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Panel values and alarms: Host Alerts colours by its most severe row and
 * lists the most severe rows first, device names are cut by character,
 * the Devices detail counts all devices, the Busiest traffic and interface
 * error averages cover the listed devices and add in to out, the Syslog,
 * Boost and Poller panels report the alarm and average they describe.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/alert.php';
require_once __DIR__ . '/../../panellib/top5.php';
require_once __DIR__ . '/../../panellib/graphs.php';
require_once __DIR__ . '/../../panellib/busiest.php';
require_once __DIR__ . '/../../panellib/syslog.php';
require_once __DIR__ . '/../../panellib/system.php';
require_once __DIR__ . '/../../panellib/poller.php';

/**
 * Returns the data and alarm save_panel_result() stored for the panel.
 *
 * @return array{0: string, 1: string} The stored data and alarm.
 */
function correctness_saved(): array {
	$saves = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => $call['fn'] === 'db_execute_prepared'
		&& str_contains($call['sql'], 'UPDATE plugin_intropage_panel_data')));

	return [(string) ($saves[0]['params'][0] ?? ''), (string) ($saves[0]['params'][1] ?? '')];
}

/**
 * Returns a scripted query handler that records every query and answers
 * the console realm lookup and the given SQL fragments.
 *
 * @param bool  $console Whether the user has console access.
 * @param array $answers SQL fragment => result, first match wins.
 *
 * @return callable The handler for $GLOBALS['__test_query'].
 */
function correctness_query(bool $console, array $answers): callable {
	return function ($kind, $sql, $params) use ($console, $answers) {
		$GLOBALS['__test_sql'][] = ['kind' => $kind, 'sql' => $sql, 'params' => $params];

		if (str_contains($sql, 'FROM user_auth_realm')) {
			return $console ? [['realm_id' => 8]] : [];
		}

		foreach ($answers as $fragment => $result) {
			if (str_contains($sql, $fragment)) {
				return $result;
			}
		}

		return $kind === 'assoc' || $kind === 'row' ? [] : '0';
	};
}

/**
 * Returns the average query the panel ran: the one without an ORDER BY.
 *
 * @param string $needle A fragment the average query contains.
 *
 * @return string The query.
 */
function busiest_average_sql(string $needle): string {
	foreach ($GLOBALS['__test_sql'] as $call) {
		if (str_contains($call['sql'], $needle) && !str_contains($call['sql'], 'ORDER BY')) {
			return $call['sql'];
		}
	}

	return '';
}

beforeEach(function () {
	$GLOBALS['__test_db_calls']     = [];
	$GLOBALS['__test_sql']          = [];
	$GLOBALS['__test_config']       = [];
	$GLOBALS['__test_simple_perms'] = true;
	$GLOBALS['config']['is_web']    = false;
});

afterEach(function () {
	unset(
		$GLOBALS['__test_query'],
		$GLOBALS['__test_sql'],
		$GLOBALS['__test_simple_perms'],
		$GLOBALS['__test_allowed_devices'],
		$GLOBALS['__test_enabled_plugins'],
		$_SESSION['sess_user_id']
	);

	$GLOBALS['__test_config'] = [];
});

describe('alert_worse_color', function () {
	it('keeps the more severe colour', function (string $current, string $color, string $expected) {
		expect(alert_worse_color($current, $color))->toBe($expected);
	})->with([
		['grey', 'red', 'red'],
		['grey', 'yellow', 'yellow'],
		['red', 'green', 'red'],
		['yellow', 'grey', 'yellow'],
		['green', 'unknown', 'green'],
	]);
});

describe('Host Alerts', function () {
	$name = str_repeat('é', 40);

	$answers = [
		"'Down' AS state"       => [['id' => 1, 'description' => $name, 'chdate' => '2026-12-12 10:00:00', 'secs' => time(), 'state' => 'Down']],
		"'Falling' AS state"    => [['id' => 3, 'description' => 'falling host', 'chdate' => '2026-12-12 09:30:00', 'secs' => time(), 'state' => 'Falling']],
		"'Recovering' AS state" => [['id' => 4, 'description' => 'recovering host', 'chdate' => '2026-12-12 09:20:00', 'secs' => time(), 'state' => 'Recovering']],
		"'Up' AS state"         => [['id' => 2, 'description' => 'up host', 'chdate' => '2026-12-12 09:00:00', 'secs' => time(), 'state' => 'Up']],
	];

	it('turns red for a down host and lists it first', function (bool $console) use ($answers, $name) {
		$GLOBALS['__test_query'] = correctness_query($console, $answers);

		alert_host(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 5);

		[$data, $alarm] = correctness_saved();

		expect($alarm)->toBe('red')
			->and(strpos($data, '>Down<'))->toBeLessThan(strpos($data, 'falling host'))
			->and(strpos($data, 'falling host'))->toBeLessThan(strpos($data, 'recovering host'))
			->and(strpos($data, 'recovering host'))->toBeLessThan(strpos($data, 'up host'))
			->and($data)->toContain(str_repeat('é', 37) . '<')
			->and($data)->not->toContain(str_repeat('é', 38));
	})->with(['console' => [true], 'no console' => [false]]);

	it('turns yellow for a falling host without down hosts', function () use ($answers) {
		$GLOBALS['__test_query'] = correctness_query(false, [
			"'Falling' AS state" => $answers["'Falling' AS state"],
			"'Up' AS state"      => $answers["'Up' AS state"],
		]);

		alert_host(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 5);

		expect(correctness_saved()[1])->toBe('yellow');
	});

	it('turns red for a down host in the detail view', function (bool $console) use ($answers) {
		$GLOBALS['__test_query'] = correctness_query($console, [
			"'Down' AS state" => $answers["'Down' AS state"],
		]);

		$_SESSION['sess_user_id'] = 5;

		$panel = alert_host_detail();

		expect($panel['alarm'])->toBe('red')
			->and($panel['detail'])->toContain(str_repeat('é', 37) . '<');
	})->with(['console' => [true], 'no console' => [false]]);
});

describe('Top5 device names', function () {
	it('cuts a multibyte device name by character', function (string $fn, bool $console) {
		$GLOBALS['__test_config'] = [
			'intropage_alert_worst_ping'          => '1000/500',
			'intropage_alert_worst_availability'  => '99/95',
			'intropage_alert_worst_polling_time'  => '100/50',
			'intropage_alert_worst_polling_ratio' => '0.5/0.1',
		];

		$GLOBALS['__test_query'] = correctness_query($console, [
			'FROM host' => [[
				'id' => 1, 'description' => str_repeat('é', 40), 'avg_time' => 1, 'cur_time' => 1, 'availability' => 100,
				'polling_time' => 1, 'failed_polls' => 0, 'total_polls' => 10, 'ratio' => 0,
			]],
		]);

		$fn(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 5);

		expect(correctness_saved()[0])->toContain(str_repeat('é', 37) . '<')
			->and(correctness_saved()[0])->not->toContain(str_repeat('é', 38));
	})->with(['top5_ping', 'top5_availability', 'top5_polltime', 'top5_pollratio'])
		->with(['console' => [true], 'no console' => [false]]);
});

describe('Devices detail', function () {
	beforeEach(function () {
		$_SESSION['sess_user_id'] = 5;
	});

	it('counts all devices without a condition for a simple-permission user', function () {
		$GLOBALS['__test_query'] = correctness_query(false, ['SELECT COUNT(id) FROM host WHERE 1 = 1' => '12']);

		$panel = graph_host_detail();

		expect($panel['detail'])->toContain('<td class="right">12</td>')
			->and(array_column($GLOBALS['__test_sql'], 'sql'))->toContain('SELECT COUNT(id) FROM host WHERE 1 = 1 ');
	});

	it('counts the allowed devices for a restricted user', function () {
		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [['id' => 3], ['id' => 7]];
		$GLOBALS['__test_query']           = correctness_query(false, []);

		graph_host_detail();

		expect(array_column($GLOBALS['__test_sql'], 'sql'))->toContain('SELECT COUNT(id) FROM host WHERE 1 = 1 AND id IN (3,7)');
	});

	it('reads nothing for a restricted user without devices', function () {
		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [];
		$GLOBALS['__test_query']           = correctness_query(false, []);

		$panel = graph_host_detail();

		expect($panel['alarm'])->toBe('grey')
			->and($panel['detail'])->toBe('You don\'t have permissions to any hosts')
			->and($GLOBALS['__test_sql'])->toBe([]);
	});
});

describe('Busiest averages', function () {
	beforeEach(function () {
		$GLOBALS['__test_config']          = ['dsstats_enable' => 'on'];
		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [['id' => 3], ['id' => 7]];
		$_SESSION['sess_user_id']          = 5;
	});

	it('averages in plus out traffic over the listed devices', function (string $fn, bool $detail) {
		$GLOBALS['__test_query'] = correctness_query(false, ["WHERE hash='6632e1e0b58a565c135d7ff90440c335'" => ['id' => 9, 'name' => 'Traffic']]);

		$detail ? $fn() : $fn(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 5);

		$sql = busiest_average_sql("rrd_name = 'traffic_out'");

		expect($sql)->toContain("average + (SELECT average FROM data_source_stats_hourly WHERE local_data_id = ldid AND rrd_name='traffic_in' )")
			->and($sql)->toContain("WHERE h.disabled != 'on'")
			->and($sql)->toContain('AND dl.host_id IN (3,7)');
	})->with([
		'panel'  => ['busiest_traffic', false],
		'detail' => ['busiest_traffic_detail', true],
	]);

	it('averages in plus out over the data sources that have both', function () {
		$GLOBALS['__test_query'] = correctness_query(false, ["rrd_name = 'traffic_out'" => [['ldid' => 1, 'xvalue' => '30'], ['ldid' => 2, 'xvalue' => null], ['ldid' => 3, 'xvalue' => '10']]]);

		expect(busiest_traffic_average(9, ''))->toBe(20.0);

		$GLOBALS['__test_query'] = correctness_query(false, ["rrd_name = 'traffic_out'" => [['ldid' => 2, 'xvalue' => null]]]);

		expect(busiest_traffic_average(9, ''))->toBe(0.0);

		$GLOBALS['__test_query'] = correctness_query(false, []);

		expect(busiest_traffic_average(9, ''))->toBe(0.0);
	});

	it('averages interface errors over the listed devices', function (string $fn, bool $detail) {
		$GLOBALS['__test_query'] = correctness_query(false, ['WHERE hash=' => ['id' => 9, 'name' => 'Errors']]);

		$panel = $detail ? $fn() : $fn(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 5);

		$sql = busiest_average_sql('dsh.average IS NOT NULL');

		expect($sql)->toContain("WHERE h.disabled != 'on'")
			->and($sql)->toContain('AND dl.host_id IN (3,7)');

		if ($detail) {
			expect($panel['name'])->toBe('Busiest Interface error');
		}
	})->with([
		'panel'  => ['busiest_interface_error', false],
		'detail' => ['busiest_interface_error_detail', true],
	]);
});

it('turns the Syslog panel yellow when alerts were raised', function () {
	$GLOBALS['__test_enabled_plugins'] = ['syslog' => true];
	$GLOBALS['__test_query']           = correctness_query(false, [
		'FROM plugin_intropage_trends' => [
			['date' => '2026-12-12 10:00:00', 'syslog_total' => 10, 'syslog_incoming' => 2, 'syslog_alert' => 0],
			['date' => '2026-12-12 10:05:00', 'syslog_total' => 15, 'syslog_incoming' => 3, 'syslog_alert' => 1],
		],
	]);

	plugin_syslog(['id' => 1, 'name' => 'Syslog', 'refresh' => 300, 'refresh_interval' => 300, 'data' => '', 'alarm' => 'green'], 1, 3600);

	expect(correctness_saved()[1])->toBe('yellow');
});

describe('Boost', function () {
	beforeEach(function () {
		foreach (['boost_rrd_update_enable', 'boost_poller_status', 'stats_boost'] as $option) {
			$GLOBALS['__test_config'][$option] = '';
		}

		$GLOBALS['__test_config']['boost_rrd_update_max_records'] = '100';
		$GLOBALS['__test_config']['boost_parallel']               = '1';
		$GLOBALS['__test_config']['boost_next_run_time']          = (string) mktime(10, 20, 30, 12, 12, 2026);
	});

	it('colours the pending records against the threshold', function (int $rows, string $alarm) {
		$GLOBALS['__test_query'] = correctness_query(false, [
			'INFORMATION_SCHEMA.TABLES' => [[
				'TABLE_NAME' => 'poller_output_boost', 'TABLE_ROWS' => $rows, 'DATA_LENGTH' => 0,
				'INDEX_LENGTH' => 0, 'ENGINE' => 'InnoDB', 'MAX_DATA_LENGTH' => 0,
			]],
		]);

		boost(['id' => 1, 'data' => '', 'alarm' => 'green'], 1);

		[$data, $saved] = correctness_saved();

		expect($saved)->toBe($alarm)
			->and($data)->toContain('Approximate Next Start Time: 2026-12-12 10:20:30');
	})->with([
		'over 95%'    => [96, 'red'],
		'over 90%'    => [92, 'yellow'],
		'under 90%'   => [50, 'green'],
	]);
});

it('draws the 24 hour poller average as an average', function () {
	$GLOBALS['__test_config'] = ['poller_interval' => 300];
	$GLOBALS['__test_query']  = correctness_query(false, [
		'FROM poller AS p'          => [['id' => 1]],
		'INTERVAL 24 HOUR'          => '12.3456',
		'FROM plugin_intropage_trends' => [['date' => '2026-12-12 10:00:00', 'value' => 10]],
	]);

	poller_stat(['id' => 1, 'height' => 'normal', 'refresh' => 300, 'refresh_interval' => 300, 'data' => '', 'alarm' => 'green'], 1, 3600);

	$average = array_values(array_filter($GLOBALS['__test_sql'], fn ($call) => str_contains($call['sql'], 'INTERVAL 24 HOUR')));

	expect($average[0]['sql'])->toContain("SELECT AVG(SUBSTRING_INDEX(value, ':', -1)) AS value")
		->and(correctness_saved()[0])->toContain('12.35');
});
