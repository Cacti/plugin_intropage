<?php
/* vim: ts=4
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group, Inc.                           |
 | Copyright (C) 2004-2025 Petr Macek                                      |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 |                                                                         |
 | This program is distributed in the hope that it will be useful,         |
 | but WITHOUT ANY WARRANTY; without even the implied warranty of          |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the           |
 | GNU General Public License for more details.                            |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | This code is designed, written, and maintained by the Cacti Group. See  |
 | about.php and/or the AUTHORS file for specific developer information.   |
 +-------------------------------------------------------------------------+
 | https://github.com/xmacan/                                              |
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/**
 * Reverts plugin-related user login-option restrictions, removes this
 * plugin's stored settings, and drops all of its database tables.
 * Called from setup.php's uninstall hook.
 *
 * @return void
 */
function intropage_drop_database(): void {
	db_execute('UPDATE user_auth SET login_opts = 1 WHERE login_opts > 3');
	db_execute("DELETE FROM settings WHERE name LIKE 'intropage_%'");
	db_execute('DROP TABLE IF EXISTS plugin_intropage_panel_definition');
	db_execute('DROP TABLE IF EXISTS plugin_intropage_panel_data');
	db_execute('DROP TABLE IF EXISTS plugin_intropage_panel_dashboard');
	db_execute('DROP TABLE IF EXISTS plugin_intropage_trends');
	db_execute('DROP TABLE IF EXISTS plugin_intropage_user_auth');
	db_execute('DROP TABLE IF EXISTS plugin_intropage_dashboard');
	db_execute('DROP TABLE IF EXISTS plugin_intropage_user_group_auth');
	db_execute('DROP TABLE IF EXISTS plugin_intropage_panel_registration');
	db_execute('DROP TABLE IF EXISTS plugin_intropage_dashboard_filter');
	db_execute('DROP TABLE IF EXISTS plugin_intropage_panel_render_cache');
}

/**
 * Creates the plugin_intropage_panel_render_cache table, which keeps transient
 * panel renders (at a dashboard's own height or with an active filter) per
 * panel data row, height and filter values, so a reload within the panel's
 * refresh interval reuses the render. A no-op when the table exists, so the
 * install and the upgrade path both call it.
 *
 * @return void
 */
function intropage_create_panel_render_cache_table(): void {
	$data              = [];
	$data['columns'][] = ['name' => 'panel_data_id', 'type' => 'int(11)', 'NULL' => false];
	$data['columns'][] = ['name' => 'height', 'type' => 'varchar(10)', 'NULL' => false];
	$data['columns'][] = ['name' => 'vars_hash', 'type' => 'char(64)', 'NULL' => false];
	$data['columns'][] = ['name' => 'data', 'type' => 'mediumtext', 'NULL' => true];
	$data['columns'][] = ['name' => 'alarm', 'type' => 'varchar(10)', 'NULL' => false, 'default' => 'grey'];
	$data['columns'][] = ['name' => 'rendered_at', 'type' => 'timestamp', 'NULL' => false, 'default' => 'CURRENT_TIMESTAMP'];
	$data['type']      = 'InnoDB';
	$data['primary']   = 'panel_data_id`, `height`, `vars_hash';
	$data['comment']   = 'Transient panel renders per height and filter values';
	api_plugin_db_table_create('intropage', 'plugin_intropage_panel_render_cache', $data);
}

/**
 * Creates the plugin_intropage_dashboard_filter table holding each user's
 * saved dashboard filter values (e.g. the Site multi-select), one row per
 * user, dashboard and filter name.
 *
 * @return void
 */
function intropage_create_dashboard_filter_table(): void {
	$data              = [];
	$data['columns'][] = ['name' => 'user_id', 'type' => 'int(11)', 'NULL' => false];
	$data['columns'][] = ['name' => 'dashboard_id', 'type' => 'int(11)', 'NULL' => false];
	$data['columns'][] = ['name' => 'name', 'type' => 'varchar(64)', 'NULL' => false];
	$data['columns'][] = ['name' => 'value', 'type' => 'text', 'NULL' => false];
	$data['type']      = 'InnoDB';
	$data['primary']   = 'user_id`, `dashboard_id`, `name';
	$data['comment']   = 'Dashboard filter values per user';
	api_plugin_db_table_create('intropage', 'plugin_intropage_dashboard_filter', $data);
}

