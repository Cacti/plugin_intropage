<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Webseer and Servcheck report every enabled check, Servcheck counts only
 * checks that ran and failed as errors and looks up its columns in the
 * current database, the Extreme polling detail shows all rows, Poller
 * Information counts every poller, Host Alerts closes its table once, the
 * log links point at Cacti's log viewer, the poll ratio levels are usable,
 * and Busiest Interface Utilization reads each interface speed once.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/misc.php';
require_once __DIR__ . '/../../panellib/system.php';
require_once __DIR__ . '/../../panellib/poller.php';
require_once __DIR__ . '/../../panellib/alert.php';
require_once __DIR__ . '/../../panellib/analyze.php';
require_once __DIR__ . '/../support/date_constants.php';
require_once __DIR__ . '/../../panellib/top5.php';
require_once __DIR__ . '/../../panellib/busiest.php';

foreach (['GD_Y_MO_D' => 4, 'GDC_SLASH' => 1] as $leftover_constant => $leftover_value) {
	if (!defined($leftover_constant)) {
		define($leftover_constant, $leftover_value);
	}
}

// The speed lookup is stubbed only when Cacti's own has not been loaded;
// the tests that count lookups are skipped otherwise
if (!function_exists('api_data_source_get_interface_speed')) {
	define('LEFTOVERS_SPEED_STUB', true);

	function api_data_source_get_interface_speed($data_local) {
		$GLOBALS['__test_speed_calls'][] = $data_local['local_data_id'];

		return $data_local['ifSpeed'] ?? 8000;
	}
}

/**
 * Returns a scripted query handler that records every query and answers
 * the given SQL fragments, first match wins.
 *
 * @param array $answers SQL fragment => result.
 *
 * @return callable The handler for $GLOBALS['__test_query'].
 */
function leftovers_query(array $answers): callable {
	return function ($kind, $sql, $params) use ($answers) {
		$GLOBALS['__test_sql'][] = $sql;

		foreach ($answers as $fragment => $result) {
			if (str_contains($sql, $fragment)) {
				return $result;
			}
		}

		return $kind === 'assoc' || $kind === 'row' ? [] : '0';
	};
}

/**
 * Returns the data and alarm save_panel_result() stored for the panel.
 *
 * @return array{0: string, 1: string} The stored data and alarm.
 */
function leftovers_saved(): array {
	$saves = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => $call['fn'] === 'db_execute_prepared'
		&& str_contains($call['sql'], 'UPDATE plugin_intropage_panel_data')));

	return [(string) ($saves[0]['params'][0] ?? ''), (string) ($saves[0]['params'][1] ?? '')];
}

/**
 * Returns the recorded queries that contain a fragment.
 *
 * @param string $fragment The SQL fragment.
 *
 * @return array<int, string> The matching queries.
 */
function leftovers_sql(string $fragment): array {
	return array_values(array_filter($GLOBALS['__test_sql'], fn ($sql) => str_contains($sql, $fragment)));
}

beforeEach(function () {
	$this->saved_globals = [
		'simple_perms' => $GLOBALS['__test_simple_perms'] ?? null,
		'is_web'       => $GLOBALS['config']['is_web'] ?? null,
		'url_path'     => $GLOBALS['config']['url_path'] ?? null,
		'base_path'    => $GLOBALS['config']['base_path'] ?? null,
	];

	$GLOBALS['__test_db_calls']     = [];
	$GLOBALS['__test_sql']          = [];
	$GLOBALS['__test_config']       = [];
	$GLOBALS['__test_simple_perms'] = true;
	$GLOBALS['config']['is_web']    = false;
	$_SESSION['sess_user_id']       = 5;
});

afterEach(function () {
	unset(
		$GLOBALS['__test_query'],
		$GLOBALS['__test_sql'],
		$GLOBALS['__test_enabled_plugins'],
		$GLOBALS['__test_speed_calls'],
		$GLOBALS['__test_db_calls'],
		$_SESSION['sess_user_id']
	);

	$GLOBALS['__test_config']        = [];
	$GLOBALS['__test_simple_perms']  = $this->saved_globals['simple_perms'];
	$GLOBALS['config']['is_web']     = $this->saved_globals['is_web'];
	$GLOBALS['config']['url_path']   = $this->saved_globals['url_path'];
	$GLOBALS['config']['base_path']  = $this->saved_globals['base_path'];
});

