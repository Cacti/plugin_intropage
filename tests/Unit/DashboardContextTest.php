<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The dashboard context: the Site and Device filters of includes/filters.php,
 * the device scope narrowing of intropage_device_filter() and the built-in
 * panels that declare the context in their panellib definition.
 *
 * Reads are answered by ctx_router() from $GLOBALS['__ctx']; writes are
 * recorded by the bootstrap stubs in $GLOBALS['__test_db_calls'].
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/top5.php';
require_once __DIR__ . '/../../panellib/thold.php';
require_once __DIR__ . '/../../panellib/command.php';
require_once __DIR__ . '/../../includes/countries.php';

/**
 * Routes the scripted reads of the context code to $GLOBALS['__ctx'] and
 * records the parameters of every host query.
 *
 * @param string $kind   The kind of read: cell, row or assoc.
 * @param string $sql    The SQL.
 * @param array  $params The bound parameters.
 *
 * @return mixed The scripted result.
 */
function ctx_router(string $kind, string $sql, array $params) {
	$c   = $GLOBALS['__ctx'];
	$has = static fn ($needle) => strpos($sql, $needle) !== false;

	if ($kind === 'cell') {
		return ($has('FROM plugin_intropage_dashboard') && $has('COUNT(*)')) ? $c['owned'] : '0';
	}

	if ($kind === 'row') {
		return [];
	}

	if ($has('SELECT panel_id, request_vars')) {
		return $c['request_vars'];
	}

	if ($has('FROM plugin_intropage_dashboard_filter')) {
		$GLOBALS['__ctx']['filter_params'] = $params;

		return $c['saved'];
	}

	if ($has('FROM sites')) {
		$GLOBALS['__ctx_sql'][] = $sql;

		return $c['sites'];
	}

	if ($has('SELECT DISTINCT pd.panel_id')) {
		return $c['placed'];
	}

	if ($has('SELECT id, description') && $has('FROM host') && $has("WHERE deleted = ''")) {
		$GLOBALS['__ctx_sql'][]    = $sql;
		$GLOBALS['__ctx_params'][] = $params;

		// Answer like the database would: only the devices the query allows.
		return array_values(array_filter($c['hosts'], static function ($host) use ($sql, $params) {
			if (preg_match('/AND id IN \(([\d,]+)\)/', $sql, $match) && !in_array((int) $host['id'], array_map('intval', explode(',', $match[1])), true)) {
				return false;
			}

			return !$params || in_array((int) $host['site_id'], $params, true);
		}));
	}

	if ($has("WHERE deleted = ''") && $has('FROM host')) {
		$GLOBALS['__ctx_params'][] = $params;

		return $c['context'];
	}

	return [];
}

/**
 * A registration row declaring the context filters.
 *
 * @param string $panel_id The panel id.
 *
 * @return array The row.
 */
function ctx_vars_row(string $panel_id): array {
	return ['panel_id' => $panel_id, 'request_vars' => json_encode([
		['name' => 'site', 'type' => 'numeric_list', 'default' => '-1'],
		['name' => 'device', 'type' => 'numeric_list', 'default' => '-1'],
	])];
}

/**
 * The recorded writes whose SQL contains $needle.
 *
 * @param string $needle The SQL fragment.
 *
 * @return array The matching writes.
 */
function ctx_writes(string $needle): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], static fn ($call) => strpos($call['sql'], $needle) !== false));
}

/**
 * Update function that records the panel it was given.
 *
 * @param array $panel   The panel.
 * @param int   $user_id The panel user.
 *
 * @return void
 */
function ctx_test_update(array $panel, int $user_id): void {
	$GLOBALS['__ctx_calls'][] = $panel;

	$panel['data']  = 'rendered';
	$panel['alarm'] = 'green';

	save_panel_result($panel, $user_id);
}

