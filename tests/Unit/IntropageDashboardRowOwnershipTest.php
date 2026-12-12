<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * A panel data row belongs to one user, or to user 0 for a system panel. A
 * user can hold several rows of the same panel (for example from a copied
 * shared dashboard), so the poller and the dashboard must render and store the
 * row they were asked for, and a copied dashboard must not take over the
 * owner's rows or rendered results. User ids are unique per test because
 * is_panel_allowed() caches the resolved permissions per user.
 */

require_once __DIR__ . '/../../includes/functions.php';

function intropage_ownership_writes(string $needle): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], $needle) !== false));
}

function intropage_ownership_update(array $panel, int $user_id): void {
	$GLOBALS['__test_ownership_rendered'][] = [$panel['id'], $user_id];

	$panel['data']  = 'rendered';
	$panel['alarm'] = 'green';

	save_panel_result($panel, $user_id);
}

beforeEach(function () {
	$GLOBALS['__test_db_calls']           = [];
	$GLOBALS['__test_saves']              = [];
	$GLOBALS['__test_request']            = [];
	$GLOBALS['__test_ownership_rendered'] = [];

	$_SESSION['intropage_login_opts'] = 1;
	$_SESSION['dashboard_id']         = 1;
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__test_request'], $GLOBALS['__test_insert_id']);
});

describe('intropage_poller_panel_ref', function () {
	it('looks a due row up by its data row id', function () {
		expect(intropage_poller_panel_ref(['id' => '42', 'panel_id' => 'alert_host']))->toBe(42);
	});

	it('falls back to the panel id for a system panel without a row', function () {
		expect(intropage_poller_panel_ref(['id' => null, 'panel_id' => 'alert_host']))->toBe('alert_host');
	});
});

describe('get_panel', function () {
	it('does not create a row for a row id that matches none', function () {
		$_SESSION['sess_user_id'] = 309;

		$GLOBALS['__test_query'] = fn ($kind, $sql, $params) => $kind === 'assoc' || $kind === 'row' ? [] : '';

		expect(get_panel(4242, 309)['id'])->toBe(0)
			->and($GLOBALS['__test_saves'])->toBe([]);
	});
});

describe('get_panel_data', function () {
	it('reads the stored result of the resolved row, not the first row of the panel', function () {
		$_SESSION['sess_user_id'] = 301;

		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if ($kind === 'row' && strpos($sql, 'UNIX_TIMESTAMP(last_update) AS ts') !== false) {
				return ['id' => 77, 'panel_id' => 'alert_host', 'user_id' => 301, 'ts' => time(), 'refresh_interval' => 300, 'trend_interval' => 300, 'alarm' => 'grey', 'height' => 'normal'];
			}

			if ($kind === 'row' && strpos($sql, 'SELECT id, data, alarm') !== false) {
				expect($sql)->toContain('WHERE id = ?')
					->and($params)->toBe([77, 301]);

				return ['id' => 77, 'data' => 'row 77', 'alarm' => 'green'];
			}

			return $kind === 'assoc' || $kind === 'row' ? [] : '';
		};

		expect(get_panel_data(77, 301)['data'])->toBe('row 77');
	});
});

describe('intropage_panel_view_data', function () {
	it('returns the stored result of the panel row it rendered', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if ($kind === 'row' && strpos($sql, 'UNIX_TIMESTAMP(last_update) AS ts') !== false) {
				expect($params[0])->toBe(55);

				return ['id' => 55, 'panel_id' => 'alert_host', 'user_id' => 302, 'ts' => time(), 'refresh_interval' => 300, 'trend_interval' => 300, 'alarm' => 'grey', 'height' => 'normal'];
			}

			if ($kind === 'row' && strpos($sql, 'SELECT id, data, alarm') !== false) {
				return ['id' => 55, 'data' => 'row 55', 'alarm' => 'green'];
			}

			return $kind === 'assoc' || $kind === 'row' ? [] : '';
		};

		$panel = ['id' => 55, 'panel_id' => 'alert_host', 'height' => 'normal', 'last' => time(), 'refresh' => 300, 'panel' => ['data' => '']];

		expect(intropage_panel_view_data('intropage_ownership_update', $panel, 302, true, 302, 1)['data'])->toBe('row 55')
			->and($GLOBALS['__test_ownership_rendered'])->toBe([[55, 302]]);
	});
});

describe('intropage_panel_row_source', function () {
	it('renders a row as the user that owns it and looks it up by row id', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if ($kind === 'row' && strpos($sql, 'UNIX_TIMESTAMP(last_update) AS ts') !== false) {
				expect($sql)->toContain('WHERE id = ?')
					->and($params)->toBe([66, 303]);

				return ['id' => 66, 'panel_id' => 'alert_host', 'user_id' => 303, 'ts' => time(), 'refresh_interval' => 300, 'trend_interval' => 300, 'alarm' => 'grey', 'height' => 'normal'];
			}

			return $kind === 'assoc' || $kind === 'row' ? [] : '';
		};

		[$user_id, $panel] = intropage_panel_row_source(['id' => '66', 'user_id' => '303', 'panel_id' => 'alert_host']);

		expect($user_id)->toBe(303)
			->and($panel['id'])->toBe(66);
	});

	it('renders a system row as user 0', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if ($kind === 'row' && strpos($sql, 'UNIX_TIMESTAMP(last_update) AS ts') !== false) {
				expect($params)->toBe([67, 0]);

				return ['id' => 67, 'panel_id' => 'alert_host', 'user_id' => 0, 'ts' => time(), 'refresh_interval' => 300, 'trend_interval' => 300, 'alarm' => 'grey', 'height' => 'normal'];
			}

			return $kind === 'assoc' || $kind === 'row' ? [] : '';
		};

		expect(intropage_panel_row_source(['id' => 67, 'user_id' => 0])[0])->toBe(0);
	});
});