describe('Webseer', function () {
	$log = [['lastcheck' => '2026-12-12 10:00:00', 'result' => 1, 'http_code' => 200, 'error' => '', 'url' => 'https://a.example', 'secs' => time()]];

	it('lists the log of every enabled URL', function () use ($log) {
		$GLOBALS['__test_enabled_plugins'] = ['webseer' => true];
		$GLOBALS['__test_query']           = leftovers_query(['FROM plugin_webseer_urls_log' => $log]);

		webseer(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 5);

		$sql = leftovers_sql('FROM plugin_webseer_urls_log')[0];

		expect($sql)->toContain("WHERE pwu.enabled = 'on'")
			->and($sql)->not->toContain('pwu.id = 1')
			->and(leftovers_saved()[0])->toContain('<tr><td class="rpad">2026-12-12 10:00:00</td>');
	});

	it('lists the log of every enabled URL in the detail view', function () use ($log) {
		$GLOBALS['__test_enabled_plugins'] = ['webseer' => true];
		$GLOBALS['__test_query']           = leftovers_query(['FROM plugin_webseer_urls_log' => $log]);

		$panel = webseer_detail();

		expect(leftovers_sql('FROM plugin_webseer_urls_log')[0])->toContain("WHERE pwu.enabled = 'on'")
			->and($panel['detail'])->toContain('https://a.example');
	});

	it('reports Webseer as missing in the detail view without reading its tables', function () {
		$GLOBALS['__test_query'] = leftovers_query([]);

		$panel = webseer_detail();

		expect($panel['alarm'])->toBe('yellow')
			->and($GLOBALS['__test_sql'])->toBe([]);
	});
});

describe('Servcheck', function () {
	it('counts the enabled tests that ran, and only failures as errors', function () {
		$GLOBALS['__test_enabled_plugins'] = ['servcheck' => true];
		$GLOBALS['__test_query']           = leftovers_query([
			'FROM plugin_servcheck_test AS pst' => [['id' => 1, 'result' => 'ok'], ['id' => 2, 'result' => 'error'], ['id' => 3, 'result' => null]],
			'FROM plugin_servcheck_log AS psl'  => [['lastcheck' => '2026-12-12 10:00:00', 'result' => 'ok', 'error' => '', 'name' => 't1', 'type' => 'web_http', 'secs' => time()]],
		]);

		servcheck(['id' => 1, 'height' => 'double', 'data' => '', 'alarm' => 'grey'], 5);

		[$data, $alarm] = leftovers_saved();

		expect(leftovers_sql('FROM plugin_servcheck_test AS pst')[0])->toContain("WHERE pst.enabled = 'on'")
			->and($data)->toContain('Status (ok/error): 1 / 1')
			->and($data)->toContain('<tr><td class="rpad">2026-12-12 10:00:00</td>')
			->and($alarm)->toBe('red');

		foreach (leftovers_sql('information_schema.columns') as $sql) {
			expect($sql)->toContain('TABLE_SCHEMA = DATABASE()');
		}

		expect(leftovers_sql('information_schema.columns'))->toHaveCount(2);
	});

	it('looks up its columns in the current database in the detail view', function () {
		$GLOBALS['__test_enabled_plugins'] = ['servcheck' => true];
		$GLOBALS['__test_query']           = leftovers_query([]);

		servcheck_detail();

		expect(leftovers_sql('information_schema.columns'))->toHaveCount(2);

		foreach (leftovers_sql('information_schema.columns') as $sql) {
			expect($sql)->toContain('TABLE_SCHEMA = DATABASE()');
		}
	});

	it('reports Servcheck as missing in the detail view without reading its tables', function () {
		$GLOBALS['__test_query'] = leftovers_query([]);

		$panel = servcheck_detail();

		expect($panel['alarm'])->toBe('yellow')
			->and($GLOBALS['__test_sql'])->toBe([]);
	});
});

it('shows every row of the longest Extreme polling column', function () {
	$GLOBALS['__test_config'] = ['poller_interval' => 300];
	$GLOBALS['__test_query']  = leftovers_query([
		"name='poller'" => [
			['date' => '10:00', 'xvalue' => 5], ['date' => '10:05', 'xvalue' => 4], ['date' => '10:10', 'xvalue' => 3],
		],
		"name='host_down'" => [['date' => '11:00', 'value' => 1]],
	]);

	$panel = extrem_detail();

	expect(substr_count($panel['detail'], '<tr>'))->toBe(3)
		->and($panel['detail'])->toContain('10:10 3s')
		->and($panel['detail'])->toContain('<td class="left">N/A</td>');
});

