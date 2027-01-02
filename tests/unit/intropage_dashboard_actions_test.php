<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Dashboard actions: removing a panel from one dashboard, saving the panel
 * update intervals, the nine dashboard limit, adding a favourite graph before
 * Intropage was opened in the session, and default permissions for new users.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/settings.php';

function intropage_actions_writes(string $needle): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], $needle) !== false));
}

beforeEach(function () {
	$GLOBALS['__test_db_calls']       = [];
	$GLOBALS['__test_saves']          = [];
	$GLOBALS['__test_request']        = [];
	$GLOBALS['__test_user_settings']  = [];
	$GLOBALS['__test_messages']       = [];
	$_POST                            = [];

	$_SESSION['sess_user_id'] = 51;
	unset($_SESSION['dashboard_id']);
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__test_request'], $GLOBALS['__test_insert_id']);
	$_POST = [];
});

describe('removing a panel', function () {
	it('removes the placement on the dashboard it was removed from only', function () {
		$GLOBALS['__test_query'] = fn ($kind, $sql, $params) => $kind === 'cell' ? '1' : [];

		$GLOBALS['__test_request'] = ['intropage_action' => 'droppanel', 'panel_id' => '30', 'dashboard_id' => '2'];

		intropage_actions();

		$deletes = intropage_actions_writes('DELETE FROM plugin_intropage_panel_dashboard');

		expect($deletes)->toHaveCount(1)
			->and($deletes[0]['sql'])->toContain('AND dashboard_id = ?')
			->and($deletes[0]['params'])->toBe([51, 30, 2])
			->and(intropage_actions_writes('DELETE FROM plugin_intropage_panel_data'))->toBe([]);
	});

	it('deletes the user\'s data row once no dashboard places it', function () {
		$GLOBALS['__test_query'] = fn ($kind, $sql, $params) => $kind === 'cell' ? '0' : [];

		intropage_drop_placement(30, 51, 2);

		$data = intropage_actions_writes('DELETE FROM plugin_intropage_panel_data');

		expect($data)->toHaveCount(1)
			->and($data[0]['sql'])->toContain('WHERE user_id = ?')
			->and($data[0]['params'])->toBe([51, 30]);
	});
});

describe('saving the panel update intervals', function () {
	it('only updates the intervals posted by the form', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if ($kind === 'assoc' && strpos($sql, 'FROM plugin_intropage_panel_data AS pda') !== false) {
				return [['panel_name' => 'alert_host', 'id' => 7], ['panel_name' => 'top5_ping', 'id' => 8]];
			}

			return $kind === 'assoc' ? [] : '';
		};

		$GLOBALS['__test_request'] = ['crefresh_7' => '600', 'trefresh_8' => '900'];

		intropage_action_settings();

		$updates = array_map(fn ($call) => [preg_replace('/\s+/', ' ', trim(explode('=', $call['sql'])[0])), $call['params']], intropage_actions_writes('UPDATE plugin_intropage_panel_data'));

		expect($updates)->toBe([
			['UPDATE plugin_intropage_panel_data SET refresh_interval', ['600', 7]],
			['UPDATE plugin_intropage_panel_data SET trend_interval', ['900', 8]],
		]);
	});
});

describe('the dashboard limit', function () {
	it('is reached at nine dashboards', function () {
		$GLOBALS['__test_query'] = fn ($kind, $sql, $params) => '9';

		expect(intropage_dashboard_limit_reached(51))->toBeTrue();

		$GLOBALS['__test_query'] = fn ($kind, $sql, $params) => '8';

		expect(intropage_dashboard_limit_reached(51))->toBeFalse();
	});

	it('does not add a dashboard at the limit', function () {
		$GLOBALS['__test_query']   = fn ($kind, $sql, $params) => $kind === 'cell' ? '9' : [];
		$GLOBALS['__test_request'] = ['intropage_action' => 'addpage_1'];

		intropage_actions();

		expect(intropage_actions_writes('INSERT INTO plugin_intropage_dashboard'))->toBe([]);
	});

	it('does not copy a shared dashboard at the limit', function () {
		$GLOBALS['__test_query']   = fn ($kind, $sql, $params) => $kind === 'cell' ? '9' : [];
		$GLOBALS['__test_request'] = ['intropage_action' => 'useshared_2_60'];

		intropage_actions();

		expect(intropage_actions_writes('INSERT INTO plugin_intropage_dashboard'))->toBe([])
			->and(intropage_actions_writes('INSERT INTO plugin_intropage_panel_data'))->toBe([]);
	});

	it('reports the limit at Cacti\'s error level', function () {
		$GLOBALS['__test_query']   = fn ($kind, $sql, $params) => $kind === 'cell' ? '9' : [];
		$GLOBALS['__test_request'] = ['intropage_action' => 'addpage_1'];

		intropage_actions();

		// Cacti's include/global_constants.php: MESSAGE_LEVEL_ERROR is 3
		expect($GLOBALS['__test_messages'])->toBe([['dashboard_limit', 3]]);
	});
});

