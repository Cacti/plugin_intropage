<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The Sites panel and its detail view share analyse_sites_table(), which
 * reads the sites, the breached thresholds and the devices in maintenance
 * with one query each, scoped to the devices the user may see.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/command.php';
require_once __DIR__ . '/../../panellib/analyze.php';

/**
 * Answers the Sites queries from $GLOBALS['__sites'] and records them.
 *
 * @param string $kind   The kind of read.
 * @param string $sql    The SQL.
 * @param array  $params The bound parameters.
 *
 * @return mixed The scripted rows.
 */
function sites_router(string $kind, string $sql, array $params) {
	$GLOBALS['__sites']['sql'][] = ['sql' => $sql, 'params' => $params];

	foreach (['FROM plugin_maint_schedules' => 'schedules', 'FROM plugin_maint_hosts' => 'maint', 'FROM thold_data' => 'thold', 'LEFT JOIN sites' => 'sites'] as $needle => $key) {
		if (strpos($sql, $needle) !== false) {
			return $GLOBALS['__sites'][$key] ?? [];
		}
	}

	return $kind === 'assoc' ? [] : '';
}

/**
 * Returns the recorded Sites query that contains the given text.
 *
 * @param string $needle Text of the query.
 *
 * @return array|null The query and its parameters.
 */
function sites_query(string $needle): ?array {
	foreach ($GLOBALS['__sites']['sql'] as $query) {
		if (strpos($query['sql'], $needle) !== false) {
			return $query;
		}
	}

	return null;
}