beforeEach(function () {
	$GLOBALS['__test_db_calls']  = [];
	$GLOBALS['__test_request']   = [];
	$GLOBALS['__test_tables']    = [
		'plugin_intropage_dashboard_filter'   => true,
		'plugin_intropage_panel_registration' => true,
		'plugin_intropage_panel_data'         => true,
	];
	$GLOBALS['__test_query']        = 'ctx_router';
	$GLOBALS['__test_simple_perms'] = false;
	$GLOBALS['__test_allowed_devices'] = [['id' => 3], ['id' => 7]];
	$GLOBALS['__ctx_calls']         = [];
	$GLOBALS['__ctx_sql']           = [];
	$GLOBALS['__ctx_params']        = [];
	$_SESSION['sess_user_id']       = 7;
	$_REQUEST                       = [];

	$GLOBALS['__ctx'] = [
		'owned'        => '1',
		'request_vars' => [ctx_vars_row('ctx_panel'), ['panel_id' => 'site_only', 'request_vars' => json_encode([['name' => 'site', 'type' => 'numeric_list', 'default' => '-1']])]],
		'saved'        => [],
		'sites'        => [['id' => '4', 'name' => 'Brno'], ['id' => '2', 'name' => 'Prague']],
		'placed'       => [['panel_id' => 'ctx_panel']],
		// Device 9 exists but the user may not view it.
		'hosts'        => [
			['id' => '3', 'description' => 'core-sw', 'site_id' => 4],
			['id' => '7', 'description' => 'edge-rtr', 'site_id' => 2],
			['id' => '9', 'description' => 'secret-fw', 'site_id' => 4],
		],
		'context'      => [],
	];

	intropage_filter_reset_cache();
	intropage_registration_reset_cache();
	unset($GLOBALS['intropage_transient_results']);
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__ctx'], $GLOBALS['__test_tables'], $GLOBALS['__test_simple_perms'], $GLOBALS['__test_allowed_devices'], $GLOBALS['intropage_transient_results']);

	intropage_filter_reset_cache();
	intropage_registration_reset_cache();
});

describe('device permission scoping', function () {
	it('offers only the devices the user may view', function () {
		expect(intropage_filter_device_options(7, []))->toBe([3 => 'core-sw', 7 => 'edge-rtr'])
			->and($GLOBALS['__ctx_sql'][0])->toContain('AND id IN (3,7)');
	});

	it('offers every device to a user with simple device permissions', function () {
		$GLOBALS['__test_simple_perms'] = true;

		expect(intropage_filter_device_options(7, []))->toBe([3 => 'core-sw', 7 => 'edge-rtr', 9 => 'secret-fw']);
	});

	it('offers no devices and runs no query for a user without visible devices', function () {
		$GLOBALS['__test_allowed_devices'] = [];

		expect(intropage_filter_device_options(7, []))->toBe([])
			->and($GLOBALS['__ctx_sql'])->toBe([]);
	});

	it('limits the devices to the saved site selection', function () {
		$GLOBALS['__test_simple_perms'] = true;

		expect(intropage_filter_device_options(7, ['site' => [4]]))->toBe([3 => 'core-sw', 9 => 'secret-fw'])
			->and($GLOBALS['__ctx_sql'][0])->toContain('AND site_id IN (?)')
			->and($GLOBALS['__ctx_params'][0])->toBe([4]);

		expect(intropage_filter_device_options(7, ['site' => [-1]]))->toHaveCount(3);
	});

	it('offers a restricted user only the sites holding a device the user may view', function () {
		expect(intropage_filter_site_options(7))->toBe([0 => 'No Site', 4 => 'Brno', 2 => 'Prague'])
			->and($GLOBALS['__ctx_sql'][0])->toContain('WHERE id IN (SELECT site_id FROM host WHERE id IN (3,7))');

		$GLOBALS['__ctx_sql']              = [];
		$GLOBALS['__test_allowed_devices'] = [];

		expect(intropage_filter_site_options(7))->toBe([0 => 'No Site'])
			->and($GLOBALS['__ctx_sql'])->toBe([]);
	});

	it('refuses to save a device the user may not view', function () {
		expect(intropage_save_dashboard_filter(7, 1, 'device', '3,9'))->toBeFalse()
			->and(ctx_writes('INSERT INTO plugin_intropage_dashboard_filter'))->toBe([]);
	});

	it('refuses the device through the filter action too', function () {
		$GLOBALS['__test_request'] = ['dashboard_id' => '1', 'name' => 'device', 'value' => '9'];
		$_REQUEST                  = $GLOBALS['__test_request'];

		expect(json_decode(intropage_action_filter(7), true))->toBe(['success' => false]);
	});

	it('refuses a device outside the saved site', function () {
		$GLOBALS['__ctx']['saved'] = [['name' => 'site', 'value' => '2']];

		expect(intropage_save_dashboard_filter(7, 1, 'device', '3'))->toBeFalse();
	});

	it('saves visible devices and the All value for the user and dashboard', function () {
		expect(intropage_save_dashboard_filter(7, 1, 'device', '7,3'))->toBe([7, 3]);
		expect(intropage_save_dashboard_filter(7, 1, 'device', '-1'))->toBe([-1]);

		$writes = ctx_writes('INSERT INTO plugin_intropage_dashboard_filter');

		expect($writes)->toHaveCount(2)
			->and($writes[0]['sql'])->toContain('ON DUPLICATE KEY UPDATE')
			->and($writes[0]['params'])->toBe([7, 1, 'device', '7,3'])
			->and($writes[1]['params'])->toBe([7, 1, 'device', '-1']);
	});

	it('drops a saved device the user can no longer view before it is used', function () {
		$GLOBALS['__ctx']['saved'] = [['name' => 'device', 'value' => '9,7']];

		expect(intropage_effective_dashboard_filters(7, 1))->toBe(['device' => [7]]);

		intropage_filter_reset_cache();
		$GLOBALS['__ctx']['saved'] = [['name' => 'device', 'value' => '9']];

		expect(intropage_effective_dashboard_filters(7, 1))->toBe(['device' => [-1]]);
	});

	it('leaves the All value and unscoped filters as saved', function () {
		$GLOBALS['__ctx']['saved'] = [['name' => 'device', 'value' => '-1'], ['name' => 'site', 'value' => '99']];

		expect(intropage_effective_dashboard_filters(7, 1))->toBe(['device' => [-1], 'site' => [99]]);
	});
});

