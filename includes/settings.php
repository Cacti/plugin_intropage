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
 * Config_settings hook: registers this plugin's 'Intropage' settings
 * tab and its configuration fields (loaded from include/variables.php),
 * and grants the Intropage viewer realm to the Normal User role. Called
 * by Cacti's settings framework via the 'config_settings' hook.
 *
 * @return void
 *
 * @global array $tabs                Cacti's settings tabs registry;
 *                                    appended with this plugin's tab.
 * @global array $settings            Cacti's settings fields registry;
 *                                    appended with this plugin's
 *                                    fields.
 * @global array $config              Cacti global configuration array;
 *                                    used to include required files.
 * @global array $intropage_settings  The plugin's settings field
 *                                    definitions, loaded from
 *                                    include/variables.php.
 * @global array $trend_timespans     Reserved/declared for parity with
 *                                    other functions in this file; not
 *                                    used directly here.
 */
function intropage_config_settings(): void {
	global $tabs, $settings, $config, $intropage_settings, $trend_timespans;

	include_once($config['base_path'] . '/plugins/intropage/includes/variables.php');

	$tabs['intropage'] = __('Intropage', 'intropage');

	$settings['intropage'] = $intropage_settings;

	if (function_exists('auth_augment_roles')) {
		auth_augment_roles(__('Normal User'), ['intropage.php']);
	}
}

/**
 * Login_options_navigate hook: redirects the user straight to the
 * Intropage dashboard or the standard graph view immediately after
 * login, based on their configured login options, clearing a stale
 * selected-theme session value if the user's theme setting changed.
 * Called by Cacti's login flow via the 'login_options_navigate' hook.
 *
 * @return void
 *
 * @global array $config      Cacti global configuration array; used to
 *                            build the redirect URL and include
 *                            required files.
 * @global int   $login_opts  Populated here with the user's resolved
 *                            login options value.
 */
function intropage_login_options_navigate(): void {
	global $config, $login_opts;

	include_once($config['base_path'] . '/plugins/intropage/includes/functions.php');

	$console_access = api_plugin_user_realm_auth('index.php');

	$login_opts = get_login_opts();

	$newtheme = false;

	if (user_setting_exists('selected_theme', $_SESSION['sess_user_id']) && read_config_option('selected_theme') != read_user_setting('selected_theme')) {
		unset($_SESSION['selected_theme']);
		$newtheme = true;
	}

	if ($login_opts == 4) {
		header('Location: ' . $config['url_path'] . 'plugins/intropage/intropage.php');

		exit;
	}

	if ($login_opts == 3) {
		header('Location: ' . $config['url_path'] . 'graph_view.php' . ($newtheme ? '?newtheme=1' : ''));

		exit;
	}
}

/**
 * Console_after hook: renders the Intropage dashboard directly below
 * the standard Cacti console page when the user's login options call
 * for it and the poller connection is online. Called by Cacti's
 * console rendering via the 'console_after' hook.
 *
 * @return void
 *
 * @global array $config      Cacti global configuration array; used to
 *                            check poller connection state and include
 *                            required files.
 * @global array $panels      Populated here with the initialized panel
 *                            library definitions.
 * @global int   $login_opts  Populated here with the user's resolved
 *                            login options value.
 * @global mixed $registry    Reserved/declared for use by included
 *                            panel-rendering code; not set directly
 *                            here.
 */
function intropage_console_after(): void {
	global $config, $panels, $login_opts, $registry;

	include_once($config['base_path'] . '/plugins/intropage/display.php');
	include_once($config['base_path'] . '/plugins/intropage/includes/functions.php');

	$login_opts = get_login_opts(true);

	if (api_user_realm_auth('intropage.php') && ($config['poller_id'] == 1 || ($config['poller_id'] > 1 && $config['connection'] == 'online'))) {
		if ($login_opts != 4) {
			$panels = initialize_panel_library();

			process_page_request_variables();

			display_information();
		}
	}
}