describe('using a dashboard that is not shared', function () {
	it('reports it at Cacti\'s error level and adds nothing', function () {
		$GLOBALS['__test_query']   = fn ($kind, $sql, $params) => $kind === 'cell' ? '0' : [];
		$GLOBALS['__test_request'] = ['intropage_action' => 'useshared_2_60'];

		intropage_actions();

		// Cacti's include/global_constants.php: MESSAGE_LEVEL_ERROR is 3
		expect($GLOBALS['__test_messages'])->toBe([['share_panel_error', 3]])
			->and(intropage_actions_writes('INSERT INTO plugin_intropage_dashboard'))->toBe([]);
	});
});

describe('the dashboard redirect', function () {
	it('keeps the page URL as a URL, not HTML', function () {
		$page = '/cacti&site=1/plugins/intropage/intropage.php';

		expect(intropage_dashboard_location($page))
			->toBe('/cacti&site=1/plugins/intropage/intropage.php?header=false');
	});
});

describe('the session dashboard', function () {
	it('is the dashboard recorded in the session', function () {
		$_SESSION['dashboard_id'] = 4;

		expect(intropage_session_dashboard_id(51))->toBe(4)
			->and($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('falls back to the user\'s first dashboard', function () {
		$GLOBALS['__test_query'] = fn ($kind, $sql, $params) => '3';

		expect(intropage_session_dashboard_id(51))->toBe(3)
			->and($_SESSION['dashboard_id'])->toBe(3);
	});

	it('uses the user\'s default dashboard while the user has it', function () {
		$GLOBALS['__test_query']                                       = fn ($kind, $sql, $params) => '3';
		$GLOBALS['__test_user_setting']['intropage_default_dashboard'] = '4';

		try {
			expect(intropage_session_dashboard_id(51))->toBe(4);
		} finally {
			unset($GLOBALS['__test_user_setting']['intropage_default_dashboard']);
		}
	});

	it('creates the default dashboard for a user without one', function () {
		$GLOBALS['__test_query'] = fn ($kind, $sql, $params) => null;

		expect(intropage_session_dashboard_id(51))->toBe(1);

		$insert = intropage_actions_writes('INSERT IGNORE INTO plugin_intropage_dashboard');

		expect($insert)->toHaveCount(1)
			->and($insert[0]['params'])->toBe([51, 1, 'Default']);
	});

	it('places a favourite graph added before Intropage was opened on the first dashboard', function () {
		$_SESSION['sess_current_timespan'] = 5;
		$GLOBALS['__test_insert_id']       = 70;
		$GLOBALS['__test_query']           = function ($kind, $sql, $params) {
			if (strpos($sql, 'SELECT MIN(dashboard_id)') !== false) {
				return '2';
			}

			if (strpos($sql, 'SELECT COUNT(*)') !== false && strpos($sql, 'fav_graph_id = ?') !== false) {
				return '0';
			}

			return $kind === 'cell' ? '1' : [];
		};

		$GLOBALS['__test_request'] = ['intropage_action' => 'favgraph', 'graph_id' => '12'];

		intropage_actions();

		$placement = intropage_actions_writes('INSERT INTO plugin_intropage_panel_dashboard');

		expect($placement)->toHaveCount(1)
			->and($placement[0]['params'][2])->toBe(2);
	});

	it('removes a graph that is already a favourite and does not add it again', function () {
		$_SESSION['sess_current_timespan'] = 5;
		$_SESSION['dashboard_id']          = 2;
		$GLOBALS['__test_query']           = fn ($kind, $sql, $params) => $kind === 'cell' ? '1' : [];

		$GLOBALS['__test_request'] = ['intropage_action' => 'favgraph', 'graph_id' => '12'];

		intropage_actions();

		// The favourite's placements go with its row
		expect(intropage_actions_writes('DELETE pda'))->toHaveCount(1)
			->and(intropage_actions_writes('DELETE FROM plugin_intropage_panel_data')[0]['params'])->toBe([51, '12', 5])
			->and(intropage_actions_writes('INSERT INTO plugin_intropage_panel_data'))->toBe([])
			->and(intropage_actions_writes('INSERT INTO plugin_intropage_panel_dashboard'))->toBe([]);
	});

	it('replaces the last half hour favourite when a custom timespan is added again', function () {
		$_SESSION['sess_current_timespan'] = 0;
		$_SESSION['dashboard_id']          = 2;
		$GLOBALS['__test_query']           = fn ($kind, $sql, $params) => $kind === 'cell' ? '1' : [];

		$GLOBALS['__test_request'] = ['intropage_action' => 'favgraph', 'graph_id' => '12'];

		intropage_actions();

		expect(intropage_actions_writes('DELETE FROM plugin_intropage_panel_data')[0]['params'])->toBe([51, '12', 1])
			->and(intropage_actions_writes('INSERT INTO plugin_intropage_panel_data'))->toHaveCount(1);
	});

	it('warns that a zoomed or custom timespan is replaced and still adds the graph', function () {
		$_SESSION['sess_current_timespan'] = 0;
		$_SESSION['dashboard_id']          = 2;
		$GLOBALS['__test_query']           = fn ($kind, $sql, $params) => $kind === 'cell' ? '0' : [];

		$GLOBALS['__test_request'] = ['intropage_action' => 'favgraph', 'graph_id' => '12'];

		intropage_actions();

		$insert = intropage_actions_writes('INSERT INTO plugin_intropage_panel_data');

		// Cacti's include/global_constants.php: MESSAGE_LEVEL_WARN is 2
		expect($GLOBALS['__test_messages'])->toBe([['custom_error', 2]])
			->and($insert)->toHaveCount(1)
			->and($insert[0]['params'][2])->toBe(1);
	});
});

describe('default permissions for new users', function () {
	it('does not store defaults under user 0 when the new user has no id yet', function () {
		$save = intropage_user_admin_setup_sql_save(['id' => '0', 'username' => 'new']);

		expect($save['username'])->toBe('new')
			->and($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('grants the defaults to an existing user being saved', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, 'WHERE level = 1') !== false) {
				return [['panel_id' => 'top5_ping']];
			}

			if (strpos($sql, 'FROM plugin_intropage_user_group_auth') !== false) {
				return '0';
			}

			return $kind === 'cell' ? '1' : ($kind === 'row' ? ['user_id' => 52, 'permissions' => ''] : []);
		};

		intropage_user_admin_setup_sql_save(['id' => '52']);

		$update = intropage_actions_writes('SET permissions');

		expect($update[0]['params'])->toBe([json_encode(['top5_ping' => 'on', 'favourite_graph' => 'on']), 52]);
	});

	it('grants the defaults on the first dashboard view of a user without a permission row', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if ($kind === 'cell' && strpos($sql, 'SELECT COUNT(*)') !== false) {
				return '0';
			}

			if (strpos($sql, 'WHERE level = 1') !== false) {
				return [['panel_id' => 'top5_ping']];
			}

			return $kind === 'row' ? ['user_id' => 53, 'permissions' => ''] : [];
		};

		intropage_ensure_user_permission(53);

		expect(intropage_actions_writes('INSERT INTO plugin_intropage_user_auth')[0]['params'])->toBe([53, ''])
			->and(intropage_actions_writes('SET permissions'))->toHaveCount(1);
	});

	it('does not grant per-user defaults to a user whose group has a permission set', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if ($kind === 'cell' && strpos($sql, 'FROM plugin_intropage_user_group_auth') !== false) {
				expect($params)->toBe([55]);

				return '1';
			}

			if ($kind === 'cell' && strpos($sql, 'SELECT COUNT(*)') !== false) {
				return '0';
			}

			if (strpos($sql, 'WHERE level = 1') !== false) {
				return [['panel_id' => 'top5_ping']];
			}

			return $kind === 'row' ? ['user_id' => 55, 'permissions' => ''] : [];
		};

		intropage_ensure_user_permission(55);

		expect(intropage_actions_writes('INSERT INTO plugin_intropage_user_auth'))->toHaveCount(1)
			->and(intropage_actions_writes('SET permissions'))->toBe([]);
	});

	it('treats a group saved with every panel unticked as managing its users', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM plugin_intropage_user_group_auth') !== false) {
				expect($sql)->toContain('ga.permissions IS NOT NULL')
					->and($sql)->toContain("ga.permissions != ''")
					->and($sql)->not->toContain('"on"');

				// one group row saved as {"top5_ping":""}
				return '1';
			}

			if (strpos($sql, 'WHERE level = 1') !== false) {
				return [['panel_id' => 'top5_ping']];
			}

			return $kind === 'row' ? ['user_id' => 57, 'permissions' => ''] : '1';
		};

		intropage_ensure_user_permission(57);

		expect(intropage_actions_writes('SET permissions'))->toBe([]);
	});

	it('keeps the permissions an administrator saved, even all off', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM plugin_intropage_user_group_auth') !== false) {
				return '0';
			}

			return $kind === 'row' ? ['user_id' => 54, 'permissions' => '{"top5_ping":""}'] : '1';
		};

		intropage_ensure_user_permission(54);
		intropage_ensure_user_permission(0);

		expect(intropage_actions_writes('plugin_intropage_user_auth'))->toBe([]);
	});

	it('grants the defaults to a user whose row was created empty', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, 'WHERE level = 1') !== false) {
				return [['panel_id' => 'top5_ping']];
			}

			if (strpos($sql, 'FROM plugin_intropage_user_group_auth') !== false) {
				expect($sql)->toContain("ga.permissions != ''");

				return '0';
			}

			return $kind === 'row' ? ['user_id' => 56, 'permissions' => ''] : '1';
		};

		intropage_ensure_user_permission(56);

		expect(intropage_actions_writes('INSERT INTO plugin_intropage_user_auth'))->toBe([])
			->and(intropage_actions_writes('SET permissions'))->toHaveCount(1);
	});
});
