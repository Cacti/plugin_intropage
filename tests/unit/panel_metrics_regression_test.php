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

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/poller.php';
require_once __DIR__ . '/../../panellib/system.php';
require_once __DIR__ . '/../../panellib/top5.php';

beforeEach(function () {
	$GLOBALS['__test_db_calls']     = [];
	$GLOBALS['__test_config']       = [];
	$GLOBALS['__test_simple_perms'] = true;
	$GLOBALS['config']['is_web']    = false;
	$_SESSION['sess_user_id']       = 5;
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__test_simple_perms'], $_SESSION['sess_user_id']);
	$GLOBALS['__test_config'] = [];
});

/**
 * Return the rendered HTML and alarm for a panel or its detail window.
 *
 * @param string $function The panel callback.
 *
 * @return array{string, string} HTML and alarm.
 */
function intropage_metric_result(string $function): array {
	if (str_ends_with($function, '_detail')) {
		$panel = $function();

		return [$panel['detail'], $panel['alarm']];
	}

	$function(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 5);

	foreach ($GLOBALS['__test_db_calls'] as $call) {
		if (str_contains($call['sql'], 'UPDATE plugin_intropage_panel_data')) {
			return [$call['params'][0], $call['params'][1]];
		}
	}

	throw new RuntimeException("No result stored for $function");
}

it('uses the default polling interval only when the configured interval is invalid', function (string $function, string $interval, string $color) {
	$GLOBALS['__test_config']['poller_interval'] = $interval;
	$GLOBALS['__test_query'] = static function ($kind, $sql) {
		if (str_contains($sql, 'FROM user_auth_realm')) {
			return [['realm_id' => 8]];
		}

		if (str_contains($sql, 'FROM poller p')) {
			return [['id' => 1, 'name' => 'Main', 'status' => 2, 'total_time' => 240, 'avg_time' => 100, 'max_time' => 260]];
		}

		if (str_contains($sql, "name='poller'")) {
			return [['date' => '10:30', 'xvalue' => '240']];
		}

		return $kind === 'cell' ? '' : [];
	};

	[$html] = intropage_metric_result($function);

	expect($html)->toContain('240')->toContain('color_' . $color);
})->with(['poller_info', 'poller_info_detail', 'extrem', 'extrem_detail'])->with([
	'zero'     => ['0', 'yellow'],
	'negative' => ['-1', 'yellow'],
	'empty'    => ['', 'yellow'],
	'custom'   => ['60', 'red'],
]);

it('uses the configured default levels for malformed Top 5 settings', function (string $function, string $levels) {
	$GLOBALS['__test_config'] = [
		'intropage_alert_worst_ping'         => $levels,
		'intropage_alert_worst_availability' => $levels,
		'intropage_alert_worst_polling_time' => $levels,
	];

	$GLOBALS['__test_query'] = static fn ($kind, $sql) => str_contains($sql, 'FROM host')
		? [['id' => 3, 'description' => 'Edge', 'avg_time' => 12, 'cur_time' => 15, 'polling_time' => 15, 'availability' => 97]]
		: ($kind === 'cell' ? '' : []);

	[$html, $alarm] = intropage_metric_result($function);

	expect($alarm)->toBe('yellow')->and($html)->toContain('color_yellow');
})->with([
	'top5_ping', 'top5_ping_detail', 'top5_availability', 'top5_availability_detail', 'top5_polltime', 'top5_polltime_detail',
])->with(['missing separator' => ['100'], 'invalid level' => ['bad/100']]);

it('skips interfaces with nonpositive speeds and keeps valid utilization in both views', function () {
	// PanelLeftoversTest installs a fixed speed stub. Load Cacti's own lookup in a fresh process.
	$script = <<<'PHP'
require 'tests/bootstrap-unit.php';
require 'includes/functions.php';
require 'panellib/busiest.php';

$_SESSION['sess_user_id'] = 5;
$GLOBALS['__test_config'] = ['dsstats_enable' => 'on'];
$GLOBALS['__test_query'] = static function ($kind, $sql, $params) {
	if (str_contains($sql, 'FROM data_template') && !str_contains($sql, 'data_template_data')) {
		return ['id' => 9, 'name' => 'Traffic'];
	}

	if (str_contains($sql, 'FROM data_source_stats_hourly_cache')) {
		$sample = ['host_id' => 1, 'snmp_query_id' => 1, 'rrd_name' => 'traffic_in', 'value' => 750];

		return [
			['local_data_id' => 1, 'snmp_index' => 1] + $sample,
			['local_data_id' => 2, 'snmp_index' => 2] + $sample,
			['local_data_id' => 3, 'snmp_index' => 3] + $sample,
		];
	}

	if (str_contains($sql, 'FROM host_snmp_cache')) {
		return str_contains($sql, 'ifHighSpeed') ? '' : [1 => '0.0', 2 => '-8000', 3 => '8000'][$params[2]];
	}

	if (str_contains($sql, 'FROM graph_templates_item')) {
		return ['graph_id' => $params[0], 'name_cache' => 'Port ' . $params[0]];
	}

	return $kind === 'cell' ? '' : [];
};

busiest_interface_util(['id' => 1, 'height' => 'normal'], 5);
foreach ($GLOBALS['__test_db_calls'] as $call) {
	if (str_contains($call['sql'], 'UPDATE plugin_intropage_panel_data')) {
		$html = $call['params'][0];
	}
}
print json_encode([$html, busiest_interface_util_detail()['detail']], JSON_THROW_ON_ERROR);
PHP;

	$process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
	$output  = stream_get_contents($pipes[1]);
	$error   = stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);

	expect($error)->toBe('')->and(proc_close($process))->toBe(0);

	$views = json_decode($output, true, 8, JSON_THROW_ON_ERROR);
	expect($views)->toHaveCount(2);

	foreach ($views as $html) {
		expect($html)->toContain('Port 3')->toContain('>75<')->not->toContain('Port 1', 'Port 2');
	}
});
