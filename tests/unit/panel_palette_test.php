<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The panel palette lists only the panels a user may add, grouped by panel
 * category, and adds them through the same permission-checked add request as
 * the Panels menu. Resizing a panel by its edge saves a width for that
 * placement only. User ids are unique per test because is_panel_allowed()
 * caches the resolved permissions per user.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/database.php';

/**
 * Scripts the queries the palette, the Panels menu and the add request make.
 *
 * @param array $panels  Rows the addable-panel query returns.
 * @param array $uniqids panel_id => panel data row id ('' when none).
 * @param array $perms   panel_id => 'on' permissions stored for the user.
 * @param array $rows    panel data row id => panel_id, for the add request.
 *
 * @return void
 */
function palette_fixture(array $panels, array $uniqids, array $perms, array $rows = []): void {
	$GLOBALS['__test_enabled_plugins'] = ['intropage' => true];
	$GLOBALS['__test_tables']          = ['plugin_intropage_panel_registration' => true];

	$GLOBALS['__test_query'] = function ($kind, $sql, $params) use ($panels, $uniqids, $perms, $rows) {
		if ($kind === 'assoc') {
			if (strpos($sql, 'DISTINCT') !== false && strpos($sql, 'plugin_intropage_panel_definition') !== false) {
				return $panels;
			}

			if (strpos($sql, 'SELECT panel_id, plugin') !== false) {
				return array_map(static fn ($p) => ['panel_id' => $p['panel_id'], 'plugin' => 'intropage'], $panels);
			}

			return [];
		}

		if (strpos($sql, 'plugin_intropage_user_auth') !== false) {
			return json_encode($perms);
		}

		if ($kind === 'cell' && strpos($sql, 'SELECT id') !== false && strpos($sql, 'FROM plugin_intropage_panel_data') !== false) {
			return $uniqids[$params[1]] ?? '';
		}

		if ($kind === 'cell' && strpos($sql, 'SELECT panel_id') !== false && strpos($sql, 'FROM plugin_intropage_panel_data') !== false) {
			return $rows[$params[0]] ?? '';
		}

		return $kind === 'cell' ? '' : [];
	};
}

/**
 * Returns the writes recorded by the db stubs whose SQL holds a string.
 *
 * @param string $needle Text the SQL must contain.
 *
 * @return array The matching recorded calls.
 */
function palette_writes(string $needle): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], $needle) !== false));
}

beforeEach(function () {
	$GLOBALS['__test_db_calls'] = [];
	$GLOBALS['__test_request']  = [];
	$GLOBALS['__test_columns']  = [];
	$GLOBALS['__test_saves']    = [];

	$_SESSION['dashboard_id'] = 1;

	$GLOBALS['intropage_panel_library_stale'] = true;
	unset($GLOBALS['intropage_panel_sources'], $GLOBALS['intropage_disabled_panels']);
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__test_tables'], $GLOBALS['__test_enabled_plugins'], $GLOBALS['__test_insert_id']);

	$GLOBALS['__test_columns'] = [];
	$GLOBALS['__test_request'] = [];
});

describe('the addable panels', function () {
	it('lists each panel with the value the add request posts and its permission', function () {
		$_SESSION['sess_user_id'] = 5101;

		palette_fixture(
			[
				['panel_id' => 'alert_host', 'name' => 'Host alerts'],
				['panel_id' => 'analyse_db', 'name' => 'Database Checks'],
				['panel_id' => 'admin_alert', 'name' => 'Admin alert'],
			],
			['alert_host' => '7', 'analyse_db' => ''],
			['alert_host' => 'on']
		);

		$panels = intropage_addable_panels(1);

		expect(array_column($panels, 'panel_id'))->toBe(['analyse_db', 'alert_host'])
			->and(array_column($panels, 'value'))->toBe(['analyse_db', '7'])
			->and(array_column($panels, 'allowed'))->toBe([false, true])
			->and($panels[1]['name'])->toBe('Core - Host alerts');
	});
});