describe('Poller Information', function () {
	beforeEach(function () {
		$GLOBALS['__test_config'] = ['poller_interval' => 300];

		$pollers = [];

		for ($id = 1; $id <= 7; $id++) {
			$pollers[] = ['id' => $id, 'name' => "poller $id", 'status' => $id == 7 ? 3 : 2, 'last_update' => '', 'total_time' => 10, 'avg_time' => 9, 'max_time' => 12];
		}

		$GLOBALS['__test_query'] = leftovers_query(['FROM poller p' => $pollers]);
	});

	it('counts every poller and lists the first lines', function () {
		poller_info(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 5);

		[$data, $alarm] = leftovers_saved();

		expect(leftovers_sql('FROM poller p')[0])->not->toContain('LIMIT')
			->and($data)->toContain('<span class="txt_huge">6</span> (ok) / <span class="txt_huge">7</span> (all)')
			->and(substr_count($data, '<td class="left">poller '))->toBe(5)
			->and($alarm)->toBe('red');
	});

	it('shows the totals and a closed table in the detail view', function () {
		$panel = poller_info_detail();

		expect($panel['detail'])->toStartWith('<span class="txt_huge">6</span> (ok) / <span class="txt_huge">7</span> (all)')
			->and($panel['detail'])->toContain('<th class="left">ID</th>')
			->and(substr_count($panel['detail'], '<tr><td class="left">'))->toBe(7)
			->and($panel['detail'])->not->toContain('</tr><td')
			->and($panel['detail'])->toEndWith('</table>')
			->and($panel['alarm'])->toBe('red');
	});
});

describe('Host Alerts', function () {
	$rows = [];

	for ($id = 1; $id <= 7; $id++) {
		$rows[] = ['id' => $id, 'description' => "host $id", 'chdate' => '2026-12-12 10:00:00', 'secs' => time(), 'state' => 'Down'];
	}

	it('lists the panel lines, closes its table once and points to the detail view', function () use ($rows) {
		$GLOBALS['__test_query'] = leftovers_query(["'Down' AS state" => $rows]);

		alert_host(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 5);

		$data = leftovers_saved()[0];

		expect(substr_count($data, 'host.php?action=edit') + substr_count($data, '>host '))->toBe(5)
			->and(substr_count($data, '</table>'))->toBe(1)
			->and($data)->toEndWith('</table><br/>More records, use detail window');
	});

	it('shows every row in the detail view', function () use ($rows) {
		$GLOBALS['__test_query'] = leftovers_query(["'Down' AS state" => $rows]);

		$panel = alert_host_detail();

		expect(substr_count($panel['detail'], '>host '))->toBe(7)
			->and(substr_count($panel['detail'], '</table>'))->toBe(1)
			->and($panel['detail'])->not->toContain('More records');
	});
});

describe('Analyze Cacti Log links', function () {
	beforeEach(function () {
		$this->log = tempnam(sys_get_temp_dir(), 'intropage-log-');

		file_put_contents($this->log, date('Y/m/d H:i:s') . " - SYSTEM ERROR: something\n");

		$GLOBALS['__test_config'] = [
			'path_cactilog'              => $this->log,
			'intropage_analyse_log_rows' => 10,
			'default_date_format'        => 4,
			'default_datechar'           => 1,
		];
		$GLOBALS['config']['url_path'] = '/cacti/';
	});

	afterEach(function () {
		@unlink($this->log);
	});

	it('links the panel to Cacti\'s log viewer', function () {
		analyse_log(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 5);

		expect(leftovers_saved()[0])->toContain('href="/cacti/clog.php?message_type=3&amp;tail_lines=')
			->and(leftovers_saved()[0])->toContain('href="/cacti/clog.php?message_type=2&amp;tail_lines=');
	});

	it('links the detail view to Cacti\'s log viewer', function () {
		$panel = analyse_log_detail();

		expect($panel['detail'])->toContain('href="/cacti/clog.php?message_type=3&amp;tail_lines=')
			->and($panel['detail'])->toContain('href="/cacti/clog.php?message_type=2&amp;tail_lines=');
	});
});