describe('context bar', function () {
	it('shows the Site and Device selectors with only visible devices', function () {
		$GLOBALS['__ctx']['saved'] = [['name' => 'device', 'value' => '7']];

		$html = intropage_filter_toolbar(7, 1);

		expect($html)->toContain("id='intropage_filter_site'")
			->and($html)->toContain("id='intropage_filter_device'")
			->and($html)->toContain("data-depends='site'")
			->and($html)->toContain("<option value='-1'>All Devices</option><option value='3'>core-sw</option><option value='7' selected='selected'>edge-rtr</option></select>")
			->and($html)->not->toContain('secret-fw')
			->and($html)->not->toContain("value='9'");
	});

	it('does not show a saved device the user may no longer view', function () {
		$GLOBALS['__ctx']['saved'] = [['name' => 'device', 'value' => '9']];

		$html = intropage_filter_toolbar(7, 1);

		expect($html)->toContain("<option value='-1' selected='selected'>All Devices</option>")
			->and($html)->not->toContain('#9');
	});

	it('shows only the Site selector when the dashboard panels declare only the site', function () {
		$GLOBALS['__ctx']['placed'] = [['panel_id' => 'site_only']];

		$html = intropage_filter_toolbar(7, 1);

		expect($html)->toContain("id='intropage_filter_site'")
			->and($html)->not->toContain("id='intropage_filter_device'");
	});
});

describe('opted-in panels receive the context', function () {
	it('passes the site and device to a panel that declares them, with a description', function () {
		$GLOBALS['__ctx']['saved'] = [['name' => 'site', 'value' => '2'], ['name' => 'device', 'value' => '7']];

		$state = intropage_panel_filter_state('ctx_panel', 7, 1);

		expect($state['names'])->toBe(['site', 'device'])
			->and($state['vars'])->toBe(['site' => [2], 'device' => [7]])
			->and($state['active'])->toBeTrue()
			->and($state['title'])->toBe('Filtered by Site: Prague; Device: edge-rtr');
	});

	it('leaves a panel that does not declare the context unaffected', function () {
		$GLOBALS['__ctx']['saved'] = [['name' => 'device', 'value' => '7']];

		expect(intropage_panel_filter_state('plain_panel', 7, 1))->toBe(['names' => [], 'vars' => [], 'active' => false, 'title' => '']);

		$panel = ['id' => 3, 'panel_id' => 'plain_panel', 'last' => time(), 'refresh' => 300];

		intropage_panel_view_data('ctx_test_update', $panel, 7, true, 7, 1);

		expect($GLOBALS['__ctx_calls'][0]['vars'])->toBe([]);
	});

	it('renders an opted-in panel for the context without storing the result', function () {
		$GLOBALS['__ctx']['saved'] = [['name' => 'device', 'value' => '7']];

		$panel = ['id' => 3, 'panel_id' => 'ctx_panel', 'last' => time(), 'refresh' => 300];

		$data = intropage_panel_view_data('ctx_test_update', $panel, 7, true, 7, 1);

		expect($GLOBALS['__ctx_calls'][0]['vars'])->toBe(['device' => [7]])
			->and($GLOBALS['__ctx_calls'][0]['transient'])->toBeTrue()
			->and($data['data'])->toBe('rendered')
			->and($data['filtered'])->toBe('Filtered by Device: edge-rtr');
	});
});