describe('intropage_create_panel_data', function () {
	it('reuses the shared row of a system panel', function () {
		$_SESSION['sess_user_id'] = 304;

		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM plugin_intropage_user_auth') !== false) {
				return json_encode(['command_availability' => 'on']);
			}

			if (strpos($sql, 'FROM plugin_intropage_panel_definition') !== false) {
				return ['panel_id' => 'command_availability', 'level' => PANEL_SYSTEM, 'priority' => 10, 'alarm' => 'grey', 'refresh' => 300];
			}

			if ($kind === 'cell' && strpos($sql, 'AND user_id = 0') !== false) {
				expect($params)->toBe(['command_availability']);

				return '17';
			}

			return $kind === 'assoc' ? [] : '';
		};

		expect(intropage_create_panel_data('command_availability'))->toBe(17)
			->and($GLOBALS['__test_saves'])->toBe([]);
	});

	it('creates the shared row of a system panel that has none', function () {
		$_SESSION['sess_user_id']    = 305;
		$GLOBALS['__test_insert_id'] = 18;

		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM plugin_intropage_user_auth') !== false) {
				return json_encode(['command_availability' => 'on']);
			}

			if (strpos($sql, 'FROM plugin_intropage_panel_definition') !== false) {
				return ['panel_id' => 'command_availability', 'level' => PANEL_SYSTEM, 'priority' => 10, 'alarm' => 'grey', 'refresh' => 300];
			}

			return $kind === 'assoc' ? [] : '';
		};

		expect(intropage_create_panel_data('command_availability'))->toBe(18)
			->and($GLOBALS['__test_saves'][0]['row']['user_id'])->toBe(0);
	});
});

describe('intropage_copy_dashboard_panels', function () {
	function intropage_ownership_copy_fixture(array $permissions): void {
		$GLOBALS['__test_insert_id'] = 90;
		$GLOBALS['__test_query']     = function ($kind, $sql, $params) use ($permissions) {
			if (strpos($sql, 'FROM plugin_intropage_panel_dashboard') !== false) {
				return [
					['panel_id' => '20', 'priority' => '9', 'height' => 'double', 'panel_name' => 'alert_host', 'owner_id' => '0'],
					['panel_id' => '21', 'priority' => '8', 'height' => null, 'panel_name' => 'top5_ping', 'owner_id' => '12'],
					['panel_id' => '22', 'priority' => '7', 'height' => null, 'panel_name' => 'analyse_db', 'owner_id' => '12'],
				];
			}

			if (strpos($sql, 'FROM plugin_intropage_user_auth') !== false) {
				return json_encode($permissions);
			}

			return $kind === 'assoc' ? [] : '';
		};
	}

	it('places the shared system row instead of copying it', function () {
		intropage_ownership_copy_fixture(['alert_host' => 'on', 'top5_ping' => 'on', 'analyse_db' => 'on']);

		intropage_copy_dashboard_panels(12, 5, 306, 3);

		$data    = intropage_ownership_writes('INSERT INTO plugin_intropage_panel_data');
		$inserts = intropage_ownership_writes('INSERT INTO plugin_intropage_panel_dashboard');

		expect(array_column($data, 'params'))->toBe([[306, '21'], [306, '22']])
			->and($inserts[0]['params'])->toBe(['20', 306, 3, 9, 'double', '20']);
	});

	it('does not copy the owner\'s rendered result and makes the copy due', function () {
		intropage_ownership_copy_fixture(['alert_host' => 'on', 'top5_ping' => 'on', 'analyse_db' => 'on']);

		intropage_copy_dashboard_panels(12, 5, 307, 3);

		$sql = intropage_ownership_writes('INSERT INTO plugin_intropage_panel_data')[0]['sql'];

		expect($sql)->toContain('SELECT panel_id, ?, "", DATE_SUB(NOW(), INTERVAL refresh_interval SECOND)')
			->and($sql)->not->toContain('?, data,');
	});

	it('skips the panels the receiving user is not permitted to see', function () {
		intropage_ownership_copy_fixture(['top5_ping' => 'on']);

		intropage_copy_dashboard_panels(12, 5, 308, 3);

		$data    = intropage_ownership_writes('INSERT INTO plugin_intropage_panel_data');
		$inserts = intropage_ownership_writes('INSERT INTO plugin_intropage_panel_dashboard');

		expect(array_column($data, 'params'))->toBe([[308, '21']])
			->and($inserts)->toHaveCount(1);
	});
});
