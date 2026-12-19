<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Schema steps that must be safe to repeat: the install on a database that
 * still holds the plugin tables, the 3.0.0 primary key step, the default of
 * last_trend_update, and the one-time legacy include/ cleanup.
 */

require_once __DIR__ . '/../../setup.php';
require_once __DIR__ . '/../../includes/database.php';

beforeEach(function () {
	$GLOBALS['__test_db_calls']        = [];
	$GLOBALS['__test_created_tables']  = [];
	$GLOBALS['__test_indexes']         = [];
	$GLOBALS['__test_config']          = [];
	$GLOBALS['__test_fetch_row']       = [];
	$GLOBALS['__test_cacti_log']       = [];
	unset($GLOBALS['__test_query']);
});

/**
 * Returns the SQL of every recorded write that contains a fragment.
 *
 * @param string $fragment The text to look for.
 *
 * @return array The matching SQL statements.
 */
function intropage_schema_writes(string $fragment): array {
	return array_values(array_filter(array_column($GLOBALS['__test_db_calls'], 'sql'), function ($sql) use ($fragment) {
		return strpos($sql, $fragment) !== false;
	}));
}

describe('intropage_initialize_database', function () {
	it('declares the dashboard key with the table instead of adding it afterwards', function () {
		$_SESSION['sess_user_id'] = 1;

		intropage_initialize_database();

		$tables = $GLOBALS['__test_created_tables'];

		expect($tables['plugin_intropage_dashboard']['primary'])->toBe('user_id`, `dashboard_id')
			->and(intropage_schema_writes('ADD PRIMARY KEY'))->toBe([]);

		$columns = array_column($tables['plugin_intropage_panel_data']['columns'], null, 'name');

		expect($columns['last_trend_update']['default'])->toBe('CURRENT_TIMESTAMP');
	});
});

describe('intropage_upgrade_last_trend_update_default', function () {
	it('adds the default when the column has none', function () {
		$GLOBALS['__test_fetch_row'] = ['Field' => 'last_trend_update', 'Default' => null];

		intropage_upgrade_last_trend_update_default();

		expect(intropage_schema_writes('MODIFY COLUMN last_trend_update'))->toHaveCount(1);
	});

	it('leaves a column that has a default, or a missing column, alone', function () {
		$GLOBALS['__test_fetch_row'] = ['Field' => 'last_trend_update', 'Default' => 'current_timestamp()'];

		intropage_upgrade_last_trend_update_default();

		$GLOBALS['__test_fetch_row'] = [];

		intropage_upgrade_last_trend_update_default();

		expect($GLOBALS['__test_db_calls'])->toBe([]);
	});
});

describe('intropage_config_arrays legacy include cleanup', function () {
	it('runs the cleanup once and then skips it', function () {
		global $menu, $menu_glyphs;

		$menu        = [];
		$menu_glyphs = [];

		$base = sys_get_temp_dir() . '/intropage-legacy-once-' . uniqid();
		mkdir($base . '/plugins/intropage', 0777, true);

		$restore                        = $GLOBALS['config']['base_path'];
		$GLOBALS['config']['base_path'] = $base;

		try {
			intropage_config_arrays();

			expect(intropage_schema_writes('UPDATE plugin_hooks'))->toHaveCount(1)
				->and($GLOBALS['__test_config']['intropage_legacy_include_checked'])->toBe('on');

			$GLOBALS['__test_db_calls'] = [];

			intropage_config_arrays();

			expect(intropage_schema_writes('UPDATE plugin_hooks'))->toBe([]);
		} finally {
			$GLOBALS['config']['base_path'] = $restore;
		}
	});
});

describe('upgrade from 3.0.0', function () {
	/**
	 * Runs the upgrade from 3.0.0 against a throwaway plugin tree, since the
	 * upgrade also prunes files below base_path.
	 *
	 * @return void
	 */
	$upgrade = function (): void {
		$base   = sys_get_temp_dir() . '/intropage-schema-' . uniqid();
		$plugin = $base . '/plugins/intropage';
		$real   = realpath(__DIR__ . '/../..');

		mkdir($plugin, 0777, true);
		copy($real . '/INFO', $plugin . '/INFO');
		file_put_contents($plugin . '/manifest.json', json_encode(['tombstones' => [], 'expected' => [], 'whitelist' => []]));
		symlink($real . '/includes', $plugin . '/includes');
		symlink($real . '/panellib', $plugin . '/panellib');

		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, 'SELECT version FROM plugin_config') !== false) {
				return '3.0.0';
			}

			return $kind === 'assoc' ? [] : '';
		};

		$restore                        = $GLOBALS['config']['base_path'];
		$GLOBALS['config']['base_path'] = $base;

		try {
			intropage_upgrade_database();
		} finally {
			$GLOBALS['config']['base_path'] = $restore;
			unset($GLOBALS['__test_query']);
		}
	};

	it('adds the placement primary key when it is missing', function () use ($upgrade) {
		$upgrade();

		expect(intropage_schema_writes('ADD PRIMARY KEY (panel_id, user_id, dashboard_id)'))->toHaveCount(1);
	});

	it('does not add the placement primary key again', function () use ($upgrade) {
		$GLOBALS['__test_indexes'] = ['plugin_intropage_panel_dashboard.PRIMARY' => true];

		$upgrade();

		expect(intropage_schema_writes('ADD PRIMARY KEY'))->toBe([]);
	});
});