describe('intropage_context_hosts', function () {
	it('returns null when neither the site nor the device narrows the context', function () {
		expect(intropage_context_hosts([]))->toBeNull()
			->and(intropage_context_hosts(['site' => [-1], 'device' => '-1']))->toBeNull()
			->and(intropage_context_hosts(['site' => [], 'other' => [3]]))->toBeNull()
			->and($GLOBALS['__ctx_params'])->toBe([]);
	});

	it('selects the devices at the chosen sites and among the chosen devices', function () {
		$GLOBALS['__ctx']['context'] = [['id' => '7']];

		expect(intropage_context_hosts(['site' => [2, 0], 'device' => '7,3']))->toBe([7])
			->and($GLOBALS['__ctx_params'][0])->toBe([2, 0, 7, 3]);
	});
});

describe('intropage_device_filter with the context', function () {
	it('keeps the plain scope without context', function () {
		expect(intropage_device_filter(7, 'AND id', ['site' => [-1]]))->toBe(['simple' => false, 'allowed' => '3,7', 'cond' => 'AND id IN (3,7)']);
	});

	it('narrows a simple-permission user to the context devices', function () {
		$GLOBALS['__test_simple_perms'] = true;
		$GLOBALS['__ctx']['context']    = [['id' => '3'], ['id' => '9']];

		expect(intropage_device_filter(7, 'AND id', ['site' => [4]]))->toBe(['simple' => false, 'allowed' => '3,9', 'cond' => 'AND id IN (3,9)']);
	});

	it('never widens a restricted user beyond the devices the user may view', function () {
		$GLOBALS['__ctx']['context'] = [['id' => '3'], ['id' => '9']];

		expect(intropage_device_filter(7, 'AND id', ['site' => [4]]))->toBe(['simple' => false, 'allowed' => '3', 'cond' => 'AND id IN (3)']);
	});

	it('leaves nothing allowed when the context holds no visible device', function () {
		$GLOBALS['__ctx']['context'] = [['id' => '9']];

		expect(intropage_device_filter(7, 'AND id', ['device' => [9]])['allowed'])->toBeFalse();

		$GLOBALS['__test_allowed_devices'] = [];

		expect(intropage_device_filter(7, 'AND id', ['device' => [9]])['allowed'])->toBeFalse();
	});
});

