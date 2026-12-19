<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The Threshold panels list Thold's log through Thold's own
 * get_allowed_threshold_logs(), which applies the user's graph permissions,
 * narrowed to the devices the user may see, and only for a user holding
 * Thold's View Thresholds realm. Trend rows are stored per user and read
 * back for the panel user only.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/thold.php';
require_once __DIR__ . '/../../panellib/system.php';

/*
 * The unit bootstrap's is_realm_allowed() grants every realm, so a realm is
 * refused here by marking it as belonging to a disabled plugin.
 */
if (!function_exists('api_plugin_realm_is_disabled')) {
	function api_plugin_realm_is_disabled($realm_id, $force = false) {
		return !empty($GLOBALS['__test_disabled_realms'][$realm_id]);
	}
}

/**
 * Points base_path at a sandbox holding a Thold library whose
 * get_allowed_threshold_logs() records its arguments in
 * $GLOBALS['__test_thold_logs'] and returns $GLOBALS['__test_thold_log_rows'].
 *
 * @return void
 */
function thold_events_sandbox(): void {
	$base = sys_get_temp_dir() . '/intropage-thold-events-' . uniqid();

	mkdir($base . '/plugins/thold/includes', 0777, true);

	file_put_contents($base . '/plugins/thold/includes/functions.php', '<?php
		if (!function_exists("get_allowed_threshold_logs")) {
			function get_allowed_threshold_logs($sql_where = "", $order_by = "td.name", $sql_limit = "", &$total_rows = 0, $user_id = 0, $graph_id = 0) {
				$GLOBALS["__test_thold_logs"][] = [$sql_where, $order_by, $sql_limit, $user_id];
				$total_rows = count($GLOBALS["__test_thold_log_rows"] ?? []);

				return $GLOBALS["__test_thold_log_rows"] ?? [];
			}
		}');

	$GLOBALS['config']['base_path'] = $base;
}

/**
 * Returns the data and alarm save_panel_result() stored for the panel.
 *
 * @return array{0: string, 1: string} The stored data and alarm.
 */
function thold_events_saved(): array {
	$saves = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => $call['fn'] === 'db_execute_prepared'
		&& str_contains($call['sql'], 'UPDATE plugin_intropage_panel_data')));

	return [$saves[0]['params'][0] ?? '', $saves[0]['params'][1] ?? ''];
}

beforeEach(function () {
	$this->restore = $GLOBALS['config']['base_path'];

	$GLOBALS['__test_db_calls']           = [];
	$GLOBALS['__test_enabled_plugins']    = ['thold' => true];
	$GLOBALS['__test_simple_perms']       = true;
	$GLOBALS['__test_thold_logs']         = [];
	$GLOBALS['__test_thold_log_rows']     = [];
	$GLOBALS['user_auth_realm_filenames'] = ['thold_graph.php' => 105];
});

afterEach(function () {
	$GLOBALS['config']['base_path'] = $this->restore;

	unset(
		$GLOBALS['__test_enabled_plugins'],
		$GLOBALS['__test_simple_perms'],
		$GLOBALS['__test_allowed_devices'],
		$GLOBALS['__test_thold_logs'],
		$GLOBALS['__test_thold_log_rows'],
		$GLOBALS['__test_disabled_realms'],
		$GLOBALS['__test_query'],
		$GLOBALS['user_auth_realm_filenames']
	);
});

describe('intropage_user_realm_auth', function () {
	it('grants the realm of a known page to a user', function () {
		expect(intropage_user_realm_auth('thold_graph.php', 601))->toBeTrue();
	});

	it('refuses an unknown page, user 0 and a realm of a disabled plugin', function () {
		expect(intropage_user_realm_auth('unknown.php', 601))->toBeFalse()
			->and(intropage_user_realm_auth('thold_graph.php', 0))->toBeFalse();

		$GLOBALS['__test_disabled_realms'] = [105 => true];

		expect(intropage_user_realm_auth('thold_graph.php', 601))->toBeFalse();
	});
});

