<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * thold_collect() records the Threshold trend of every user in one poller
 * process. Thold's get_allowed_thresholds() asks core's
 * get_simple_graph_perms(), which on Cacti 1.2.29 to 1.2.31 answers from
 * $_SESSION['sess_simple_perms'] whatever user it is given, so each user's
 * counts have to run without the cache the previous user left behind.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/thold.php';

/**
 * Follows get_simple_graph_perms() of Cacti 1.2.29 to 1.2.31: answers from
 * $_SESSION['sess_simple_perms'] before it looks at the user id it was given.
 *
 * @param int $user_id The user to check.
 *
 * @return bool True when the user may see every graph.
 */
function intropage_thold_cache_simple_perms(int $user_id): bool {
	if (isset($_SESSION['sess_simple_perms'])) {
		return $_SESSION['sess_simple_perms'];
	}

	$_SESSION['sess_simple_perms'] = $GLOBALS['__test_core_simple_perms'][$user_id];

	return $_SESSION['sess_simple_perms'];
}

/**
 * Returns the trend rows thold_collect() wrote, as [name, value, user id].
 *
 * @return array The written rows in order.
 */
function intropage_thold_cache_trend_rows(): array {
	$rows = [];

	foreach ($GLOBALS['__test_db_calls'] as $call) {
		if ($call['fn'] === 'db_execute_prepared' && str_contains($call['sql'], 'INSERT INTO plugin_intropage_trends')) {
			preg_match("/'(thold_[a-z]+)'/", $call['sql'], $name);

			$rows[] = count($call['params']) === 2 ? [$name[1], $call['params'][0], $call['params'][1]] : [$name[1], 0, $call['params'][0]];
		}
	}

	return $rows;
}

describe('recording the Threshold trend for every user', function () {
	beforeEach(function () {
		$base = sys_get_temp_dir() . '/intropage-thold-cache-' . uniqid();

		mkdir($base . '/plugins/thold/includes', 0777, true);

		// The same stub as the command panel tests; whichever file loads first defines it.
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

		$GLOBALS['__intropage_thold_cache_base'] = $GLOBALS['config']['base_path'];
		$GLOBALS['config']['base_path']          = $base;
		$GLOBALS['config']['is_web']             = false;
		$GLOBALS['__test_db_calls']              = [];
		$GLOBALS['__test_core_simple_perms']     = [41 => true, 42 => false];
		$GLOBALS['__test_columns']               = ['thold_data.thold_per_enabled' => true];

		intropage_load_thold_functions();

		// Thold counts every threshold for a user who may see all graphs, one otherwise.
		$GLOBALS['__test_threshold_hook'] = function ($sql_where, &$total_rows, $user_id) {
			$total_rows = intropage_thold_cache_simple_perms((int) $user_id) ? 5 : 1;

			return [];
		};

		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if ($kind === 'assoc' && str_contains($sql, 'FROM user_auth AS t1')) {
				return [['id' => 41], ['id' => 42]];
			}

			return $kind === 'assoc' || $kind === 'row' ? [] : '';
		};

		// The poller session already holds a cached answer from an earlier lookup.
		$_SESSION = ['sess_user_id' => 0, 'sess_simple_perms' => false];
	});

	afterEach(function () {
		$GLOBALS['config']['base_path'] = $GLOBALS['__intropage_thold_cache_base'];

		unset($GLOBALS['__test_threshold_hook'], $GLOBALS['__test_query'], $GLOBALS['__test_core_simple_perms'],
			$GLOBALS['__test_columns'], $GLOBALS['__test_simple_perms'], $GLOBALS['__test_allowed_devices']);

		$_SESSION = ['sess_user_id' => 41, 'dashboard_id' => 1];
	});

	it('gives the second user the first user\'s cached counts when both run in one session', function () {
		// Negative control: the old loop ran every user in the poller's session.
		$_SESSION = ['sess_user_id' => 0];

		thold_collect_user(41);
		thold_collect_user(42);

		expect(array_column(intropage_thold_cache_trend_rows(), 1, 2))->toBe([41 => 5, 42 => 5]);
	});

	it('records each user\'s counts with that user\'s own graph permissions and keeps the poller session', function () {
		thold_collect();

		expect(intropage_thold_cache_trend_rows())->toBe([
			['thold_brea', 5, 41], ['thold_disa', 5, 41], ['thold_trig', 5, 41],
			['thold_brea', 1, 42], ['thold_disa', 1, 42], ['thold_trig', 1, 42],
		])->and($_SESSION)->toBe(['sess_user_id' => 0, 'sess_simple_perms' => false]);
	});

	it('counts the thresholds of a restricted user who may see devices', function () {
		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [['id' => 3], ['id' => 4]];
		$GLOBALS['__test_columns']         = [];

		thold_collect_user(42);

		expect(intropage_thold_cache_trend_rows())->toBe([
			['thold_brea', 1, 42], ['thold_disa', 1, 42], ['thold_trig', 1, 42],
		]);
	});

	it('records zero counts for a restricted user without devices', function () {
		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [];

		thold_collect_user(42);

		expect(intropage_thold_cache_trend_rows())->toBe([
			['thold_brea', 0, 42], ['thold_disa', 0, 42], ['thold_trig', 0, 42],
		]);
	});
});