describe('built-in panels declaring the context', function () {
	it('declares the site and device in the panellib definitions', function () {
		$expected = [
			['name' => 'site', 'type' => 'numeric_list', 'default' => '-1'],
			['name' => 'device', 'type' => 'numeric_list', 'default' => '-1'],
		];

		$top5    = register_top5();
		$command = register_command();

		foreach (['top5_ping', 'top5_availability', 'top5_polltime', 'top5_pollratio'] as $id) {
			expect($top5[$id]['request_vars'])->toBe($expected);
		}

		foreach (['command_site_map', 'command_degraded'] as $id) {
			expect($command[$id]['request_vars'])->toBe($expected);
		}

		expect($command['command_collectors'])->not->toHaveKey('request_vars');
	});

	it('stores the declared variables with the core registration and updates them', function () {
		intropage_upsert_core_panel('top5_ping', register_top5()['top5_ping'], 'plugins/intropage/panellib/top5.php');
		intropage_upsert_core_panel('command_collectors', register_command()['command_collectors'], 'plugins/intropage/panellib/command.php');

		$writes = ctx_writes('INSERT INTO plugin_intropage_panel_registration');

		expect($writes[0]['sql'])->toContain('request_vars=VALUES(request_vars)')
			->and(json_decode(array_slice($writes[0]['params'], -1)[0], true))->toBe(register_top5()['top5_ping']['request_vars'])
			->and(array_slice($writes[1]['params'], -1)[0])->toBe('[]');
	});

	it('narrows the Bottom Ping query to the context devices', function () {
		$GLOBALS['__test_simple_perms'] = true;
		$GLOBALS['__ctx']['context']    = [['id' => '7']];

		top5_ping(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey', 'vars' => ['device' => [7]]], 7);

		$sql = implode("\n", array_column(array_filter($GLOBALS['__test_db_calls'], static fn ($c) => $c['fn'] === 'db_fetch_assoc'), 'sql'));

		expect($sql)->toContain('AND id IN (7)');
	});

	it('keeps Top 5 details on the requested dashboard within the visible device selection', function (string $panel, string $order) {
		$GLOBALS['__test_request']['dashboard_id'] = '4';
		$GLOBALS['__ctx']['request_vars']          = [ctx_vars_row($panel)];
		$GLOBALS['__ctx']['saved']                 = [['name' => 'site', 'value' => '4'], ['name' => 'device', 'value' => '3']];
		$GLOBALS['__ctx']['context']               = [['id' => '3']];

		$detail = $panel . '_detail';
		$detail();

		$sql = implode("\n", array_column(array_filter($GLOBALS['__test_db_calls'], static fn ($c) => $c['fn'] === 'db_fetch_assoc'), 'sql'));

		expect($sql)->toContain('AND id IN (3)', 'ORDER BY ' . $order, 'LIMIT 40')
			->and($GLOBALS['__ctx']['filter_params'])->toBe([7, 4])
			->and($GLOBALS['__ctx_params'])->toContain([4, 3]);
	})->with([
		['top5_ping', 'cur_time DESC'],
		['top5_availability', 'availability'],
		['top5_polltime', 'polling_time DESC'],
		['top5_pollratio', 'ratio DESC'],
	]);

	it('rejects an unregistered detail metric without querying hosts', function () {
		expect(top5_detail_hosts('unknown'))->toBe([])
			->and(ctx_writes('FROM host'))->toBe([]);
	});

	it('does not fall back to every device when no visible host matches the selected site', function () {
		$GLOBALS['__ctx']['request_vars'] = [ctx_vars_row('top5_ping')];
		$GLOBALS['__ctx']['saved']        = [['name' => 'site', 'value' => '4']];
		$GLOBALS['__ctx']['context']      = [['id' => '9']];

		top5_ping_detail();

		expect(ctx_writes('ORDER BY cur_time'))->toBe([]);
	});

	it('narrows the Degraded Devices and Site Map queries to the context devices', function () {
		$GLOBALS['__test_simple_perms'] = true;
		$GLOBALS['__ctx']['context']    = [['id' => '3']];
		$sql                            = [];

		$GLOBALS['__test_query'] = function ($kind, $query, $params) use (&$sql) {
			if (strpos($query, "WHERE deleted = ''") !== false && strpos($query, 'SELECT id') !== false) {
				return [['id' => '3']];
			}

			$sql[] = $query;

			return $kind === 'cell' ? '' : [];
		};

		$panel = ['id' => 7, 'data' => '', 'alarm' => 'grey', 'height' => 'double', 'refresh' => 300, 'vars' => ['site' => [4]]];

		command_degraded($panel, 5);
		command_site_map($panel, 5);

		$all = implode("\n", $sql) . "\n" . implode("\n", array_column($GLOBALS['__test_db_calls'], 'sql'));

		expect($all)->toContain('AND id IN (3)')
			->and($all)->toContain('AND h.id IN (3)');
	});

	it('says there is nothing to show when the context leaves no visible device', function () {
		$GLOBALS['__test_query'] = function ($kind, $query, $params) {
			$GLOBALS['__ctx_sql'][] = $query;

			return (strpos($query, "WHERE deleted = ''") !== false) ? [['id' => '9']] : ($kind === 'cell' ? '' : []);
		};

		command_degraded(['id' => 7, 'data' => '', 'alarm' => 'grey', 'height' => 'double', 'refresh' => 300, 'vars' => ['device' => [9]]], 5);

		$saved = array_values(array_filter($GLOBALS['__test_db_calls'], static fn ($c) => strpos($c['sql'], 'SET data = ?') !== false));

		expect($saved[0]['params'][0])->toContain('No devices to show')
			->and(implode("\n", $GLOBALS['__ctx_sql']))->not->toContain('availability_method != 0');
	});
});