/**
 * User_admin_tab hook: prints this plugin's sub-tab link on the User
 * Admin edit page, highlighted when currently selected. Called by
 * Cacti's user admin via the 'user_admin_tab' hook.
 *
 * @return void
 *
 * @global array $config Cacti global configuration array; used to
 *                       build the tab's URL.
 */
function intropage_user_admin_tab(): void {
	global $config;

	print '<li class="subTab">';

	if (get_request_var('tab') == 'intropage_settings_edit') {
		print '<a class="tab selected" ';
	} else {
		print '<a class="tab" ';
	}

	print 'href="' . html_escape($config['url_path'] . 'user_admin.php?action=user_edit&tab=intropage_settings_edit&id=' . get_request_var('id')) . '">' . __('Intropage', 'intropage') . '</a>';

	print '</li>';
}

/**
 * User_group_admin_tab hook: prints this plugin's sub-tab link on the
 * User Group Admin edit page, highlighted when currently selected.
 * Called by Cacti's user group admin via the 'user_group_admin_tab'
 * hook.
 *
 * @return void
 *
 * @global array $config Cacti global configuration array; used to
 *                       build the tab's URL.
 */
function intropage_user_group_admin_tab(): void {
	global $config;

	print '<li class="subTab">';

	if (get_request_var('tab') == 'intropage_group_settings_edit') {
		print '<a class="tab selected" ';
	} else {
		print '<a class="tab" ';
	}

	print 'href="' . html_escape($config['url_path'] . 'user_group_admin.php?action=edit&tab=intropage_group_settings_edit&id=' . get_request_var('id')) . '">' . __('Intropage', 'intropage') . '</a>';
	print '</li>';
}

/**
 * Load the panel choices only after the user or group record was read.
 *
 * @param array|false $account Stored user or group settings.
 *
 * @return array|false Panel choices, or false if either read failed.
 */