describe('Poll ratio levels', function () {
	it('reads the stored red/yellow levels', function ($stored, $expected) {
		$GLOBALS['__test_config'] = ['intropage_alert_worst_polling_ratio' => $stored];

		expect(top5_pollratio_levels())->toBe($expected);
	})->with([
		'saved'     => ['0.4/0.2', [0.4, 0.2]],
		'former'    => ['0.5/more', [0.8, 0.5]],
		'new'       => ['0.8/0.5', [0.8, 0.5]],
		'unset'     => ['', [0.4, 0.2]],
		'malformed' => ['1/2/3', [0.4, 0.2]],
	]);

	it('turns the panel yellow between the levels of the former 0.5/more choice', function (string $fn) {
		$GLOBALS['__test_config'] = ['intropage_alert_worst_polling_ratio' => '0.5/more'];
		$GLOBALS['__test_query']  = leftovers_query(['FROM host' => [['id' => 1, 'description' => 'h', 'failed_polls' => 6, 'total_polls' => 10, 'ratio' => '0.6000']]]);

		if ($fn === 'top5_pollratio') {
			top5_pollratio(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 5);

			expect(leftovers_saved()[1])->toBe('yellow');
		} else {
			expect(top5_pollratio_detail()['alarm'])->toBe('yellow');
		}
	})->with(['top5_pollratio', 'top5_pollratio_detail']);
});

describe('Busiest Interface Utilization', function () {
	it('omits a direction with no usable speed while keeping the next interface', function () {
		if (!defined('LEFTOVERS_SPEED_STUB')) {
			$this->markTestSkipped('The interface speed lookup is already loaded');
		}

		$values = busiest_interface_percentages([
			['local_data_id' => 4, 'rrd_name' => 'traffic_in', 'value' => 500, 'ifSpeed' => 0],
			['local_data_id' => 5, 'rrd_name' => 'traffic_in', 'value' => 300, 'ifSpeed' => 8000],
		]);

		expect($values)->toBe(['5-traffic_in' => 30.0]);
	});

	it('uses the peak sample of each direction and looks the speed up once per data source', function () {
		if (!defined('LEFTOVERS_SPEED_STUB')) {
			$this->markTestSkipped('Cacti\'s interface speed lookup is already loaded');
		}

		$GLOBALS['__test_speed_calls'] = [];

		$perc = busiest_interface_percentages([
			['local_data_id' => 4, 'rrd_name' => 'traffic_in', 'value' => 500],
			['local_data_id' => 4, 'rrd_name' => 'traffic_out', 'value' => 300],
			['local_data_id' => 4, 'rrd_name' => 'traffic_in', 'value' => 100],
		]);

		expect($perc)->toBe(['4-traffic_in' => 50.0, '4-traffic_out' => 30.0])
			->and($GLOBALS['__test_speed_calls'])->toBe([4]);
	});

	it('lists the peak utilization of each interface in the panel and the detail view', function (string $fn) {
		if (!defined('LEFTOVERS_SPEED_STUB')) {
			$this->markTestSkipped('Cacti\'s interface speed lookup is already loaded');
		}

		// The panels include Cacti's lib/api_data_source.php, whose speed lookup
		// this file stubs; point them at an empty copy so the two cannot clash.
		// afterEach restores base_path.
		$root = tempnam(sys_get_temp_dir(), 'intropage-leftovers-');

		unlink($root);
		mkdir($root . '/lib', 0700, true);
		file_put_contents($root . '/lib/api_data_source.php', "<?php\n");

		$GLOBALS['config']['base_path'] = $root;
		$GLOBALS['__test_config']       = ['dsstats_enable' => 'on'];
		$GLOBALS['__test_speed_calls']  = [];
		$GLOBALS['__test_query']        = leftovers_query([
			"WHERE hash='6632e1e0b58a565c135d7ff90440c335'"  => ['id' => 9, 'name' => 'Traffic'],
			'FROM data_source_stats_hourly_cache'            => [
				['local_data_id' => 4, 'rrd_name' => 'traffic_in', 'value' => 950, 'host_id' => 1, 'snmp_query_id' => 1, 'snmp_index' => 1],
				['local_data_id' => 4, 'rrd_name' => 'traffic_in', 'value' => 100, 'host_id' => 1, 'snmp_query_id' => 1, 'snmp_index' => 1],
			],
			'FROM graph_templates_item' => ['graph_id' => 12, 'name_cache' => 'eth0'],
		]);

		try {
			if ($fn === 'busiest_interface_util') {
				$fn(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 5);

				$output = leftovers_saved()[0];
			} else {
				$output = $fn()['detail'];
			}
		} finally {
			unlink($root . '/lib/api_data_source.php');
			rmdir($root . '/lib');
			rmdir($root);
		}

		expect($output)->toContain('95<span class="inpa_sq color_red">')
			->and($output)->not->toContain('>10<span')
			->and($GLOBALS['__test_speed_calls'])->toBe([4]);
	})->with(['busiest_interface_util', 'busiest_interface_util_detail']);
});