describe('the panel palette', function () {
	it('offers only the panels the user may add, grouped by category', function () {
		$_SESSION['sess_user_id'] = 5102;

		palette_fixture(
			[
				['panel_id' => 'alert_host', 'name' => 'Host alerts'],
				['panel_id' => 'top5_ping', 'name' => 'Bottom Ping'],
				['panel_id' => 'analyse_db', 'name' => 'Database Checks'],
			],
			['alert_host' => '7', 'top5_ping' => '', 'analyse_db' => '9'],
			['alert_host' => 'on', 'top5_ping' => 'on']
		);

		$html = intropage_panel_palette(1);

		expect($html)->toContain("<aside id='intropage_palette' class='intropage_palette' aria-labelledby='intropage_palette_title' hidden='hidden'>")
			->and($html)->toContain("<button type='button' class='intropage_palette_item' draggable='true' data-panel='7'")
			->and($html)->toContain("data-panel='top5_ping'")
			->and($html)->toContain("<span class='intropage_palette_name'>Core - Host alerts</span>")
			->and($html)->not->toContain('Database Checks')
			->and($html)->not->toContain("data-panel='9'")
			->and($html)->toContain("<p class='intropage_palette_empty' hidden='hidden'>");

		// one heading per category, each holding its own panels
		expect(substr_count($html, "<section class='intropage_palette_group'>"))->toBe(2);
		expect(strpos($html, 'Core - Host alerts'))->toBeLessThan(strpos($html, "data-panel='top5_ping'"));
	});

	it('says there is nothing to add when every panel is placed or refused', function () {
		$_SESSION['sess_user_id'] = 5103;

		palette_fixture([['panel_id' => 'analyse_db', 'name' => 'Database Checks']], ['analyse_db' => '9'], []);

		$html = intropage_panel_palette(1);

		expect($html)->not->toContain('intropage_palette_item')
			->and($html)->toContain("<p class='intropage_palette_empty'>No panels to add</p>");
	});

	it('escapes the panel names, descriptions and values it prints', function () {
		$_SESSION['sess_user_id'] = 5104;

		palette_fixture([['panel_id' => 'alert_host', 'name' => '<b>Host</b> "alerts"']], ['alert_host' => "7'x"], ['alert_host' => 'on']);

		$html = intropage_panel_palette(1);

		expect($html)->toContain('Core - &lt;b&gt;Host&lt;/b&gt; &quot;alerts&quot;')
			->and($html)->toContain("data-panel='7&apos;x'")
			->and($html)->not->toContain('<b>Host</b>');
	});

	it('opens from a toolbar button tied to the drawer', function () {
		expect(intropage_panel_palette_button())->toContain("id='intropage_palette_open' role='button' aria-controls='intropage_palette' aria-expanded='false'");
	});

	it('serves the palette as a read-only request', function () {
		expect(file_get_contents(__DIR__ . '/../../includes/functions.php'))
			->toContain("['addpanelselect', 'filterbar', 'palette']");
	});
});

describe('adding a panel from the palette', function () {
	it('refuses a palette value the user has no permission for', function () {
		$_SESSION['sess_user_id'] = 5105;

		palette_fixture([], [], ['alert_host' => 'on'], [9 => 'analyse_db']);
		$GLOBALS['__test_request'] = ['intropage_addpanel' => '9', 'dashboard_id' => '1'];

		expect(intropage_action_add_panel())->toBe(0)
			->and(palette_writes('INSERT INTO plugin_intropage_panel_dashboard'))->toBe([]);
	});

	it('refuses to create a panel by name without permission', function () {
		$_SESSION['sess_user_id'] = 5106;

		palette_fixture([], [], ['alert_host' => 'on']);
		$GLOBALS['__test_request'] = ['intropage_addpanel' => 'analyse_db', 'dashboard_id' => '1'];

		expect(intropage_action_add_panel())->toBe(0)
			->and($GLOBALS['__test_saves'])->toBe([]);
	});

	it('adds a palette value the user has permission for', function () {
		$_SESSION['sess_user_id'] = 5107;

		palette_fixture([], [], ['alert_host' => 'on'], [7 => 'alert_host']);
		$GLOBALS['__test_request'] = ['intropage_addpanel' => '7', 'dashboard_id' => '1'];

		intropage_action_add_panel();

		expect(palette_writes('INSERT INTO plugin_intropage_panel_dashboard')[0]['params'])->toBe(['7', 5107, '1', null, null, '7']);
	});
});