function intropage_permission_fields($account) {
	if (!$account) {
		return false;
	}

	return db_fetch_assoc('SELECT panel_id, level, class, name, alarm, description
		FROM plugin_intropage_panel_definition
		UNION
		SELECT "favourite_graph", 1, "graphs", "Favorite Graphs", "green", "Allow you to add your favorite graphs to the dashboard of your choice"
		ORDER BY level, class, name');
}

/**
 * User_admin_run_action hook: when the Intropage user-settings sub-tab
 * is active, renders a per-panel allow/disallow permissions form for
 * the edited user (grouped by system/user level and panel category),
 * creating a default plugin_intropage_user_auth row for the user if
 * one doesn't already exist. Called by Cacti's user admin via the
 * 'user_admin_run_action' hook.
 *
 * @param string $current_tab The currently active user-edit sub-tab
 *                            name.
 *
 * @return string|false The unmodified $current_tab when it isn't this
 *                      plugin's tab, otherwise false to indicate the
 *                      form was fully rendered here.
 *
 * @global array $config   Cacti global configuration array; used to
 *                         include required files and build URLs.
 * @global array $registry Populated by initialize_panel_library();
 *                         used here to resolve each panel category's
 *                         display name/description.
 */
function intropage_user_admin_run_action($current_tab) {
	global $config, $registry;

	if ($current_tab != 'intropage_settings_edit') {
		return $current_tab;
	}

	include_once($config['base_path'] . '/plugins/intropage/includes/functions.php');

	get_filter_request_var('id');

	$panels = initialize_panel_library();

	$fields_intropage_user_edit = [];

	$exists = db_fetch_cell_prepared('SELECT COUNT(*)
		FROM plugin_intropage_user_auth
		WHERE user_id = ?',
		[get_request_var('id')]);

	if (!$exists) {
		db_execute_prepared('INSERT INTO plugin_intropage_user_auth
			(user_id, permissions)
			VALUES (?, ?)',
			[get_request_var('id'), '']);
	}

	$user = db_fetch_row_prepared('SELECT *
		FROM plugin_intropage_user_auth
		WHERE user_id = ?',
		[get_request_var('id')]);

	$fields = intropage_permission_fields($user);

	if ($fields === false) {
		print __esc('Unable to load panel permissions', 'intropage');

		return false;
	}

	if (isset($user['permissions'])) {
		$permissions = json_decode($user['permissions'], true);

		$permissions['user_id']    = $user['user_id'];
		$permissions['login_opts'] = $user['login_opts'];

		$user = $permissions;
	}

	$header_label = __('[edit: %s]', db_fetch_cell_prepared('SELECT username FROM user_auth WHERE id = ?', [get_request_var('id')]));

	$prev_level = -1;
	$prev_class = -1;
	$i          = 0;
	$name       = '';

	foreach ($fields as $field) {
		if ($prev_level != $field['level']) {
			if ($field['level'] == 0) {
				$level = __('System Level Panels', 'intropage');
				$desc  = __('Panels that are appropriate for administrative or power users to access and not typically applicable for general users.  Panels are generally about overall system utilization.', 'intropage');
				$name  = 'spacer_system';
			} else {
				$level = __('User Level Panels', 'intropage');
				$desc  = __('Panels that are appropriate for general users to access.  Permissions are limited to what the current user can view.', 'intropage');
				$name  = 'spacer_user';
			}

			$temp[$name . $i] = [
				'method'        => 'spacer',
				'friendly_name' => $level,
				'description'   => $desc,
			];
		}

		$i++;

		$prev_level = $field['level'];

		if ($prev_class != $field['class']) {
			$temp[$name . $i] = [
				'method'        => 'spacer',
				'friendly_name' => $registry[$field['class']]['name'],
				'description'   => $registry[$field['class']]['description'],
			];
		}

		$prev_class = $field['class'];

		if ($field['panel_id'] != 'admin_alert' && $field['panel_id'] != 'maint') {
			$temp[$field['panel_id']] = [
				'value'         => '|arg1:' . $field['panel_id'] . '|',
				'method'        => 'checkbox',
				'friendly_name' => $field['name'],
				'description'   => $field['description'],
				'default'       => '1'
			];

			$fields_intropage_user_edit = $fields_intropage_user_edit + $temp;
		}

		$i++;
	}

	form_start('user_admin.php?action=user_edit&tab=intropage_settings_edit&id=' . get_request_var('id'));

	print '<div class="cactiTableTitleRow">';
	print "<div class='cactiTableTitle'><span style='padding:3px;'>" . __('You can Allow/Disallow Panels for User','intropage') . ' ' . $header_label . '</span></div>';
	print "<div class='cactiTableButton'><span style='padding:3px;'><input class='checkbox' type='checkbox' id='all' name='all' title='Select All' onClick='selectAllPerms(this.checked)'></a><label class='formCheckboxLabel' title='Select All' for='all'></label></span></div>";
	print '</div>';

	draw_edit_form(
		[
			'config' => ['no_form_tag' => true],
			'fields' => inject_form_variables($fields_intropage_user_edit, ($user ?? []))
		]
	);

	?>
	<script type='text/javascript' <?php print plugin_intropage_csp_nonce(); ?>>
	function selectAllPerms(checked) {
		if (checked) {
			$('input[type="checkbox"]').prop('checked', true);
		} else {
			$('input[type="checkbox"]').prop('checked', false);
		}
	}
	</script>
	<?php

	form_save_button(html_escape($config['url_path'] . 'user_admin.php?action=user_edit&tab=general&id=' . get_request_var('id')), 'save');

	return false;
}

/**
 * User_group_admin_run_action hook: when the Intropage user-group
 * settings sub-tab is active, renders a per-panel allow/disallow
 * permissions form for the edited user group (grouped by system/user
 * level and panel category). Called by Cacti's user group admin via
 * the 'user_group_admin_run_action' hook.
 *
 * @param string $current_tab The currently active user-group-edit
 *                            sub-tab name.
 *
 * @return string|false The unmodified $current_tab when it isn't this
 *                      plugin's tab, otherwise false to indicate the
 *                      form was fully rendered here.
 *
 * @global array $config   Cacti global configuration array; used to
 *                         include required files and build URLs.
 * @global array $registry Populated by initialize_panel_library();
 *                         used here to resolve each panel category's
 *                         display name/description.
 */
function intropage_user_group_admin_run_action($current_tab) {
	global $config, $registry;

	if ($current_tab != 'intropage_group_settings_edit') {
		return $current_tab;
	}

	include_once($config['base_path'] . '/plugins/intropage/includes/functions.php');

	get_filter_request_var('id');

	$panels = initialize_panel_library();

	$fields_intropage_group_edit = [];

	$exists = db_fetch_cell_prepared('SELECT COUNT(*)
		FROM plugin_intropage_user_group_auth
		WHERE user_group_id = ?',
		[get_request_var('id')]);

	if (!$exists) {
		db_execute_prepared('INSERT INTO plugin_intropage_user_group_auth
			(user_group_id, permissions)
			VALUES (?, ?)',
			[get_request_var('id'), '']);
	}

	$group = db_fetch_row_prepared('SELECT *
		FROM plugin_intropage_user_group_auth
		WHERE user_group_id = ?',
		[get_request_var('id')]);

	$fields = intropage_permission_fields($group);

	if ($fields === false) {
		print __esc('Unable to load panel permissions', 'intropage');

		return false;
	}

	if (isset($group['permissions'])) {
		$permissions = json_decode($group['permissions'], true);

		$permissions['user_group_id']    = $group['user_group_id'];
		$permissions['login_opts']       = $group['login_opts'];

		$group = $permissions;
	}

	$header_label = __('[edit: %s]', db_fetch_cell_prepared('SELECT name FROM user_auth_group WHERE id = ?', [get_request_var('id')]));

	$prev_level = -1;
	$prev_class = -1;
	$i          = 0;
	$name       = '';

	foreach ($fields as $field) {
		if ($prev_level != $field['level']) {
			if ($field['level'] == 0) {
				$level = __('System Level Panels', 'intropage');
				$desc  = __('Panels that are appropriate for administrative or power users to access and not typically applicable for general users.  Panels are generally about overall system utilization.', 'intropage');
				$name  = 'spacer_system';
			} else {
				$level = __('User Level Panels', 'intropage');
				$desc  = __('Panels that are appropriate for general users to access.  Permissions are limited to what the current user can view.', 'intropage');
				$name  = 'spacer_user';
			}

			$temp[$name . $i] = [
				'method'        => 'spacer',
				'friendly_name' => $level,
				'description'   => $desc,
			];
		}

		$i++;

		$prev_level = $field['level'];

		if ($prev_class != $field['class']) {
			$temp[$name . $i] = [
				'method'        => 'spacer',
				'friendly_name' => $registry[$field['class']]['name'],
				'description'   => $registry[$field['class']]['description'],
			];
		}

		$prev_class = $field['class'];

		if ($field['panel_id'] != 'admin_alert' && $field['panel_id'] != 'maint') {
			$temp[$field['panel_id']] = [
				'value'         => '|arg1:' . $field['panel_id'] . '|',
				'method'        => 'checkbox',
				'friendly_name' => $field['name'],
				'description'   => $field['description'],
				'default'       => '1'
			];

			$fields_intropage_group_edit = $fields_intropage_group_edit + $temp;
		}

		$i++;
	}

	form_start('user_group_admin.php?action=edit&tab=intropage_group_settings_edit&id=' . get_request_var('id'));

	print '<div class="cactiTableTitleRow">';
	print "<div class='cactiTableTitle'><span style='padding:3px;'>" . __('You can Allow/Disallow Panels for Group','intropage') . ' ' . $header_label . '</span></div>';
	print "<div class='cactiTableButton'><span style='padding:3px;'><input class='checkbox' type='checkbox' id='all' name='all' title='Select All' onClick='selectAllPerms(this.checked)'></a><label class='formCheckboxLabel' title='Select All' for='all'></label></span></div>";
	print '</div>';

	draw_edit_form(
		[
			'config' => ['no_form_tag' => true],
			'fields' => inject_form_variables($fields_intropage_group_edit, ($group ?? []))
		]
	);

	?>
	<script type='text/javascript' <?php print plugin_intropage_csp_nonce(); ?>>
	function selectAllPerms(checked) {
		if (checked) {
			$('input[type="checkbox"]').prop('checked', true);
		} else {
			$('input[type="checkbox"]').prop('checked', false);
		}
	}
	</script>
	<?php

	form_save_button(html_escape($config['url_path'] . 'user_group_admin.php?action=edit&tab=general&id=' . get_request_var('id')), 'save');

	return false;
}

/**
 * User_admin_user_save hook: when saving the Intropage user-settings
 * sub-tab, persists the submitted per-panel permission checkboxes
 * (legacy per-column mode, or JSON 'permissions' column mode, creating
 * corresponding default panel_data rows as needed), then redirects
 * back to the tab. Called by Cacti's user admin via the
 * 'user_admin_user_save' hook.
 *
 * @param mixed $save The save-hook chain value to pass through when
 *                    this isn't the active tab.
 *
 * @return mixed The unmodified $save value (this function exits via
 *               redirect when it handles the save itself).
 *
 * @global array $config Cacti global configuration array; used to
 *                       build the redirect URL.
 */
function intropage_user_admin_user_save($save) {
	global $config;

	if (get_nfilter_request_var('tab') == 'intropage_settings_edit') {
		// Saves, then redirects and ends the request; the save is unit-tested via intropage_save_user_permissions().
		// @codeCoverageIgnoreStart
		$user_id = get_filter_request_var('id');

		raise_message(intropage_save_user_permissions((int) $user_id) ? 1 : 2);

		header('Location: ' . $config['url_path'] . 'user_admin.php?header=false&action=user_edit&tab=intropage_settings_edit&id=' . $user_id);

		exit;
		// @codeCoverageIgnoreEnd
	}

	return ($save);
}

/**
 * Saves the per-panel permission checkboxes posted from the Intropage
 * user-settings sub-tab, in the legacy per-column mode or the JSON
 * 'permissions' column mode, creating the default panel_data rows of
 * newly permitted panels. A failed panel lookup saves no panel.
 *
 * @param int $user_id The user being edited.
 *
 * @return bool Whether the permission update succeeded.
 */
function intropage_save_user_permissions(int $user_id): bool {
	$panels = db_fetch_assoc('SELECT * FROM plugin_intropage_panel_definition');

	if ($panels === false) {
		return false;
	}

	$permissions = [];

	$permmode = db_column_exists('plugin_intropage_user_auth', 'permissions');

	foreach ($panels as $panel) {
		if (!$permmode) {
			if ($panel['panel_id'] != 'admin_alert' && $panel['panel_id'] != 'maint') {
				if (!db_execute_prepared('UPDATE plugin_intropage_user_auth
					SET `' . $panel['panel_id'] . '` = ?
					WHERE user_id = ?',
					[get_nfilter_request_var($panel['panel_id']), $user_id])) {
					return false;
				}
			}
		} else {
			$permissions[$panel['panel_id']] = (isset_request_var($panel['panel_id']) ? 'on' : '');
		}
	}

	if (isset_request_var('favourite_graph')) {
		$permissions['favourite_graph'] = 'on';
	}

	if (!$permmode) {
		return true;
	}

	foreach ($permissions as $panel_id => $data) {
		$exists = db_fetch_cell_prepared('SELECT id FROM plugin_intropage_panel_data
			WHERE panel_id = ?
			AND user_id in (0, ?)',
			[$panel_id, $user_id]);

		if (!$exists) {
			$panel = db_fetch_row_prepared('SELECT *
				FROM plugin_intropage_panel_definition
				WHERE panel_id = ?',
				[$panel_id]);

			$save = [];

			$save['id']               = 0;
			$save['panel_id']         = $panel_id;
			$save['user_id']          = (isset($panel['level']) && $panel['level'] == 0) ? 0 : $user_id;
			$save['last_update']      = date('Y-m-d H:i:s', time() - (int) ($panel['refresh'] ?? 300) - 1);
			$save['height']           = $panel['height'] ?? 'normal';
			$save['data']             = '';
			$save['priority']         = ($panel['priority'] ?? 99);
			$save['alarm']            = ($panel['alarm'] ?? 'green');
			$save['refresh_interval'] = ($panel['refresh'] ?? 300);

			if (sql_save($save, 'plugin_intropage_panel_data') === false) {
				return false;
			}
		}
	}

	return db_execute_prepared('UPDATE plugin_intropage_user_auth
		SET permissions = ?
		WHERE user_id = ?',
		[json_encode($permissions), $user_id]);
}

/**
 * User_group_admin_save hook: when saving the Intropage user-group
 * settings sub-tab, persists the submitted per-panel permission
 * checkboxes as a JSON 'permissions' value on the group's auth row,
 * then redirects back to the tab. Called by Cacti's user group admin
 * via the 'user_group_admin_save' hook.
 *
 * @param mixed $save The save-hook chain value to pass through when
 *                    this isn't the active tab.
 *
 * @return mixed The unmodified $save value (this function exits via
 *               redirect when it handles the save itself).
 *
 * @global array $config Cacti global configuration array; used to
 *                       build the redirect URL.
 */
function intropage_user_group_admin_save($save) {
	global $config;

	if (get_nfilter_request_var('tab') == 'intropage_group_settings_edit') {
		// Saves, then redirects and ends the request; the save is unit-tested via intropage_save_group_permissions().
		// @codeCoverageIgnoreStart
		$group_id = get_filter_request_var('id');

		raise_message(intropage_save_group_permissions((int) $group_id) ? 1 : 2);

		header('Location: ' . $config['url_path'] . 'user_group_admin.php?header=false&action=edit&tab=intropage_group_settings_edit&id=' . $group_id);

		exit;
		// @codeCoverageIgnoreEnd
	}

	return ($save);
}

/**
 * Saves the per-panel permission checkboxes posted from the Intropage
 * user-group settings sub-tab as the group's JSON 'permissions' value. A
 * failed panel lookup saves no panel.
 *
 * @param int $group_id The user group being edited.
 *
 * @return bool Whether the permission update succeeded.
 */
function intropage_save_group_permissions(int $group_id): bool {
	$panels = db_fetch_assoc('SELECT * FROM plugin_intropage_panel_definition');

	if ($panels === false) {
		return false;
	}

	$permissions = [];

	foreach ($panels as $panel) {
		$permissions[$panel['panel_id']] = (isset_request_var($panel['panel_id']) ? 'on' : '');
	}

	if (isset_request_var('favourite_graph')) {
		$permissions['favourite_graph'] = 'on';
	}

	return db_execute_prepared('UPDATE plugin_intropage_user_group_auth
		SET permissions = ?
		WHERE user_group_id = ?',
		[json_encode($permissions), $group_id]);
}

/**
 * Ensures a user has a plugin_intropage_user_auth row and, if they have
 * no stored panel permissions yet, grants them the default set of
 * user-level panels plus the favorite-graph panel. Called from
 * intropage_copy_user() and intropage_user_admin_setup_sql_save() for
 * newly created/copied users.
 *
 * @param int $user_id The id of the user to initialize default
 *                     permissions for.
 *
 * @return void
 */
function intropage_new_user_permission(int $user_id): void {
	$permissions = [];

	$exists = db_fetch_cell_prepared('SELECT COUNT(*)
		FROM plugin_intropage_user_auth
		WHERE user_id = ?',
		[$user_id]);

	if (!$exists) {
		db_execute_prepared('INSERT INTO plugin_intropage_user_auth
			(user_id, permissions)
			VALUES (?, ?)',
			[$user_id, '']);
	}

	$user = db_fetch_row_prepared('SELECT *
		FROM plugin_intropage_user_auth
		WHERE user_id = ?',
		[$user_id]);

	if (!is_array($user)) {
		$user = [];
	}

	// Effective permissions are the union of the user's and their groups'
	// sets, so defaults on the user row would widen what a group grants.
	if (($user['permissions'] ?? '') == '' && !intropage_user_group_permissions_set($user_id)) {
		$panels = db_fetch_assoc('SELECT panel_id FROM plugin_intropage_panel_definition WHERE level = 1') ?: [];

		foreach ($panels as $panel) {
			$permissions[$panel['panel_id']] = 'on';
		}

		$permissions['favourite_graph'] = 'on';

		db_execute_prepared('UPDATE plugin_intropage_user_auth
			SET permissions = ?
			WHERE user_id = ?',
			[json_encode($permissions), $user_id]);
	}
}

/**
 * Tells whether an administrator saved an Intropage permission set for one
 * of a user's groups, in which case the group manages the user's panels and
 * no per-user defaults are granted. A save always stores JSON, even with every
 * panel unticked ({"panel":""}, or [] with no panels defined); the row created
 * just by opening the group's tab keeps the empty default and is ignored.
 *
 * @param int $user_id The user.
 *
 * @return bool True when a group of the user has a saved permission set.
 */
function intropage_user_group_permissions_set(int $user_id): bool {
	return (int) db_fetch_cell_prepared("SELECT COUNT(*)
		FROM plugin_intropage_user_group_auth AS ga
		INNER JOIN user_auth_group_members AS gm
		ON gm.group_id = ga.user_group_id
		WHERE gm.user_id = ?
		AND ga.permissions IS NOT NULL
		AND ga.permissions != ''",
		[$user_id]) > 0;
}

/**
 * Copy_user hook: grants a newly copied user the default set of
 * Intropage panel permissions. Called by Cacti's user admin via the
 * 'copy_user' hook.
 *
 * @param array $user The user copy details, including 'new_id' for the
 *                    newly created user.
 *
 * @return array The unmodified $user array.
 */
function intropage_copy_user($user): array {
	intropage_new_user_permission($user['new_id']);

	return ($user);
}

/**
 * User_admin_setup_sql_save hook: grants a newly created user the
 * default set of Intropage panel permissions. Called by Cacti's user
 * admin via the 'user_admin_setup_sql_save' hook.
 *
 * @param array $save The user's save data, including 'id' for the
 *                    newly created user.
 *
 * @return array The unmodified $save array.
 */
function intropage_user_admin_setup_sql_save($save): array {
	// This hook runs before core saves the user, so a new user has no id yet;
	// intropage_ensure_user_permission() grants the defaults on their first
	// dashboard view instead of storing them under user 0.
	if (!empty($save['id'])) {
		intropage_new_user_permission((int) $save['id']);
	}

	return ($save);
}

/**
 * Grants a user the default panel permissions while they have none stored,
 * such as a user created in User Management (whose id does not exist when the
 * save hook runs). Permissions an administrator saved are kept, even when they
 * are all off.
 *
 * @param int $user_id The user viewing the dashboard.
 *
 * @return void
 */
function intropage_ensure_user_permission(int $user_id): void {
	if ($user_id <= 0) {
		return;
	}

	// Creates the row when missing and grants the defaults only while the
	// stored permissions are empty; an administrator's save is never empty.
	intropage_new_user_permission($user_id);
}