describe('thold_event', function () {
	it('lists the events Thold allows the panel user, newest first', function () {
		thold_events_sandbox();

		$GLOBALS['__test_thold_log_rows'] = [
			['description' => 'Threshold <b>ALERT</b>', 'time' => time(), 'status' => 1],
		];

		thold_event(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'green'], 601);

		[$data, $alarm] = thold_events_saved();

		expect($GLOBALS['__test_thold_logs'])->toBe([['', 'tl.time DESC', 5, 601]])
			->and($data)->toContain('Threshold &lt;b&gt;ALERT&lt;/b&gt;')
			->and($alarm)->toBe('red');
	});

	it('narrows the events to the devices a restricted user may see', function () {
		thold_events_sandbox();

		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [['id' => 3], ['id' => 7]];

		thold_event(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'green'], 601);

		expect($GLOBALS['__test_thold_logs'][0][0])->toBe('gl.host_id IN (3,7)');
	});

	it('lists nothing for a restricted user without devices', function () {
		thold_events_sandbox();

		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [];

		thold_event(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'green'], 601);

		expect($GLOBALS['__test_thold_logs'])->toBe([])
			->and(thold_events_saved()[0])->toBe('Without events yet');
	});

	it('shows no events to a user without the Thold realm', function () {
		thold_events_sandbox();

		$GLOBALS['__test_disabled_realms'] = [105 => true];

		thold_event(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'green'], 601);

		expect($GLOBALS['__test_thold_logs'])->toBe([])
			->and(thold_events_saved())->toBe(['You don\'t have plugin permission', 'grey']);
	});

	it('reports Thold as unavailable when the plugin is disabled', function () {
		thold_events_sandbox();

		$GLOBALS['__test_enabled_plugins'] = ['thold' => false];

		thold_event(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'green'], 601);

		expect(thold_events_saved()[1])->toBe('yellow');
	});
});

describe('thold_event_detail', function () {
	it('lists the events Thold allows the session user', function () {
		thold_events_sandbox();

		$_SESSION['sess_user_id'] = 602;

		$GLOBALS['__test_thold_log_rows'] = [
			['description' => 'Threshold <b>WARNING</b>', 'time' => time(), 'status' => 2],
		];

		$panel = thold_event_detail();

		expect($GLOBALS['__test_thold_logs'])->toBe([['', 'tl.time DESC', 30, 602]])
			->and($panel['detail'])->toContain('Threshold &lt;b&gt;WARNING&lt;/b&gt;')
			->and($panel['alarm'])->toBe('yellow');
	});

	it('shows no events to a session user without the Thold realm', function () {
		thold_events_sandbox();

		$_SESSION['sess_user_id'] = 603;

		$GLOBALS['__test_disabled_realms'] = [105 => true];

		$panel = thold_event_detail();

		expect($GLOBALS['__test_thold_logs'])->toBe([])
			->and($panel['alarm'])->toBe('grey');
	});
});

describe('per-user trend reads', function () {
	beforeEach(function () {
		$GLOBALS['__test_trend_reads'] = [];

		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (str_contains($sql, 'FROM plugin_intropage_trends')) {
				$GLOBALS['__test_trend_reads'][] = ['sql' => $sql, 'params' => $params];
			}

			// get_console_access() finds the console realm
			if (str_contains($sql, 'FROM user_auth_realm')) {
				return [['realm_id' => 8]];
			}

			return $kind === 'assoc' ? [] : '';
		};
	});

	afterEach(function () {
		unset($GLOBALS['__test_trend_reads'], $GLOBALS['__test_tables']);
	});

	it('reads the threshold trend rows of the panel user only', function () {
		thold_events_sandbox();

		graph_thold(['id' => 1, 'refresh' => 300, 'refresh_interval' => 300, 'alarm' => 'green'], 601, 3600);

		expect($GLOBALS['__test_trend_reads'])->toHaveCount(3);

		foreach ($GLOBALS['__test_trend_reads'] as $read) {
			expect($read['sql'])->toContain('AND user_id = ?')
				->and($read['params'])->toBe([3600, 601]);
		}
	});

	it('checks the Thold realm of the panel user for the threshold trend', function () {
		thold_events_sandbox();

		$GLOBALS['__test_disabled_realms'] = [105 => true];

		graph_thold(['id' => 1, 'refresh' => 300, 'refresh_interval' => 300, 'alarm' => 'green'], 601, 3600);

		expect($GLOBALS['__test_trend_reads'])->toBe([]);
	});

	it('reads the failed poll and host error trends of the panel user only', function () {
		$GLOBALS['__test_tables'] = ['host_errors' => true];

		extrem(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 601);

		$reads = array_values(array_filter($GLOBALS['__test_trend_reads'], fn ($read) => preg_match("/name = '(failed_polls|host_errors)'/", $read['sql'])));

		expect($reads)->toHaveCount(2);

		foreach ($reads as $read) {
			expect($read['sql'])->toContain('AND user_id = ?')
				->and($read['params'])->toBe([601]);
		}
	});

	it('reads the host error trend of the session user in the detail view', function () {
		$GLOBALS['__test_tables'] = ['host_errors' => true];

		$_SESSION['sess_user_id'] = 602;

		extrem_detail();

		$reads = array_values(array_filter($GLOBALS['__test_trend_reads'], fn ($read) => str_contains($read['sql'], "name = 'host_errors'")));

		expect($reads)->toHaveCount(1)
			->and($reads[0]['params'])->toBe([602]);
	});
});