describe('Sites panel', function () {
	beforeEach(function () {
		$GLOBALS['__test_db_calls']        = [];
		$GLOBALS['__test_query']           = 'sites_router';
		$GLOBALS['__test_simple_perms']    = true;
		$GLOBALS['__test_enabled_plugins'] = ['thold' => true, 'maint' => true];
		$GLOBALS['__sites']                = [
			'sql'   => [],
			'sites' => [
				['site_id' => '4', 'name' => 'R&D <Lab>', 'total' => '1234', 'up' => '1200', 'recovering' => '4', 'down' => '30'],
				['site_id' => '0', 'name' => null, 'total' => '3', 'up' => '3', 'recovering' => '0', 'down' => '0'],
				['site_id' => '9', 'name' => null, 'total' => '2', 'up' => null, 'recovering' => null, 'down' => '2'],
			],
			'thold'     => [['site_id' => '4', 'tholds' => '2500']],
			'schedules' => [
				['id' => '1', 'mtype' => '1', 'stime' => time() - 60, 'etime' => time() + 60, 'minterval' => '0'],
				['id' => '2', 'mtype' => '1', 'stime' => time() + 60, 'etime' => time() + 120, 'minterval' => '0'],
			],
			'maint' => [['site_id' => '4', 'devices' => '4']],
		];
	});

	afterEach(function () {
		unset($GLOBALS['__test_query'], $GLOBALS['__test_simple_perms'], $GLOBALS['__test_allowed_devices'],
			$GLOBALS['__test_enabled_plugins'], $GLOBALS['__sites'], $_SESSION['sess_user_id'], $GLOBALS['__test_config']);
	});

	it('renders escaped site names and right aligned, formatted counts and saves the result', function () {
		analyse_sites(['id' => 12, 'data' => '', 'alarm' => 'green'], 2);

		$save = array_values(array_filter($GLOBALS['__test_db_calls'], static fn ($c) => $c['fn'] === 'db_execute_prepared'))[0];
		$html = $save['params'][0];

		expect($html)->toContain('<td class="left">R&amp;D &lt;Lab&gt;</td>')
			->and($html)->toContain('<td class="left">Without site</td>')
			->and($html)->toContain('<td class="left">Removed Site (ID: 9)</td>')
			->and($html)->toContain('<td class="right">1,234</td><td class="right">1,200</td><td class="right">4</td><td class="right">30</td><td class="right">2,500</td><td class="right">4</td></tr>')
			->and($html)->toContain('<th class="right">Thold</th><th class="right">Maintenance</th></tr>')
			->and(substr_count($html, '<tr'))->toBe(substr_count($html, '</tr>'))
			->and($save['params'][1])->toBe('grey')
			->and(sites_query('LEFT JOIN sites')['sql'])->toContain("h.disabled != 'on'", "h.deleted = ''", 'LIMIT 5');
	});

	it('counts each device in maintenance once over every active schedule', function () {
		analyse_sites(['id' => 12, 'data' => '', 'alarm' => 'grey'], 2);

		$maint = sites_query('FROM plugin_maint_hosts');

		expect($maint['sql'])->toContain('COUNT(DISTINCT h.id)', 'pmh.type = 1', 'pmh.schedule IN (?)', 'h.site_id IN (?,?,?)')
			->and($maint['params'])->toBe([1, 4, 0, 9])
			->and(sites_query('FROM thold_data')['params'])->toBe([4, 0, 9]);
	});

	it('skips the maintenance count when no schedule is active and the columns of disabled plugins', function () {
		$GLOBALS['__sites']['schedules']   = [];
		$GLOBALS['__test_enabled_plugins'] = ['maint' => true];

		analyse_sites(['id' => 12, 'data' => '', 'alarm' => 'grey'], 2);

		$html = array_values(array_filter($GLOBALS['__test_db_calls'], static fn ($c) => $c['fn'] === 'db_execute_prepared'))[0]['params'][0];

		expect(sites_query('FROM plugin_maint_hosts'))->toBeNull()
			->and(sites_query('FROM thold_data'))->toBeNull()
			->and($html)->not->toContain('Thold')
			->and($html)->toContain('<td class="right">30</td><td class="right">0</td></tr>');
	});

	it('scopes every query to the devices a restricted user may see', function () {
		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [['id' => 3], ['id' => 7]];

		analyse_sites(['id' => 12, 'data' => '', 'alarm' => 'grey'], 31);

		foreach (['LEFT JOIN sites', 'FROM thold_data', 'FROM plugin_maint_hosts'] as $needle) {
			expect(sites_query($needle)['sql'])->toContain('AND h.id IN (3,7)');
		}
	});

	it('shows no sites to a restricted user without devices', function () {
		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [];

		expect(analyse_sites_table(32, [], 5))->toBe('No devices found')
			->and($GLOBALS['__sites']['sql'])->toBe([]);
	});

	it('lists every site in the detail view for the session user', function () {
		$_SESSION['sess_user_id'] = 2;

		$panel = analyse_sites_detail();

		expect($panel['name'])->toBe('Sites')
			->and($panel['detail'])->toContain('R&amp;D &lt;Lab&gt;')
			->and(sites_query('LEFT JOIN sites')['sql'])->not->toContain('LIMIT');
	});

	it('scopes the detail view to the admin user outside a session', function () {
		$GLOBALS['__test_config']          = ['admin_user' => 33];
		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [];

		expect(analyse_sites_detail()['detail'])->toBe('No devices found');
	});
});

describe('analyse_sites_active_schedules', function () {
	it('picks the schedules whose window holds the given time', function () {
		$now = 1_800_000_000;
		$day = 86400;

		$schedules = [
			['id' => 1, 'mtype' => 1, 'stime' => $now - 10, 'etime' => $now + 10, 'minterval' => 0],
			['id' => 2, 'mtype' => 1, 'stime' => $now - 20, 'etime' => $now - 10, 'minterval' => 0],
			['id' => 3, 'mtype' => 2, 'stime' => $now - 7 * $day - 10, 'etime' => $now - 7 * $day + 10, 'minterval' => $day],
			['id' => 4, 'mtype' => 2, 'stime' => $now - 7 * $day + 100, 'etime' => $now - 7 * $day + 200, 'minterval' => $day],
			['id' => 5, 'mtype' => 2, 'stime' => $now - 7 * $day - 10, 'etime' => $now - 7 * $day + 10, 'minterval' => 3600],
			['id' => 6, 'mtype' => 2, 'stime' => $now - 10, 'etime' => $now + 10, 'minterval' => $day],
			['id' => 7, 'mtype' => 3, 'stime' => $now - 10, 'etime' => $now + 10, 'minterval' => 0],
		];

		expect(analyse_sites_active_schedules($schedules, $now))->toBe([1, 3, 6]);
	});
});
