<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The Network Command dashboard preset and the registration of library panels
 * that have no definition row yet.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/command.php';

/**
 * Scripts the queries the preset makes. $allowed lists the panels the user may
 * see; $dashboards is how many dashboards the user already has.
 */
function command_dashboard_fixture(array $allowed, int $dashboards): void {
	$GLOBALS['__test_query'] = function ($kind, $sql, $params) use ($allowed, $dashboards) {
		if (strpos($sql, 'FROM plugin_intropage_user_auth') !== false) {
			return json_encode(array_fill_keys($allowed, 'on'));
		}

		if (strpos($sql, 'COUNT(*)') !== false && strpos($sql, 'FROM plugin_intropage_dashboard') !== false) {
			return (string) $dashboards;
		}

		if (strpos($sql, 'MAX(dashboard_id)') !== false) {
			return (string) ($dashboards + 1);
		}

		if (strpos($sql, 'FROM plugin_intropage_panel_definition') !== false) {
			$panels = register_command();
			$id     = $params[0] ?? '';

			return isset($panels[$id]) ? array_merge($panels[$id], ['panel_id' => $id]) : [];
		}

		// get_panel() reads back the row the preset just saved
		if (strpos($sql, 'FROM plugin_intropage_panel_data') !== false && strpos($sql, 'WHERE id = ?') !== false) {
			$saved = end($GLOBALS['__test_saves']);

			return ['id' => $params[0], 'panel_id' => $saved['row']['panel_id'], 'user_id' => $saved['row']['user_id'],
				'ts'        => 0, 'refresh_interval' => 300, 'trend_interval' => 300, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'];
		}

		return $kind === 'assoc' || $kind === 'row' ? [] : '';
	};
}

function command_dashboard_inserts(): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'INSERT INTO plugin_intropage_panel_dashboard') !== false));
}

beforeEach(function () {
	$GLOBALS['__test_db_calls']     = [];
	$GLOBALS['__test_saves']        = [];
	$GLOBALS['__test_config']       = [];
	$GLOBALS['__test_simple_perms'] = true;
	$GLOBALS['config']['is_web']    = true;
	$GLOBALS['__test_insert_id']    = 40;
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__test_insert_id']);
});

it('adds a Network Command dashboard with the allowed panels in preset order', function () {
	// is_panel_allowed() caches permissions by user for the life of this worker.
	$user_id                  = 73001;
	$_SESSION['sess_user_id'] = $user_id;

	$allowed = array_diff(command_preset_panels(), ['command_collectors']);

	command_dashboard_fixture($allowed, 2);

	expect(intropage_add_command_dashboard())->toBe(3);

	$dashboard = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'INSERT INTO plugin_intropage_dashboard') !== false));

	expect($dashboard)->toHaveCount(1)
		->and($dashboard[0]['params'])->toBe([$user_id, 3, 'Network Command'])
		->and(array_column(array_column($GLOBALS['__test_saves'], 'row'), 'panel_id'))->toBe(array_values($allowed))
		->and(array_column(command_dashboard_inserts(), 'params'))->toBe([
			[40, $user_id, 3, 7, null, 40], [40, $user_id, 3, 6, null, 40], [40, $user_id, 3, 5, null, 40], [40, $user_id, 3, 4, null, 40], [40, $user_id, 3, 3, null, 40], [40, $user_id, 3, 2, null, 40],
		]);

	// each panel is filled at once rather than at the next poll
	$filled = array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'SET data = ?') !== false);

	expect(count($filled))->toBe(6);
});

it('refuses a tenth dashboard', function () {
	$_SESSION['sess_user_id'] = 302;

	command_dashboard_fixture(command_preset_panels(), 9);

	expect(intropage_add_command_dashboard())->toBe(0)
		->and($GLOBALS['__test_saves'])->toBe([])
		->and(command_dashboard_inserts())->toBe([]);
});

it('does not create panel data for an unknown or forbidden panel', function () {
	$_SESSION['sess_user_id'] = 303;

	command_dashboard_fixture(['command_latency'], 1);

	expect(intropage_create_panel_data('command_availability'))->toBe(0)
		->and(intropage_create_panel_data('no_such_panel'))->toBe(0)
		->and(intropage_create_panel_data('command_latency'))->toBe(40)
		->and($GLOBALS['__test_saves'][0]['row']['user_id'])->toBe(303);
});

it('registers only library panels that have no definition row', function () {
	$GLOBALS['__test_query'] = fn ($kind, $sql) => strpos($sql, 'FROM plugin_intropage_panel_definition') !== false ? [['panel_id' => 'command_latency']] : [];

	$library = register_command();

	expect(intropage_register_new_panels($library))->toBe(6);

	$upsert = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'INSERT INTO plugin_intropage_panel_definition') !== false));

	expect($upsert)->toHaveCount(1)
		->and($upsert[0]['params'])->not->toContain('command_latency')
		->and($upsert[0]['params'])->toContain('command_site_map');

	$GLOBALS['__test_db_calls'] = [];
	$GLOBALS['__test_query']    = fn ($kind, $sql) => array_map(fn ($id) => ['panel_id' => $id], array_keys($library));

	expect(intropage_register_new_panels($library))->toBe(0)
		->and(array_column($GLOBALS['__test_db_calls'], 'fn'))->toBe(['db_fetch_assoc']);
});

it('syncs new panel definitions on upgrade and on every poll', function () {
	expect(plugin_test_read_source('includes/database.php'))->toMatch('/\$panels = initialize_panel_library\(\);\s+update_registered_panels\(\$panels\);\s+api_plugin_register_hook/')
		->and(plugin_test_read_source('poller_intropage.php'))->toContain('intropage_register_new_panels($panels);');
});

it('offers the preset in the dashboard actions while there is room for a dashboard', function () {
	$source = plugin_test_read_source('display.php');

	expect($source)->toMatch('/if \(\$number_of_dashboards < 9\) \{[^}]*addcommand_1/');
});

it('leaves the dashboard unchanged when the Actions entry finds no room', function () {
	$_SESSION['sess_user_id'] = 304;
	$_SESSION['dashboard_id'] = 1;

	command_dashboard_fixture(command_preset_panels(), 9);

	$GLOBALS['__test_request'] = ['intropage_action' => 'addcommand_1'];

	intropage_actions();

	expect($_SESSION['dashboard_id'])->toBe(1)
		->and(command_dashboard_inserts())->toBe([]);
});

it('offers the Incident Source setting with Automatic as the default', function () {
	intropage_test_load(__DIR__ . '/../../includes/variables.php');

	$source = $GLOBALS['intropage_settings']['intropage_command_incident_source'] ?? null;

	expect($source)->not->toBeNull()
		->and($source['default'])->toBe('auto')
		->and(array_keys($source['array']))->toBe(['auto', 'thold', 'hosts']);
});

it('adds no plain dashboard when the Actions entry carries no number', function () {
	$_SESSION['sess_user_id'] = 305;

	command_dashboard_fixture([], 1);

	$GLOBALS['__test_request'] = ['intropage_action' => 'addpage'];

	intropage_actions();

	$created = array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'INSERT INTO plugin_intropage_dashboard') !== false);

	expect($created)->toBe([]);
});