/**
 * Schema step for the dashboard filters: widens the panel data column to
 * MEDIUMTEXT so larger rendered panels fit, then creates the dashboard filter
 * table. Idempotent; intropage_upgrade_database() runs it whenever the filter
 * table is missing, so it does not depend on a version bump. The column is
 * changed first so an existing table implies both changes are in place.
 *
 * @return void
 */
function intropage_upgrade_panel_filters(): void {
	if (db_table_exists('plugin_intropage_panel_data')) {
		db_execute('ALTER TABLE plugin_intropage_panel_data
			MODIFY COLUMN `data` MEDIUMTEXT NULL');
	}

	intropage_create_dashboard_filter_table();
}

/**
 * Creates the plugin_intropage_panel_registration table used to store
 * dashboard panels published by third-party plugins through the panel
 * registration API (intropage_register_panel() et al.). Factored out so both
 * the fresh install path and the upgrade path can create it identically.
 *
 * @return void
 */
function intropage_create_panel_registration_table(): void {
	$data              = [];
	$data['columns'][] = ['name' => 'panel_id', 'type' => 'varchar(50)', 'NULL' => false];
	$data['columns'][] = ['name' => 'plugin', 'type' => 'varchar(64)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'name', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'description', 'type' => 'varchar(200)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'class', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'level', 'type' => 'tinyint', 'unsigned' => true, 'NULL' => false, 'default' => 1];
	$data['columns'][] = ['name' => 'priority', 'type' => 'tinyint', 'unsigned' => true, 'NULL' => false, 'default' => 50];
	$data['columns'][] = ['name' => 'alarm', 'type' => 'varchar(10)', 'NULL' => false, 'default' => 'grey'];
	$data['columns'][] = ['name' => 'width', 'type' => 'varchar(20)', 'NULL' => false, 'default' => 'quarter-panel'];
	$data['columns'][] = ['name' => 'height', 'type' => "enum('normal','double','triple')", 'NULL' => false, 'default' => 'normal'];
	$data['columns'][] = ['name' => 'height_fixed', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => 0];
	$data['columns'][] = ['name' => 'force', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => 1];
	$data['columns'][] = ['name' => 'requires', 'type' => 'varchar(128)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'include_file', 'type' => 'varchar(255)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'update_func', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'details_func', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'trends_func', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'refresh', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => 3600];
	$data['columns'][] = ['name' => 'trefresh', 'type' => 'int(10)', 'unsigned' => true, 'NULL' => false, 'default' => 3600];
	$data['columns'][] = ['name' => 'request_vars', 'type' => 'text', 'NULL' => true];
	$data['columns'][] = ['name' => 'enabled', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => 1];
	$data['columns'][] = ['name' => 'registered', 'type' => 'timestamp', 'NULL' => false, 'default' => 'CURRENT_TIMESTAMP'];
	$data['columns'][] = ['name' => 'last_updated', 'type' => 'timestamp', 'NULL' => false, 'default' => 'CURRENT_TIMESTAMP'];
	$data['type']      = 'InnoDB';
	$data['primary']   = 'panel_id';
	$data['keys'][]    = ['name' => 'plugin', 'columns' => 'plugin'];
	$data['comment']   = 'Third-party plugin dashboard panel registrations';
	api_plugin_db_table_create('intropage', 'plugin_intropage_panel_registration', $data);
}

/**
 * Describes the per-dashboard height column of
 * plugin_intropage_panel_dashboard. NULL means the placement inherits the
 * height stored on the panel's plugin_intropage_panel_data row.
 *
 * @return array The column definition for the plugin table API.
 */
function intropage_placement_height_column(): array {
	return ['name' => 'height', 'type' => "enum('normal','double','triple')", 'NULL' => true];
}

/**
 * Describes the per-dashboard width column of
 * plugin_intropage_panel_dashboard: 'quarter-panel', 'half-panel' or
 * 'full-panel', set when the user resizes a panel by its edge. NULL means the
 * placement uses the width of the panel's definition.
 *
 * @return array The column definition for the plugin table API.
 */
function intropage_placement_width_column(): array {
	return ['name' => 'width', 'type' => 'varchar(20)', 'NULL' => true];
}

/**
 * Upgrade step for per-dashboard panel widths: adds the width column to
 * plugin_intropage_panel_dashboard. A no-op once the column exists or when
 * the table is missing.
 *
 * @return void
 */
function intropage_upgrade_placement_width(): void {
	if (!db_table_exists('plugin_intropage_panel_dashboard') || db_column_exists('plugin_intropage_panel_dashboard', 'width')) {
		return;
	}

	api_plugin_db_add_column('intropage', 'plugin_intropage_panel_dashboard', intropage_placement_width_column());
}

/**
 * Upgrade step for per-dashboard layouts: adds the height column to
 * plugin_intropage_panel_dashboard and seeds every existing placement with
 * the height of its panel data row, and with the panel's priority where the
 * placement was never ordered. Placements already ordered keep their order.
 * A no-op once the column exists.
 *
 * @return void
 */
function intropage_upgrade_layouts_per_dashboard(): void {
	if (!db_table_exists('plugin_intropage_panel_dashboard') || db_column_exists('plugin_intropage_panel_dashboard', 'height')) {
		return;
	}

	api_plugin_db_add_column('intropage', 'plugin_intropage_panel_dashboard', ['name' => 'priority', 'type' => 'int(11)', 'NULL' => false, 'default' => 0]);
	api_plugin_db_add_column('intropage', 'plugin_intropage_panel_dashboard', intropage_placement_height_column());

	db_execute('UPDATE plugin_intropage_panel_dashboard AS pda
		INNER JOIN plugin_intropage_panel_data AS pd
		ON pd.id = pda.panel_id
		SET pda.height = pd.height,
		pda.priority = IF(IFNULL(pda.priority, 0) = 0, pd.priority, pda.priority)');
}

/**
 * Creates (if not already present) all of this plugin's database
 * tables (trends, panel definitions/data/dashboard associations, user
 * and user-group authorization, dashboard). Called from setup.php's
 * install hook.
 *
 * @return void
 *
 * @global array $config Cacti global configuration array; used to
 *                       include required libraries.
 */
function intropage_initialize_database(): void {
	global $config;

	include_once($config['base_path'] . '/plugins/intropage/includes/functions.php');

	if (!isset($_SESSION['sess_user_id'])) {
		$user_id = read_config_option('admin_user');

		if (empty($user_id)) {
			$user_id = db_fetch_cell('SELECT id FROM user_auth ORDER BY id ASC LIMIT 1');
		}
	} else {
		$user_id = $_SESSION['sess_user_id'];
	}

	$data              = [];
	$data['columns'][] = ['name' => 'cur_timestamp', 'type' => 'timestamp'];
	$data['columns'][] = ['name' => 'name', 'type' => 'varchar(50)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'user_id', 'type' => 'int(11)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'value', 'type' => 'varchar(250)', 'NULL' => true, 'default' => null];
	$data['type']      = 'InnoDB';
	$data['comment']   = 'Intropage trends';
	api_plugin_db_table_create('intropage', 'plugin_intropage_trends', $data);

	db_execute('ALTER TABLE plugin_intropage_trends
		MODIFY COLUMN cur_timestamp TIMESTAMP default current_timestamp ON UPDATE current_timestamp');

	$data              = [];
	$data['columns'][] = ['name' => 'panel_id', 'type' => 'varchar(50)', 'NULL' => false];
	$data['columns'][] = ['name' => 'name', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'level', 'type' => 'tinyint', 'unsigned' => true, 'default' => 0];
	$data['columns'][] = ['name' => 'class', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'priority', 'type' => 'tinyint', 'unsigned' => true, 'default' => 0];
	$data['columns'][] = ['name' => 'alarm', 'type' => 'varchar(10)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'requires', 'type' => 'varchar(128)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'update_func', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'details_func', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'trends_func', 'type' => 'varchar(30)', 'NULL' => false, 'default' => ''];
	$data['columns'][] = ['name' => 'refresh', 'type' => 'int(10)', 'unsigned' => true, 'default' => '3600'];
	$data['columns'][] = ['name' => 'trefresh', 'type' => 'int(10)', 'unsigned' => true, 'default' => '3600'];
	$data['columns'][] = ['name' => 'description', 'type' => 'varchar(200)', 'default' => '', 'NULL' => true];
	$data['columns'][] = ['name' => 'height', 'type' => "enum('normal','double','triple')", 'default' => 'normal', 'NULL' => false];

	$data['type']      = 'InnoDB';
	$data['primary']   = 'panel_id';
	$data['comment']   = 'Panels Definitions of panels in panel library';
	api_plugin_db_table_create('intropage', 'plugin_intropage_panel_definition', $data);

	$data              = [];
	$data['columns'][] = ['name' => 'panel_id', 'type' => 'int(11)', 'NULL' => false];
	$data['columns'][] = ['name' => 'user_id', 'type' => 'int(11)', 'NULL' => false];
	$data['columns'][] = ['name' => 'dashboard_id', 'type' => 'int(11)', 'NULL' => false];
	$data['columns'][] = ['name' => 'priority', 'type' => 'int(11)', 'NULL' => false, 'default' => 0];
	$data['columns'][] = intropage_placement_height_column();
	$data['columns'][] = intropage_placement_width_column();
	$data['type']      = 'InnoDB';
	$data['primary']   = 'panel_id`, `user_id`, `dashboard_id';
	$data['comment']   = 'panel x dashboard dependency';
	api_plugin_db_table_create('intropage', 'plugin_intropage_panel_dashboard', $data);

	$data              = [];
	$data['columns'][] = ['name' => 'id', 'type' => 'int(11)', 'NULL' => false, 'auto_increment' => true];
	$data['columns'][] = ['name' => 'panel_id', 'type' => 'varchar(50)', 'NULL' => false];
	$data['columns'][] = ['name' => 'user_id', 'type' => 'int(11)', 'NULL' => false];
	$data['columns'][] = ['name' => 'last_update', 'type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'NULL' => false];
	$data['columns'][] = ['name' => 'last_trend_update', 'type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'NULL' => false];
	$data['columns'][] = ['name' => 'data', 'type' => 'mediumtext', 'NULL' => true];
	$data['columns'][] = ['name' => 'priority', 'type' => 'int(3)', 'default' => '30', 'NULL' => false];
	$data['columns'][] = ['name' => 'alarm', 'type' => "enum('red','green','yellow','grey')", 'default' => 'green', 'NULL' => false];
	$data['columns'][] = ['name' => 'refresh_interval', 'type' => 'int(9)', 'default' => '3600', 'NULL' => false];
	$data['columns'][] = ['name' => 'trend_interval', 'type' => 'int(9)', 'default' => '300', 'NULL' => false];
	$data['columns'][] = ['name' => 'fav_graph_id', 'type' => 'int(11)', 'NULL' => true];
	$data['columns'][] = ['name' => 'fav_graph_timespan', 'type' => 'int(2)', 'default' => '1', 'NULL' => false];
	$data['columns'][] = ['name' => 'height', 'type' => "enum('normal','double','triple')", 'default' => 'normal', 'NULL' => false];

	$data['type']      = 'InnoDB';
	$data['primary']   = 'id';
	$data['comment']   = 'panel data';
	api_plugin_db_table_create('intropage', 'plugin_intropage_panel_data', $data);

	$panels = initialize_panel_library();

	update_registered_panels($panels);

	foreach ($panels as $panel_id => $panel) {
		if ($panel['level'] == 0) {
			db_execute_prepared('INSERT INTO plugin_intropage_panel_data
				(panel_id, user_id, priority, alarm, refresh_interval, trend_interval, height)
				VALUES(?, "0", ?, ?, ?, ?, ?)',
				[$panel_id, $panel['priority'], $panel['alarm'], $panel['refresh'], $panel['trefresh'], $panel['height'] ?? 'normal']);
		} else {
			db_execute_prepared('INSERT INTO plugin_intropage_panel_data
				(panel_id, user_id, priority, alarm, refresh_interval, trend_interval, height)
				VALUES(?, ?, ?, ?, ?, ?, ?)',
				[$panel_id, $user_id, $panel['priority'], $panel['alarm'], $panel['refresh'], $panel['trefresh'], $panel['height'] ?? 'normal']);
		}
	}

	$data              = [];
	$data['columns'][] = ['name' => 'user_id', 'type' => 'int(11)', 'NULL' => false];
	$data['columns'][] = ['name' => 'login_opts', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'permissions', 'type' => 'blob', 'NULL' => false];
	$data['type']      = 'InnoDB';
	$data['primary']   = 'user_id';
	$data['comment']   = 'authorization';
	api_plugin_db_table_create('intropage', 'plugin_intropage_user_auth', $data);

	$data              = [];
	$data['columns'][] = ['name' => 'user_group_id', 'type' => 'int(11)', 'NULL' => false];
	$data['columns'][] = ['name' => 'login_opts', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => '0'];
	$data['columns'][] = ['name' => 'permissions', 'type' => 'blob', 'NULL' => false];
	$data['type']      = 'InnoDB';
	$data['primary']   = 'user_group_id';
	$data['comment']   = 'authorization';
	api_plugin_db_table_create('intropage', 'plugin_intropage_user_group_auth', $data);

	$permissions = [];

	foreach ($panels as $panel_id => $panel) {
		$permissions[$panel_id] = 'on';
	}

	$permissions['favourite_graph'] = 'on';

	db_execute_prepared('INSERT INTO plugin_intropage_user_auth
		(user_id, permissions)
		VALUES (?, ?)',
		[$user_id, json_encode($permissions)]);

	$data              = [];
	$data['columns'][] = ['name' => 'user_id', 'type' => 'int(11)', 'NULL' => false];
	$data['columns'][] = ['name' => 'dashboard_id', 'type' => 'int(11)', 'NULL' => false];
	$data['columns'][] = ['name' => 'name', 'type' => 'varchar(30)', 'NULL' => true];
	$data['columns'][] = ['name' => 'shared', 'type' => 'int(1)', 'NULL' => false, 'default' => 0];
	$data['primary']   = 'user_id`, `dashboard_id';
	$data['type']      = 'InnoDB';
	$data['comment']   = 'panel x dashboard name';
	api_plugin_db_table_create('intropage', 'plugin_intropage_dashboard', $data);

	intropage_create_panel_registration_table();
	intropage_create_dashboard_filter_table();
	intropage_create_panel_render_cache_table();

	// Seed the registration catalog with the built-in panellib panels so the
	// Panel Library management page and source prefixes work before the first
	// poller cycle runs.
	intropage_sync_core_registrations(true);
}

/**
 * Checks whether the plugin's recorded database version differs from
 * its actual (INFO file) version and, if so, applies the sequence of
 * incremental schema migrations needed to bring older installations up
 * to date. Called from display_information() on every page load.
 *
 * @return void
 *
 * @global array $config Cacti global configuration array; used to
 *                       locate the plugin's INFO file and include
 *                       required libraries.
 */
function intropage_upgrade_database(): void {
	global $config;

	include_once($config['base_path'] . '/plugins/intropage/includes/functions.php');

	// If action need to be done for upgrade, add it.
	$info = parse_ini_file($config['base_path'] . '/plugins/intropage/INFO', true);

	if (!is_array($info) || !isset($info['info']) || !is_array($info['info'])) {
		return;
	}

	$info = $info['info'];

	$current = $info['version'];
	$oldv    = db_fetch_cell('SELECT version FROM plugin_config WHERE directory = "intropage"');

	// The plugin's library directory moved from include/ to includes/. Repoint
	// any plugin_hooks row still bound to the old path on every check - not only
	// during a version-change upgrade - because an install whose version was
	// already bumped without its hooks being repointed would otherwise keep
	// loading the stale include/<file> path (or, once include/ is deleted, fail
	// Cacti's plugin file-inclusion security check for it) on every page. The
	// LIKE filter makes this a no-op on healthy installs.
	db_execute("UPDATE plugin_hooks SET file = REPLACE(file, 'include/', 'includes/') WHERE name = 'intropage' AND file LIKE 'include/%'");

	// Dashboard filters: MEDIUMTEXT panel data and the per-user filter table.
	if (!db_table_exists('plugin_intropage_dashboard_filter')) {
		intropage_upgrade_panel_filters();
	}

	if (!cacti_version_compare($oldv, $current, '=')) {
		if (cacti_version_compare($oldv, '3.0.0', '<=')) {
			include_once($config['base_path'] . '/plugins/intropage/includes/functions.php');

			if (db_column_exists('plugin_intropage_panel_definition', 'file')) {
				db_execute('ALTER TABLE plugin_intropage_panel_definition
					DROP COLUMN `file`,
					DROP COLUMN `has_detail`,
					CHANGE COLUMN refresh_interval refresh int(10) unsigned NOT NULL default "30",
					ADD COLUMN name varchar(30) NOT NULL default "" AFTER panel_id,
					ADD COLUMN level int(10) unsigned NOT NULL default "0" AFTER name,
					ADD COLUMN alarm varchar(10) NOT NULL default "" AFTER priority,
					ADD COLUMN requires varchar(128) NOT NULL default "" AFTER alarm,
					ADD COLUMN update_func varchar(30) NOT NULL default "" AFTER requires,
					ADD COLUMN details_func varchar(30) NOT NULL default "" AFTER update_func,
					ADD COLUMN class varchar(30) NOT NULL default "" AFTER level,
					ADD COLUMN trends_func varchar(30) NOT NULL default "" AFTER details_func');
			}

			if (!db_column_exists('plugin_intropage_user_auth', 'permissions')) {
				db_execute('ALTER TABLE plugin_intropage_user_auth
					ADD COLUMN permissions BLOB AFTER login_opts');

				$panels      = initialize_panel_library();
				$permissions = db_fetch_assoc('SELECT * FROM plugin_intropage_user_auth');

				if (cacti_sizeof($permissions)) {
					foreach ($permissions as $p) {
						$user = $p['user_id'];
						$opts = $p['login_opts'];

						unset($p['user_id']);
						unset($p['login_opts']);

						// Remove panels that are no longer published
						foreach ($p as $panel_id => $data) {
							if (!isset($panels[$panel_id])) {
								unset($p[$panel_id]);
							}
						}

						$p['favourite_graph'] = 'on';

						$perms = json_encode($p);

						db_execute_prepared('UPDATE plugin_intropage_user_auth
							SET permissions = ?
							WHERE user_id = ?',
							[$perms, $user]);
					}
				}

				$columns = db_fetch_assoc('SHOW COLUMNS FROM plugin_intropage_user_auth') ?: [];

				foreach ($columns as $c) {
					switch($c['Field']) {
						case 'user_id':
						case 'login_opts':
						case 'permissions':
							break;
						default:
							// db_is_safe_identifier() postdates the 1.2.29 baseline in INFO.
							$safe = function_exists('db_is_safe_identifier')
								? db_is_safe_identifier($c['Field'])
								: preg_match('/^[A-Za-z0-9_]+$/', (string) $c['Field']) === 1;

							if ($safe) {
								db_execute('ALTER TABLE plugin_intropage_user_auth DROP COLUMN `' . $c['Field'] . '`');
							} else {
								cacti_log('WARNING: intropage refused to drop column with an unexpected name', false, 'INTROPAGE');
							}

							break;
					}
				}
			}

			db_execute('UPDATE plugin_intropage_panel_data
				SET alarm = "grey" WHERE alarm = "gray"');

			if (!db_index_exists('plugin_intropage_panel_dashboard', 'PRIMARY')) {
				db_execute('ALTER TABLE plugin_intropage_panel_dashboard
					ADD PRIMARY KEY (panel_id, user_id, dashboard_id)');
			}

			db_execute('ALTER TABLE plugin_intropage_panel_data
				MODIFY COLUMN `alarm` enum("red","green","yellow","grey") COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT "green"');
		}

		if (cacti_version_compare($oldv, '3.0.3', '<=')) {
			if (!db_column_exists('plugin_intropage_panel_data', 'trend_interval')) {
				db_execute('ALTER TABLE plugin_intropage_panel_data
					ADD COLUMN trend_interval INT(9) UNSIGNED NOT NULL default "300" AFTER refresh_interval');
			}

			if (!db_column_exists('plugin_intropage_panel_data', 'last_trend_update')) {
				db_execute('ALTER TABLE plugin_intropage_panel_data
					ADD COLUMN last_trend_update TIMESTAMP NOT NULL default CURRENT_TIMESTAMP AFTER last_update');
			}

			if (!db_column_exists('plugin_intropage_panel_definition', 'trefresh')) {
				db_execute('ALTER TABLE plugin_intropage_panel_definition
					ADD COLUMN trefresh INT(10) UNSIGNED default "3600" AFTER refresh');
			}
		}

		if (cacti_version_compare($oldv, '4.0.1', '<=')) {
			db_execute('ALTER TABLE plugin_intropage_panel_data
				CHANGE last_update last_update timestamp NOT NULL default current_timestamp');
		}

		if (cacti_version_compare($oldv, '4.0.2', '<=')) {
			db_execute("UPDATE plugin_intropage_panel_definition SET panel_id='ntp_dns', name='NTP/DNS check' WHERE panel_id='ntp'");
			db_execute("UPDATE plugin_intropage_panel_data SET panel_id='ntp_dns' WHERE panel_id='ntp'");
			// Rename only the exact "ntp" permission key: 4.0.2 itself already
			// stores "ntp_dns", which this step reaches again (<= 4.0.2) and a
			// plain substring replace would turn into "ntp_dns_dns".
			db_execute("UPDATE plugin_intropage_user_auth SET permissions = REPLACE(permissions, '\"ntp\":', '\"ntp_dns\":')");
			if (!db_column_exists('plugin_intropage_dashboard', 'shared')) {
				db_execute('ALTER TABLE plugin_intropage_dashboard ADD COLUMN shared INT(1) NOT NULL default "0"');
			}
			db_execute('DELETE FROM plugin_hooks WHERE FUNCTION = "intropage_config_form" AND name="intropage"');
		}

		if (cacti_version_compare($oldv, '4.0.3', '<=')) {
			db_execute("UPDATE plugin_intropage_trends SET name='host_down' WHERE name='host'");
			db_execute("UPDATE plugin_intropage_trends SET name='thold_trig' WHERE name='thold'");
			db_execute("DELETE FROM plugin_intropage_panel_definition WHERE panel_id = 'trend'");
			db_execute("DELETE FROM plugin_intropage_panel_data WHERE panel_id = 'trend'");
		}

		if (cacti_version_compare($oldv, '4.0.4', '<=')) {
			$data              = [];
			$data['columns'][] = ['name' => 'user_group_id', 'type' => 'int(11)', 'NULL' => false];
			$data['columns'][] = ['name' => 'login_opts', 'type' => 'tinyint(1)', 'NULL' => false, 'default' => '0'];
			$data['columns'][] = ['name' => 'permissions', 'type' => 'blob', 'NULL' => false];
			$data['type']      = 'InnoDB';
			$data['primary']   = 'user_group_id';
			$data['comment']   = 'authorization';
			api_plugin_db_table_create('intropage', 'plugin_intropage_user_group_auth', $data);

			api_plugin_register_hook('intropage', 'user_group_admin_tab', 'intropage_user_group_admin_tab', 'includes/settings.php', true);
			api_plugin_register_hook('intropage', 'user_group_admin_run_action', 'intropage_user_group_admin_run_action', 'includes/settings.php', true);
			api_plugin_register_hook('intropage', 'user_group_admin_save', 'intropage_user_group_admin_save', 'includes/settings.php', true);
			api_plugin_register_hook('intropage', 'user_group_remove', 'intropage_user_group_remove', 'setup.php', true);
		}

		if (cacti_version_compare($oldv, '4.0.5', '<=')) {
			if (!db_column_exists('plugin_intropage_panel_definition', 'height')) {
				db_execute('ALTER TABLE plugin_intropage_panel_definition
					ADD COLUMN `height` enum("normal","double","triple") NOT NULL DEFAULT "normal"');
			}

			if (!db_column_exists('plugin_intropage_panel_data', 'height')) {
				db_execute('ALTER TABLE plugin_intropage_panel_data
					ADD COLUMN `height` enum("normal","double","triple") NOT NULL DEFAULT "normal"');
			}
		}

		if (cacti_version_compare($oldv, '4.1.0', '<')) {
			if (!db_table_exists('plugin_intropage_panel_registration')) {
				intropage_create_panel_registration_table();
			}

			// Populate the catalog with the built-in panellib panels on upgrade.
			intropage_sync_core_registrations(true);

			// Register the new Panel Library management page's realm and its
			// navigation hook on existing installs.
			api_plugin_register_realm('intropage', 'intropage_panels.php', 'Intropage Panel Library', 1);
			api_plugin_register_hook('intropage', 'draw_navigation_text', 'intropage_draw_navigation_text', 'setup.php', true);
		}

		// Remove files/directories a previous version left behind (per manifest.json).
		plugin_intropage_prune_files();

		// Set the new version
		db_execute_prepared("UPDATE plugin_config
			SET version = ?, author = ?, webpage = ?
			WHERE directory = 'intropage'",
			[
				$info['version'],
				$info['author'],
				$info['homepage']
			]
		);

		if (!db_column_exists('plugin_intropage_panel_dashboard', 'priority')) {
			db_execute("ALTER TABLE plugin_intropage_panel_dashboard ADD COLUMN priority int(11) DEFAULT '0'");
		}

		// Panels added to the library since the last version need definition
		// rows before anyone can add them to a dashboard.
		$panels = initialize_panel_library();
		update_registered_panels($panels);

		api_plugin_register_hook('intropage', 'page_head', 'intropage_page_head', 'setup.php', true);
	}

	// Repair the "ntp_dns_dns" key an earlier upgrade from 4.0.2 wrote. Not tied
	// to a version step, so installs already recorded at the current version are
	// repaired too, and after the version steps, which add the permissions column
	// on old installs; the LIKE filter makes it a no-op on healthy installs.
	db_execute("UPDATE plugin_intropage_user_auth
		SET permissions = REPLACE(permissions, '\"ntp_dns_dns\":', '\"ntp_dns\":')
		WHERE permissions LIKE '%ntp\\_dns\\_dns%'");

	// Runs after the version steps, which add the panel data height it copies.
	// Self-guarded rather than tied to a version, so installs already recorded
	// at the current version also gain per-dashboard layouts.
	intropage_upgrade_layouts_per_dashboard();

	// Per-dashboard widths set by resizing a panel by its edge; self-guarded.
	intropage_upgrade_placement_width();

	// Cache of transient renders: its own self-guarded step.
	if (!db_table_exists('plugin_intropage_panel_render_cache')) {
		intropage_create_panel_render_cache_table();
	}

	intropage_upgrade_last_trend_update_default();
}

/**
 * Gives plugin_intropage_panel_data.last_trend_update a default. Installs
 * created by initialize_database() before it set one have the column as
 * NOT NULL without a default, so a strict-mode server refuses a panel data
 * row that does not name it. Self-guarded: does nothing once the column has
 * a default, or when the column does not exist.
 *
 * @return void
 */
function intropage_upgrade_last_trend_update_default(): void {
	$column = db_fetch_row("SHOW COLUMNS FROM plugin_intropage_panel_data LIKE 'last_trend_update'");

	if (!cacti_sizeof($column) || $column['Default'] !== null) {
		return;
	}

	db_execute('ALTER TABLE plugin_intropage_panel_data
		MODIFY COLUMN last_trend_update TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
}
