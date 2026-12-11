<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * An uncaught TypeError in a panel function stops the intropage poller, and
 * Cacti then disables the whole plugin. These cover two that were seen live:
 * an empty Boost size recorded as a trend value, and an Important Period that
 * was never saved reaching the host alert SQL as an empty interval.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/system.php';
require_once __DIR__ . '/../../panellib/alert.php';
require_once __DIR__ . '/../../panellib/analyze.php';
require_once __DIR__ . '/../../panellib/misc.php';

beforeEach(function () {
	$this->config = $GLOBALS['__test_config'] ?? [];

	$GLOBALS['__test_db_calls'] = [];
	$GLOBALS['__test_config']   = [];
	$GLOBALS['__test_queries']  = [];

	unset($_SESSION['sess_user_id'], $GLOBALS['__test_user_setting']);
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__test_queries'], $GLOBALS['__test_user_setting'], $GLOBALS['__test_simple_perms']);

	$GLOBALS['__test_config'] = $this->config;
});

function poller_crash_saved_panel(): array {
	foreach ($GLOBALS['__test_db_calls'] as $call) {
		if (strpos($call['sql'], 'UPDATE plugin_intropage_panel_data') === 0) {
			return $call['params'];
		}
	}

	return [];
}

function poller_crash_trend_value(string $name): mixed {
	foreach ($GLOBALS['__test_db_calls'] as $call) {
		if (strpos($call['sql'], 'plugin_intropage_trends') !== false && strpos($call['sql'], '"' . $name . '"') !== false) {
			return $call['params'][0];
		}
	}

	return null;
}

describe('boost history trend', function () {
	it('records a zero size while no Boost table exists', function () {
		// the cell lookup returns an empty string when no table matches
		$GLOBALS['__test_query'] = fn ($kind, $sql, $params) => $kind === 'assoc' ? [] : '';

		boost_history_trend();

		expect(poller_crash_trend_value('boost_mem_size'))->toBe(0);
	});

	it('records the summed size of every Boost table', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			$GLOBALS['__test_queries'][] = $sql;

			return $kind === 'cell' && strpos($sql, 'SUM(data_length)') !== false ? '3072' : ($kind === 'assoc' ? [] : '');
		};

		boost_history_trend();

		expect(poller_crash_trend_value('boost_mem_size'))->toBe(3072);
		expect($GLOBALS['__test_queries'][0])->toContain("table_name LIKE 'poller_output_boost_arch_%'");
	});

	it('draws legacy empty trend values as zero instead of failing', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if ($kind === 'assoc' && strpos($sql, "name = 'boost_mem_size'") !== false) {
				return [
					['date' => '2026-12-11 10:00:00', 'value' => ''],
					['date' => '2026-12-11 10:05:00', 'value' => '2048'],
				];
			}

			if ($kind === 'assoc' && strpos($sql, "name = 'boost_pending'") !== false) {
				return [['date' => '2026-12-11 10:00:00', 'value' => '']];
			}

			return $kind === 'assoc' ? [] : '';
		};

		boost_history(['id' => 7, 'refresh' => 3600, 'refresh_interval' => 300, 'data' => '', 'alarm' => 'green'], 1, 3600);

		$saved = poller_crash_saved_panel();

		expect($saved)->not->toBe([]);
		expect($saved[0])->toContain('Used mem [KB]');
		expect($saved[3])->toBe(7);
	});

	it('shows the summed size of every Boost table on the Boost panel', function () {
		$GLOBALS['__test_query'] = fn ($kind, $sql, $params) => $kind === 'cell' && strpos($sql, 'SUM(data_length)') !== false ? '3072' : ($kind === 'assoc' ? [] : '');

		foreach (['boost_rrd_update_enable', 'boost_next_run_time', 'boost_poller_status', 'stats_boost'] as $option) {
			$GLOBALS['__test_config'][$option] = '';
		}

		foreach (['boost_rrd_update_max_records', 'boost_parallel'] as $option) {
			$GLOBALS['__test_config'][$option] = '1';
		}

		boost(['id' => 8, 'data' => '', 'alarm' => 'green'], 1);

		expect(poller_crash_saved_panel()[0])->toContain('Current Boost Table(s) Size: 3.00kB');
	});
});