describe('panel width by edge resize', function () {
	beforeEach(function () {
		$_SESSION['sess_user_id'] = 41;
	});

	it('keeps the definition width until the placement has its own', function () {
		$GLOBALS['__test_columns'] = ['plugin_intropage_panel_dashboard.width' => true];
		$GLOBALS['__test_query']   = function ($kind, $sql, $params) {
			if (strpos($sql, 'SELECT width') !== false) {
				return ['7' => 'full-panel', '8' => null, '9' => 'huge'][$params[0]];
			}

			return '';
		};

		expect(intropage_placement_width(7, 41, 2, 'quarter-panel'))->toBe('full-panel')
			->and(intropage_placement_width(8, 41, 2, 'half-panel'))->toBe('half-panel')
			->and(intropage_placement_width(9, 41, 2, 'half-panel'))->toBe('half-panel');
	});

	it('uses the definition width before the upgrade adds the column', function () {
		$GLOBALS['__test_query'] = function () {
			throw new RuntimeException('no query expected');
		};

		expect(intropage_placement_width(7, 41, 2, 'half-panel'))->toBe('half-panel');
	});

	it('saves a width for the user\'s own placement on the posted dashboard', function () {
		$GLOBALS['__test_columns'] = ['plugin_intropage_panel_dashboard.width' => true];
		$GLOBALS['__test_request'] = ['intropage_action' => 'width_full', 'panel_id' => '7', 'dashboard_id' => '4'];

		intropage_actions();

		$update = palette_writes('UPDATE plugin_intropage_panel_dashboard');

		expect($update)->toHaveCount(1)
			->and($update[0]['sql'])->toContain('SET width = ?')
			->and($update[0]['sql'])->toContain('WHERE user_id = ?')
			->and($update[0]['params'])->toBe(['full-panel', 41, '7', 4]);
	});

	it('refuses a width it does not offer, and any width before the upgrade', function () {
		$GLOBALS['__test_columns'] = ['plugin_intropage_panel_dashboard.width' => true];

		expect(intropage_resize_placement_width(7, 41, 2, 'huge'))->toBeFalse();

		$GLOBALS['__test_columns'] = [];

		expect(intropage_resize_placement_width(7, 41, 2, 'half'))->toBeFalse()
			->and($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('sizes the panel shell with the width on that dashboard', function () {
		$GLOBALS['__test_columns'] = ['plugin_intropage_panel_dashboard.width' => true];
		$GLOBALS['__test_query']   = function ($kind, $sql, $params) {
			if (strpos($sql, 'SELECT width') !== false) {
				return 'full-panel';
			}

			if (strpos($sql, 'COALESCE(pda.height, pd.height)') !== false) {
				return 'double';
			}

			if (strpos($sql, 'SELECT panel_id') !== false && strpos($sql, 'FROM plugin_intropage_panel_data') !== false) {
				return $kind === 'row' ? ['panel_id' => 'alert_host'] : 'alert_host';
			}

			return $kind === 'assoc' ? [] : '';
		};

		ob_start();
		intropage_create_panel(7, 2);
		$html = ob_get_clean();

		expect($html)->toContain('id="panel_7" class="panel_2_full grid_item"');
	});

	it('copies the widths of a shared dashboard', function () {
		$GLOBALS['__test_columns']   = ['plugin_intropage_panel_dashboard.width' => true];
		$GLOBALS['__test_insert_id'] = 90;
		$GLOBALS['__test_query']     = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM plugin_intropage_panel_dashboard') !== false) {
				expect($sql)->toContain('pda.width');

				return [
					['panel_id' => '30', 'priority' => '1', 'height' => null, 'width' => 'half-panel', 'panel_name' => 'alert_host', 'owner_id' => '0'],
					['panel_id' => '31', 'priority' => '2', 'height' => null, 'width' => 'full-panel', 'panel_name' => 'alert_host', 'owner_id' => '12'],
					['panel_id' => '32', 'priority' => '3', 'height' => null, 'width' => null, 'panel_name' => 'alert_host', 'owner_id' => '0'],
				];
			}

			if (strpos($sql, 'FROM plugin_intropage_user_auth') !== false) {
				return json_encode(['alert_host' => 'on']);
			}

			return $kind === 'assoc' ? [] : '';
		};

		intropage_copy_dashboard_panels(12, 5, 41, 3);

		expect(array_column(palette_writes('SET width = ?'), 'params'))->toBe([
			['half-panel', 41, '30', 3],
			['full-panel', 41, 90, 3],
		]);
	});

	it('copies no width before the upgrade adds the column', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM plugin_intropage_panel_dashboard') !== false) {
				expect($sql)->toContain('NULL AS width');

				return [['panel_id' => '30', 'priority' => '1', 'height' => null, 'width' => null, 'panel_name' => 'alert_host', 'owner_id' => '0']];
			}

			if (strpos($sql, 'FROM plugin_intropage_user_auth') !== false) {
				return json_encode(['alert_host' => 'on']);
			}

			return $kind === 'assoc' ? [] : '';
		};

		intropage_copy_dashboard_panels(12, 5, 41, 3);

		expect(palette_writes('SET width = ?'))->toBe([])
			->and(palette_writes('INSERT INTO plugin_intropage_panel_dashboard'))->toHaveCount(1);
	});
});

describe('the placement width column', function () {
	it('is a nullable column on the placements', function () {
		expect(intropage_placement_width_column())->toBe(['name' => 'width', 'type' => 'varchar(20)', 'NULL' => true]);
	});

	it('is added by a self-guarded upgrade step', function () {
		$GLOBALS['__test_tables'] = ['plugin_intropage_panel_dashboard' => true];

		intropage_upgrade_placement_width();

		$GLOBALS['__test_columns'] = ['plugin_intropage_panel_dashboard.width' => true];

		intropage_upgrade_placement_width();

		$GLOBALS['__test_tables'] = [];

		intropage_upgrade_placement_width();

		expect($GLOBALS['__test_db_calls'])->toBe([]);
		expect(file_get_contents(__DIR__ . '/../../includes/database.php'))
			->toContain('$data[\'columns\'][] = intropage_placement_width_column();')
			->toContain("\tintropage_upgrade_placement_width();\n");
	});
});