describe('panels that highlight recent events', function () {
	beforeEach(function () {
		$GLOBALS['__test_config']['intropage_important_period'] = '';
		$GLOBALS['__test_config']['admin_user']                 = '1';

		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if ($kind === 'assoc' && strpos($sql, 'FROM user_auth') !== false) {
				return [['username' => 'admin', 'full_name' => 'Admin', 'time' => '2026-12-11 10:00:00', 'result' => 0, 'ip' => '192.0.2.1', 'secs' => time()]];
			}

			return $kind === 'assoc' ? [] : '';
		};
	});

	it('colors a recent failed login when the setting was never saved', function () {
		analyse_login(['id' => 4, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 1);

		expect(poller_crash_saved_panel()[0])->toContain('color_red');
	});

	it('renders without failing when the setting was never saved', function (string $panel, bool $session) {
		if ($session) {
			$_SESSION['sess_user_id'] = 1;
		}

		if (strpos($panel, '_detail') !== false) {
			expect($panel())->toBeArray();
		} else {
			$panel(['id' => 5, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 1);

			expect(poller_crash_saved_panel())->not->toBe([]);
		}
	})->with([
		'log in the poller'        => ['analyse_log', false],
		'log for a user'           => ['analyse_log', true],
		'log detail in the poller' => ['analyse_log_detail', false],
		'log detail for a user'    => ['analyse_log_detail', true],
		'login detail'             => ['analyse_login_detail', true],
		'login detail poller'      => ['analyse_login_detail', false],
		'webseer'                  => ['webseer', false],
		'webseer detail'           => ['webseer_detail', true],
		'servcheck'                => ['servcheck', false],
		'servcheck detail'         => ['servcheck_detail', true],
	]);
});

describe('important period', function () {
	it('falls back to the declared default when the setting is unset or invalid', function (mixed $value) {
		$GLOBALS['__test_config']['intropage_important_period'] = $value;

		expect(intropage_get_important_period(1))->toBe(3600);
	})->with(['', 'abc', '0']);

	it('returns a saved period in seconds', function () {
		$GLOBALS['__test_user_setting']['intropage_important_period'] = '900';

		expect(intropage_get_important_period(1))->toBe(900);
	});

	it('reaches back to the epoch when disabled', function () {
		$GLOBALS['__test_config']['intropage_important_period'] = '-1';

		expect(intropage_get_important_period(1))->toBeGreaterThanOrEqual(time() - 1);
	});
});

describe('host alert panel', function () {
	beforeEach(function () {
		$GLOBALS['__test_simple_perms']                         = true;
		$GLOBALS['__test_config']['intropage_important_period'] = '';

		// an empty interval is a SQL syntax error, which Cacti reports as false
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM host') !== false) {
				$GLOBALS['__test_queries'][] = ['sql' => $sql, 'params' => $params];

				if (strpos($sql, 'INTERVAL  SECOND') !== false) {
					return false;
				}

				if (strpos($sql, "'Down' AS state") !== false) {
					return [['id' => 3, 'description' => 'core-sw', 'chdate' => '2026-12-11 10:00:00', 'secs' => time(), 'state' => 'Down']];
				}
			}

			return $kind === 'assoc' ? [] : '';
		};
	});

	it('uses the default period when the setting was never saved', function () {
		alert_host(['id' => 9, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 1);

		$periods = array_filter($GLOBALS['__test_queries'], fn ($q) => strpos($q['sql'], 'INTERVAL ? SECOND') !== false);

		expect($periods)->toHaveCount(2);

		foreach ($periods as $query) {
			expect($query['params'])->toBe([3600]);
		}

		expect(poller_crash_saved_panel()[0])->toContain('core-sw');
	});

	it('uses the default period in the detail view', function () {
		$_SESSION['sess_user_id'] = 1;

		$panel = alert_host_detail();

		$periods = array_filter($GLOBALS['__test_queries'], fn ($q) => strpos($q['sql'], 'INTERVAL ? SECOND') !== false);

		expect($periods)->toHaveCount(4);
		expect($panel['detail'])->toContain('core-sw');
	});

	it('keeps the rows of the queries that succeeded when one fails', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, "'Recovering' AS state") !== false) {
				return false;
			}

			if (strpos($sql, "'Down' AS state") !== false) {
				return [['id' => 3, 'description' => 'core-sw', 'chdate' => '2026-12-11 10:00:00', 'secs' => time(), 'state' => 'Down']];
			}

			return $kind === 'assoc' ? [] : '';
		};

		alert_host(['id' => 9, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 1);

		expect(poller_crash_saved_panel()[0])->toContain('core-sw');
	});
});
