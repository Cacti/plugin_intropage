<?php
/* vim: ts=4
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group, Inc.                           |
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
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/**
 * Dashboard filters for registered panels.
 *
 * A registered panel declares the request variables it understands (see
 * includes/registration.php). When a declared variable's name is in the
 * filter catalog below, Intropage shows that filter in the toolbar of every
 * dashboard holding such a panel, saves the user's choice per dashboard in
 * plugin_intropage_dashboard_filter and passes the value to the panel's
 * update function as $panel['vars'][<name>]. A panel rendered with a value
 * other than the default is rendered transiently: its result is returned to
 * the browser but not stored, so the shared stored result stays unfiltered.
 *
 * The Site and Device filters together are the dashboard's context: a panel
 * that declares 'site' and 'device' (built-in panels declare them in their
 * panellib definition) passes $panel['vars'] to intropage_device_filter(),
 * which narrows its device scope to the chosen site and devices. The Device
 * list holds only devices the user may view, within the chosen site, and a
 * saved device the user can no longer view is dropped before it is used.
 */

/**
 * Returns the filters Intropage can render, keyed by the request-variable
 * name a registered panel declares. Every filter value is a numeric list. To
 * add a filter, add an entry here with a translated 'label', the 'all' text
 * of the first option (value -1, no filter), the 'default' value meaning "no
 * filter", an 'options' callback returning value => label and, optionally,
 * the 'zero' text of option 0 (shown as the summary when only 0 is selected).
 * The callback is called with the user id and the user's saved filters of
 * the dashboard. A 'scoped' filter only accepts and uses values its options
 * offer the user; 'depends' names a filter whose value changes its options.
 *
 * @return array Map of filter name => filter definition.
 */
function intropage_filter_catalog(): array {
	return [
		'site' => [
			'label'   => __('Site', 'intropage'),
			'all'     => __('All Sites', 'intropage'),
			'zero'    => __('No Site', 'intropage'),
			'default' => '-1',
			'options' => 'intropage_filter_site_options',
		],
		'device' => [
			'label'   => __('Device', 'intropage'),
			'all'     => __('All Devices', 'intropage'),
			'default' => '-1',
			'options' => 'intropage_filter_device_options',
			'scoped'  => true,
			'depends' => 'site',
		],
	];
}

/**
 * Tells whether the running Cacti ships the select2 library, whose
 * applySkin() turns a select with the select2-multi-count class into an
 * "N Selected" multi-select. Older releases use jQuery UI MultiSelect.
 *
 * @return bool True when include/js/select2.js exists.
 *
 * @global array $config Cacti global configuration array.
 */
function intropage_filter_select2_supported(): bool {
	global $config;

	return file_exists($config['base_path'] . '/include/js/select2.js');
}

/**
 * Returns the options of the Site filter: "No Site" (0) first, then the Cacti
 * sites ordered by name. A user without simple device permissions is offered
 * only the sites that hold a device the user may view.
 *
 * @param int   $user_id The user the options are for.
 * @param array $saved   The user's saved filters of the dashboard (unused).
 *
 * @return array Map of site id => name.
 */
function intropage_filter_site_options(int $user_id, array $saved = []): array {
	$options = [0 => __('No Site', 'intropage')];

	['simple' => $simple, 'allowed' => $allowed] = intropage_device_scope($user_id);

	if ($simple) {
		$sites = db_fetch_assoc('SELECT id, name
			FROM sites
			ORDER BY name') ?: [];
	} elseif ($allowed !== false) {
		$sites = db_fetch_assoc('SELECT id, name
			FROM sites
			WHERE id IN (SELECT site_id FROM host WHERE id IN (' . $allowed . '))
			ORDER BY name') ?: [];
	} else {
		$sites = [];
	}

	foreach ($sites as $site) {
		$options[(int) $site['id']] = (string) $site['name'];
	}

	return $options;
}

/**
 * Returns the options of the Device filter: the devices the user may view,
 * limited to the saved Site selection when one is saved, ordered by
 * description.
 *
 * @param int   $user_id The user the options are for.
 * @param array $saved   The user's saved filters of the dashboard, as
 *                       returned by intropage_get_dashboard_filters().
 *
 * @return array Map of device id => description.
 */
function intropage_filter_device_options(int $user_id, array $saved = []): array {
	['simple' => $simple, 'allowed' => $allowed, 'cond' => $cond] = intropage_device_filter($user_id, 'AND id');

	if (!$simple && $allowed === false) {
		return [];
	}

	$sites  = $saved['site'] ?? [-1];
	$where  = '';
	$params = [];

	if (cacti_sizeof($sites) && !in_array(-1, $sites, true)) {
		$where  = ' AND site_id IN (' . implode(',', array_fill(0, cacti_sizeof($sites), '?')) . ')';
		$params = $sites;
	}

	$devices = db_fetch_assoc_prepared("SELECT id, description
		FROM host
		WHERE deleted = ''
		$where
		$cond
		ORDER BY description",
		$params) ?: [];

	$options = [];

	foreach ($devices as $device) {
		$options[(int) $device['id']] = (string) $device['description'];
	}

	return $options;
}

/**
 * Returns (and request-caches) the options of a catalog filter for a user's
 * dashboard.
 *
 * @param string $name         The filter name.
 * @param int    $user_id      The user owning the dashboard.
 * @param int    $dashboard_id The dashboard.
 *
 * @return array Map of value => label.
 */
function intropage_filter_options(string $name, int $user_id, int $dashboard_id): array {
	$key = $name . ':' . $user_id . ':' . $dashboard_id;

	if (!isset($GLOBALS['intropage_filter_options'][$key])) {
		$catalog = intropage_filter_catalog();

		$GLOBALS['intropage_filter_options'][$key] = call_user_func($catalog[$name]['options'], $user_id, intropage_get_dashboard_filters($user_id, $dashboard_id));
	}

	return $GLOBALS['intropage_filter_options'][$key];
}

/**
 * Returns the filter values of a user's dashboard that apply now: the saved
 * values, with the values of a scoped filter (such as Device) the user is no
 * longer offered dropped, and the filter reset to -1 (no filter) when none is
 * left. A device the user lost access to, or one outside the chosen site, is
 * so never passed to a panel.
 *
 * @param int $user_id      The user owning the dashboard.
 * @param int $dashboard_id The dashboard.
 *
 * @return array Map of filter name => list of integers.
 */
function intropage_effective_dashboard_filters(int $user_id, int $dashboard_id): array {
	$filters = intropage_get_dashboard_filters($user_id, $dashboard_id);

	foreach (intropage_filter_catalog() as $name => $filter) {
		if (empty($filter['scoped']) || !isset($filters[$name]) || in_array(-1, $filters[$name], true)) {
			continue;
		}

		$options = intropage_filter_options($name, $user_id, $dashboard_id);
		$kept    = array_values(array_filter($filters[$name], function ($value) use ($options) {
			return isset($options[$value]);
		}));

		$filters[$name] = cacti_sizeof($kept) ? $kept : [-1];
	}

	return $filters;
}

/**
 * Returns the request_vars a panel definition declares to follow the
 * dashboard's Site and Device filters. A panel that declares them is
 * reloaded when either filter changes and receives both in $panel['vars'],
 * to pass to intropage_device_filter().
 *
 * @return array The 'site' and 'device' request variable declarations.
 */
function intropage_context_request_vars(): array {
	return [
		['name' => 'site', 'type' => 'numeric_list', 'default' => '-1'],
		['name' => 'device', 'type' => 'numeric_list', 'default' => '-1'],
	];
}

/**
 * Returns the ids of the devices a panel's context variables select: the
 * devices at the chosen sites and among the chosen devices, or null when
 * neither 'site' nor 'device' narrows the context (absent, empty or -1).
 * Permissions are not applied here; see intropage_device_filter().
 *
 * @param array $vars The panel's variables ($panel['vars']); each value a
 *                    list of integers or a comma separated string.
 *
 * @return array<int>|null The device ids, or null when nothing is chosen.
 */
function intropage_context_hosts(array $vars): ?array {
	$where  = '';
	$params = [];

	foreach (['site' => 'site_id', 'device' => 'id'] as $name => $column) {
		$list = isset($vars[$name]) ? intropage_parse_numeric_list($vars[$name]) : null;

		if (!cacti_sizeof($list) || in_array(-1, $list, true)) {
			continue;
		}

		$where .= ' AND ' . $column . ' IN (' . implode(',', array_fill(0, cacti_sizeof($list), '?')) . ')';
		$params = array_merge($params, $list);
	}

	if ($where === '') {
		return null;
	}

	$rows = db_fetch_assoc_prepared("SELECT id
		FROM host
		WHERE deleted = ''" . $where,
		$params) ?: [];

	return array_map('intval', array_column($rows, 'id'));
}

/**
 * Tells (and request-caches) whether the dashboard filter table exists, so
 * the filter code stays inert until the schema upgrade has run.
 *
 * @return bool True when plugin_intropage_dashboard_filter exists.
 */
function intropage_filters_available(): bool {
	if (!isset($GLOBALS['intropage_filters_available'])) {
		$GLOBALS['intropage_filters_available'] = (bool) db_table_exists('plugin_intropage_dashboard_filter');
	}

	return $GLOBALS['intropage_filters_available'];
}

/**
 * Discards the request caches of the filter code.
 *
 * @return void
 */
function intropage_filter_reset_cache(): void {
	unset($GLOBALS['intropage_filters_available'], $GLOBALS['intropage_dashboard_filters'], $GLOBALS['intropage_filter_options']);
}

/**
 * Returns the saved filter values of a user's dashboard, each normalized to
 * a list of integers. Rows whose name is not in the catalog are ignored.
 *
 * @param int $user_id      The user owning the dashboard.
 * @param int $dashboard_id The dashboard.
 *
 * @return array Map of filter name => list of integers.
 */
function intropage_get_dashboard_filters(int $user_id, int $dashboard_id): array {
	$key = $user_id . ':' . $dashboard_id;

	if (isset($GLOBALS['intropage_dashboard_filters'][$key])) {
		return $GLOBALS['intropage_dashboard_filters'][$key];
	}

	$filters = [];

	if (intropage_filters_available()) {
		$catalog = intropage_filter_catalog();

		$rows = db_fetch_assoc_prepared('SELECT name, value
			FROM plugin_intropage_dashboard_filter
			WHERE user_id = ?
			AND dashboard_id = ?',
			[$user_id, $dashboard_id]) ?: [];

		foreach ($rows as $row) {
			if (isset($catalog[$row['name']])) {
				$filters[$row['name']] = intropage_numeric_list_value($row['value'], $catalog[$row['name']]['default']);
			}
		}

		// values chosen in this session apply over the saved defaults
		foreach (intropage_session_dashboard_filters($user_id, $dashboard_id) as $name => $list) {
			if (isset($catalog[$name])) {
				$filters[$name] = $list;
			}
		}
	}

	$GLOBALS['intropage_dashboard_filters'][$key] = $filters;

	return $filters;
}

/**
 * Returns the filter values chosen in this session for a dashboard of the
 * session user. They apply over the saved values until the user saves them
 * or the session ends.
 *
 * @param int $user_id      The user owning the dashboard.
 * @param int $dashboard_id The dashboard.
 *
 * @return array Map of filter name => list of integers.
 */
function intropage_session_dashboard_filters(int $user_id, int $dashboard_id): array {
	if ((int) ($_SESSION['sess_user_id'] ?? 0) !== $user_id || !isset($_SESSION['intropage_filters'][$dashboard_id]) || !is_array($_SESSION['intropage_filters'][$dashboard_id])) {
		return [];
	}

	return $_SESSION['intropage_filters'][$dashboard_id];
}

/**
 * Validates one filter value of a user's dashboard. The name must be in the
 * catalog and the value a numeric list (comma separated string or array);
 * an empty value or one containing -1 becomes -1 (no filter).
 *
 * @param int    $user_id      The user owning the dashboard.
 * @param int    $dashboard_id The dashboard.
 * @param string $name         The filter name.
 * @param mixed  $value        The selected values.
 *
 * @return array|false The list of integers, or false when rejected.
 */
function intropage_validate_dashboard_filter(int $user_id, int $dashboard_id, string $name, $value) {
	$catalog = intropage_filter_catalog();

	if (!isset($catalog[$name]) || $dashboard_id <= 0 || !intropage_filters_available()) {
		return false;
	}

	$list = intropage_parse_numeric_list($value);

	if ($list === null) {
		return false;
	}

	if (!cacti_sizeof($list) || in_array(-1, $list, true)) {
		return [-1];
	}

	if (!empty($catalog[$name]['scoped'])) {
		// Only values the user is offered, e.g. devices the user may view.
		$options = intropage_filter_options($name, $user_id, $dashboard_id);

		foreach ($list as $item) {
			if (!isset($options[$item])) {
				return false;
			}
		}
	}

	return $list;
}

/**
 * Saves one filter value of a user's dashboard as its default, validated by
 * intropage_validate_dashboard_filter().
 *
 * @param int    $user_id      The user owning the dashboard.
 * @param int    $dashboard_id The dashboard.
 * @param string $name         The filter name.
 * @param mixed  $value        The selected values.
 *
 * @return array|false The saved list of integers, or false when rejected or
 *                     the write fails.
 */
function intropage_save_dashboard_filter(int $user_id, int $dashboard_id, string $name, $value) {
	$list = intropage_validate_dashboard_filter($user_id, $dashboard_id, $name, $value);

	if ($list === false) {
		return false;
	}

	$saved = db_execute_prepared('INSERT INTO plugin_intropage_dashboard_filter
		(user_id, dashboard_id, name, value)
		VALUES (?, ?, ?, ?)
		ON DUPLICATE KEY UPDATE value = VALUES(value)',
		[$user_id, $dashboard_id, $name, implode(',', $list)]);

	unset($GLOBALS['intropage_dashboard_filters'][$user_id . ':' . $dashboard_id], $GLOBALS['intropage_filter_options']);

	return $saved ? $list : false;
}

/**
 * Sets one filter value of the session user's dashboard for this session
 * only, validated by intropage_validate_dashboard_filter().
 *
 * @param int    $user_id      The session user owning the dashboard.
 * @param int    $dashboard_id The dashboard.
 * @param string $name         The filter name.
 * @param mixed  $value        The selected values.
 *
 * @return array|false The list of integers, or false when rejected.
 */
function intropage_set_session_dashboard_filter(int $user_id, int $dashboard_id, string $name, $value) {
	if ((int) ($_SESSION['sess_user_id'] ?? 0) !== $user_id) {
		return false;
	}

	$list = intropage_validate_dashboard_filter($user_id, $dashboard_id, $name, $value);

	if ($list === false) {
		return false;
	}

	$_SESSION['intropage_filters'][$dashboard_id][$name] = $list;

	unset($GLOBALS['intropage_dashboard_filters'][$user_id . ':' . $dashboard_id], $GLOBALS['intropage_filter_options']);

	return $list;
}

/**
 * Returns the dashboard a user sees first after logging in: the one set with
 * the Default button while the user still has it, else the user's first
 * dashboard.
 *
 * @param int $user_id The user.
 *
 * @return int The dashboard id.
 */
function intropage_default_dashboard(int $user_id): int {
	$default = (int) read_user_setting('intropage_default_dashboard', 0, false, $user_id);

	if ($default > 0) {
		$owned = db_fetch_cell_prepared('SELECT COUNT(*)
			FROM plugin_intropage_dashboard
			WHERE user_id = ?
			AND dashboard_id = ?',
			[$user_id, $default]);

		if ($owned > 0) {
			return $default;
		}
	}

	$first = (int) db_fetch_cell_prepared('SELECT MIN(dashboard_id)
		FROM plugin_intropage_dashboard
		WHERE user_id = ?',
		[$user_id]);

	return $first > 0 ? $first : 1;
}

/**
 * Handles intropage_action=savefilters: saves the filter values that apply
 * now to the posted dashboard of the current user as the values the
 * dashboard opens with in later sessions.
 *
 * @param int $user_id The current user.
 *
 * @return string A JSON reply: {"success":true} or {"success":false}.
 */
function intropage_action_save_filters(int $user_id): string {
	$dashboard_id = intropage_owned_request_dashboard($user_id);

	if ($dashboard_id === 0) {
		return (string) json_encode(['success' => false]);
	}

	$saved = true;

	foreach (intropage_effective_dashboard_filters($user_id, $dashboard_id) as $name => $list) {
		if (intropage_save_dashboard_filter($user_id, $dashboard_id, $name, $list) === false) {
			$saved = false;
		}
	}

	unset($GLOBALS['intropage_dashboard_filters'], $GLOBALS['intropage_filter_options']);

	// keep the unsaved selection in place unless every value was saved
	if (!$saved) {
		return (string) json_encode(['success' => false]);
	}

	unset($_SESSION['intropage_filters'][$dashboard_id]);

	return (string) json_encode(['success' => true]);
}

/**
 * Handles intropage_action=setdefault: makes the posted dashboard the one the
 * current user sees first after logging in.
 *
 * @param int $user_id The current user.
 *
 * @return string A JSON reply: {"success":true} or {"success":false}.
 */
function intropage_action_set_default(int $user_id): string {
	$dashboard_id = intropage_owned_request_dashboard($user_id);

	if ($dashboard_id === 0) {
		return (string) json_encode(['success' => false]);
	}

	set_user_setting('intropage_default_dashboard', $dashboard_id, $user_id);

	return (string) json_encode(['success' => true]);
}

/**
 * Returns the posted dashboard_id when the dashboard belongs to the user.
 *
 * @param int $user_id The user.
 *
 * @return int The dashboard id, or 0 when it is not the user's.
 */
function intropage_owned_request_dashboard(int $user_id): int {
	$dashboard_id = (int) get_filter_request_var('dashboard_id');

	if ($dashboard_id <= 0) {
		return 0;
	}

	$owned = db_fetch_cell_prepared('SELECT COUNT(*)
		FROM plugin_intropage_dashboard
		WHERE user_id = ?
		AND dashboard_id = ?',
		[$user_id, $dashboard_id]);

	return $owned > 0 ? $dashboard_id : 0;
}

/**
 * Forgets a removed dashboard as the user's default, so a dashboard created
 * later with the same id does not become the default by chance.
 *
 * @param int $user_id      The user.
 * @param int $dashboard_id The removed dashboard.
 *
 * @return void
 */
function intropage_forget_default_dashboard(int $user_id, int $dashboard_id): void {
	if ((int) read_user_setting('intropage_default_dashboard', 0, false, $user_id) === $dashboard_id) {
		set_user_setting('intropage_default_dashboard', 0, $user_id);
	}
}

/**
 * Deletes the saved filters of one dashboard of a user, or of all of the
 * user's dashboards, along with the values chosen in this session when the
 * user is the session user.
 *
 * @param int $user_id      The user.
 * @param int $dashboard_id The dashboard, or 0 for every dashboard.
 *
 * @return void
 */
function intropage_delete_dashboard_filters(int $user_id, int $dashboard_id = 0): void {
	if ((int) ($_SESSION['sess_user_id'] ?? 0) === $user_id) {
		if ($dashboard_id > 0) {
			unset($_SESSION['intropage_filters'][$dashboard_id]);
		} else {
			unset($_SESSION['intropage_filters']);
		}
	}

	if (!intropage_filters_available()) {
		return;
	}

	if ($dashboard_id > 0) {
		db_execute_prepared('DELETE FROM plugin_intropage_dashboard_filter
			WHERE user_id = ?
			AND dashboard_id = ?',
			[$user_id, $dashboard_id]);
	} else {
		db_execute_prepared('DELETE FROM plugin_intropage_dashboard_filter
			WHERE user_id = ?',
			[$user_id]);
	}

	unset($GLOBALS['intropage_dashboard_filters'], $GLOBALS['intropage_filter_options']);
}

/**
 * Copies the saved filters of one dashboard to another, used when a user
 * takes over a shared dashboard.
 *
 * @param int $from_user      The owner of the source dashboard.
 * @param int $from_dashboard The source dashboard.
 * @param int $to_user        The owner of the new dashboard.
 * @param int $to_dashboard   The new dashboard.
 *
 * @return void
 */
function intropage_copy_dashboard_filters(int $from_user, int $from_dashboard, int $to_user, int $to_dashboard): void {
	if (!intropage_filters_available()) {
		return;
	}

	db_execute_prepared('INSERT INTO plugin_intropage_dashboard_filter
		(user_id, dashboard_id, name, value)
		SELECT ?, ?, name, value
		FROM plugin_intropage_dashboard_filter
		WHERE user_id = ?
		AND dashboard_id = ?
		ON DUPLICATE KEY UPDATE value = VALUES(value)',
		[$to_user, $to_dashboard, $from_user, $from_dashboard]);

	unset($GLOBALS['intropage_dashboard_filters']);
}

/**
 * Deletes the saved filters of users that no longer exist, a bounded number
 * per call. Companion of intropage_purge_orphan_rows().
 *
 * @param int $limit The most rows deleted per call.
 *
 * @return void
 */
function intropage_purge_orphan_filters(int $limit): void {
	if (!intropage_filters_available()) {
		return;
	}

	db_execute('DELETE FROM plugin_intropage_dashboard_filter
		WHERE user_id NOT IN (SELECT id FROM user_auth)
		LIMIT ' . max(1, $limit));
}

/**
 * Returns the request variables of a registered panel that name a catalog
 * filter and have a type a filter value can be passed as (numeric_list, or
 * string for the comma separated form).
 *
 * @param string $panel_id The panel id.
 *
 * @return array List of the matching request-variable definitions.
 */
function intropage_panel_filter_vars(string $panel_id): array {
	$declared = intropage_registration_request_vars()[$panel_id] ?? [];
	$catalog  = intropage_filter_catalog();
	$vars     = [];

	foreach ($declared as $var) {
		if (!is_array($var)) {
			continue;
		}

		$name = (string) ($var['name'] ?? '');
		$type = (string) ($var['type'] ?? 'string');

		if (isset($catalog[$name]) && in_array($type, ['numeric_list', 'string'], true)) {
			$vars[] = $var;
		}
	}

	return $vars;
}

/**
 * Returns the catalog filters a dashboard shows: those declared by at least
 * one registered panel placed on it, in catalog order.
 *
 * @param int $user_id      The user owning the dashboard.
 * @param int $dashboard_id The dashboard.
 *
 * @return array List of filter names.
 */
function intropage_dashboard_filter_names(int $user_id, int $dashboard_id): array {
	if (!intropage_filters_available()) {
		return [];
	}

	$panels = db_fetch_assoc_prepared('SELECT DISTINCT pd.panel_id
		FROM plugin_intropage_panel_dashboard AS pda
		INNER JOIN plugin_intropage_panel_data AS pd
		ON pd.id = pda.panel_id
		WHERE pda.user_id = ?
		AND pda.dashboard_id = ?',
		[$user_id, $dashboard_id]) ?: [];

	$declared = [];

	foreach ($panels as $panel) {
		foreach (intropage_panel_filter_vars((string) $panel['panel_id']) as $var) {
			$declared[$var['name']] = true;
		}
	}

	return array_values(array_filter(array_keys(intropage_filter_catalog()), function ($name) use ($declared) {
		return isset($declared[$name]);
	}));
}

/**
 * Works out the filter state of a panel on a user's dashboard: the variables
 * to pass to its update function and whether any of them filters the result
 * (differs from the declared default, or the catalog default when none is
 * declared, which is what the stored, unfiltered result was rendered for).
 *
 * @param string $panel_id     The panel id.
 * @param int    $user_id      The user viewing the dashboard.
 * @param int    $dashboard_id The dashboard.
 *
 * @return array 'names' (declared catalog filters), 'vars' (name => value,
 *               a list of integers for numeric_list and a comma separated
 *               string for string declarations), 'active' (bool) and
 *               'title' (a description of the active filters).
 */
function intropage_panel_filter_state(string $panel_id, int $user_id, int $dashboard_id): array {
	$state = ['names' => [], 'vars' => [], 'active' => false, 'title' => ''];

	$declared = intropage_panel_filter_vars($panel_id);

	if (!cacti_sizeof($declared)) {
		return $state;
	}

	$catalog = intropage_filter_catalog();
	$saved   = intropage_effective_dashboard_filters($user_id, $dashboard_id);
	$active  = [];

	foreach ($declared as $var) {
		$name = $var['name'];

		$state['names'][] = $name;

		if (!isset($saved[$name])) {
			continue;
		}

		$value = $saved[$name];

		$state['vars'][$name] = ($var['type'] === 'numeric_list') ? $value : implode(',', $value);

		// The stored result is what the poller renders without vars, i.e. at
		// the declared default; only that value may reuse it.
		$default = intropage_numeric_list_value(null, $var['default'] ?? $catalog[$name]['default']);

		if (intropage_sorted_list($value) !== intropage_sorted_list($default)) {
			$active[$name] = $value;
		}
	}

	if (cacti_sizeof($active)) {
		$state['active'] = true;
		$state['title']  = intropage_filter_title($active, $user_id, $dashboard_id);
	}

	return $state;
}

/**
 * Returns a sorted copy of a list of integers, so lists can be compared
 * regardless of order.
 *
 * @param array $list The list.
 *
 * @return array The sorted list.
 */
function intropage_sorted_list(array $list): array {
	sort($list);

	return $list;
}

/**
 * Describes active filters for the filtered indicator's tooltip, e.g.
 * "Filtered by Site: No Site, Prague".
 *
 * @param array $active       Map of filter name => list of selected values.
 * @param int   $user_id      The user owning the dashboard.
 * @param int   $dashboard_id The dashboard.
 *
 * @return string The description (not HTML-escaped).
 */
function intropage_filter_title(array $active, int $user_id, int $dashboard_id): string {
	$catalog = intropage_filter_catalog();
	$parts   = [];

	foreach ($active as $name => $values) {
		$options = [-1 => $catalog[$name]['all']] + intropage_filter_options($name, $user_id, $dashboard_id);
		$labels  = [];

		foreach ($values as $value) {
			$labels[] = $options[$value] ?? '#' . $value;
		}

		$parts[] = $catalog[$name]['label'] . ': ' . implode(', ', $labels);
	}

	return __('Filtered by %s', implode('; ', $parts), 'intropage');
}

/**
 * Builds the filter controls of a dashboard's toolbar: one multi-select per
 * catalog filter declared by a panel on the dashboard. Its first option is
 * the filter's 'all' option (value -1), selected when the saved value is -1
 * or nothing is saved; otherwise the saved values are selected. On cores that
 * ship select2 the select carries core's select2-multi-count class (core's
 * applySkin() turns it into an "N Selected" multi-select), otherwise the
 * multiselect class for jQuery UI MultiSelect (see js/intropage.js).
 *
 * @param int $user_id      The user owning the dashboard.
 * @param int $dashboard_id The dashboard.
 *
 * @return string The markup, or '' when the dashboard has no filters.
 */
function intropage_filter_toolbar(int $user_id, int $dashboard_id): string {
	$names = intropage_dashboard_filter_names($user_id, $dashboard_id);

	if (!cacti_sizeof($names)) {
		return '';
	}

	$catalog = intropage_filter_catalog();
	$saved   = intropage_effective_dashboard_filters($user_id, $dashboard_id);
	$select2 = intropage_filter_select2_supported();
	$html    = '';

	foreach ($names as $name) {
		$filter   = $catalog[$name];
		$selected = $saved[$name] ?? [-1];

		if (!cacti_sizeof($selected) || in_array(-1, $selected, true)) {
			$selected = [-1];
		}

		$html .= "<select id='intropage_filter_" . html_escape($name) . "' class='intropage_filter " . ($select2 ? 'select2-multi-count' : 'multiselect') . "' multiple='multiple'" .
			" data-filter='" . html_escape($name) . "'" .
			" title='" . html_escape($filter['label']) . "'" .
			" aria-label='" . html_escape($filter['label']) . "'";

		if (isset($filter['depends'])) {
			$html .= " data-depends='" . html_escape($filter['depends']) . "'";
		}

		if ($select2) {
			$html .= " data-select-all-value='-1'" .
				" data-select-all-text='" . html_escape($filter['all']) . "'" .
				" data-select-count-text='" . __esc('Selected', 'intropage') . "'";

			if (isset($filter['zero'])) {
				$html .= " data-select-zero-value='0' data-select-zero-text='" . html_escape($filter['zero']) . "'";
			}
		} else {
			$html .= " data-none-text='" . html_escape($filter['all']) . "'" .
				" data-selected-text='" . __esc('# Selected', 'intropage') . "'";
		}

		$html .= '>';

		$options = [-1 => $filter['all']] + intropage_filter_options($name, $user_id, $dashboard_id);

		// Keep saved values whose option is gone (e.g. a deleted site) as
		// selected placeholders, so the control shows the filter that applies
		// and choosing another value is saved.
		foreach ($selected as $value) {
			if (!isset($options[$value])) {
				$options[$value] = '#' . $value;
			}
		}

		foreach ($options as $value => $label) {
			$html .= "<option value='" . (int) $value . "'" . (in_array((int) $value, $selected, true) ? " selected='selected'" : '') . '>' . html_escape($label) . '</option>';
		}

		$html .= '</select>&nbsp; &nbsp;';
	}

	return $html;
}

/**
 * Builds the dashboard's filter area: a stable container that is always
 * present in the toolbar, empty when no panel on the dashboard declares a
 * catalog filter. Returned on its own by intropage_action=filterbar so the
 * dashboard can refresh it after a panel is added or removed.
 *
 * @param int $user_id      The user owning the dashboard.
 * @param int $dashboard_id The dashboard.
 *
 * @return string The <span id='intropage_filterbar'> markup, with a Save
 *                button when the dashboard has filters.
 */
function intropage_filter_bar(int $user_id, int $dashboard_id): string {
	$toolbar = intropage_filter_toolbar($user_id, $dashboard_id);

	if ($toolbar !== '') {
		$toolbar .= "<input type='button' class='ui-button ui-corner-all ui-widget' id='intropage_save_filters' value='" . __esc('Save', 'intropage') . "'" .
			" title='" . __esc('Save the Site and Device filters of this dashboard. Changes you do not save last until you log out.', 'intropage') . "'>&nbsp;";
	}

	return "<span id='intropage_filterbar'>" . $toolbar . '</span>';
}

/**
 * Handles intropage_action=filter: sets a dashboard filter value posted by
 * the toolbar multi-select for the rest of the current user's session, after
 * checking that the dashboard is theirs. The Save button keeps it for later
 * sessions.
 *
 * @param int $user_id The current user.
 *
 * @return string A JSON reply: {"success":true,"value":"1,2"} or {"success":false}.
 */
function intropage_action_filter(int $user_id): string {
	$dashboard_id = (int) get_filter_request_var('dashboard_id');
	$name         = (string) get_nfilter_request_var('name');

	$owned = db_fetch_cell_prepared('SELECT COUNT(*)
		FROM plugin_intropage_dashboard
		WHERE user_id = ?
		AND dashboard_id = ?',
		[$user_id, $dashboard_id]);

	$saved = ($owned > 0) ? intropage_set_session_dashboard_filter($user_id, $dashboard_id, $name, get_nfilter_request_var('value')) : false;

	if ($saved === false) {
		return (string) json_encode(['success' => false]);
	}

	return (string) json_encode(['success' => true, 'value' => implode(',', $saved)]);
}

/**
 * Keeps the result of a transient (filtered) panel render for this request
 * instead of storing it. Called by save_panel_result().
 *
 * @param array $panel The panel, including 'id', 'data' and 'alarm'.
 *
 * @return void
 */
function intropage_transient_store(array $panel): void {
	$GLOBALS['intropage_transient_results'][(int) ($panel['id'] ?? 0)] = [
		'data'  => (string) ($panel['data'] ?? ''),
		'alarm' => (string) ($panel['alarm'] ?? 'grey'),
	];
}

/**
 * Returns and forgets the transient result kept for a panel data row.
 *
 * @param int $id The panel data row id.
 *
 * @return array|null The 'data' and 'alarm' kept, or null when none.
 */
function intropage_transient_take(int $id): ?array {
	$result = $GLOBALS['intropage_transient_results'][$id] ?? null;

	unset($GLOBALS['intropage_transient_results'][$id]);

	return $result;
}

/**
 * Returns the render cache key of a transient panel render: the panel data
 * row, the height it is rendered at and a hash of the filter values passed.
 *
 * @param array $panel The panel about to be rendered, with 'id', 'height'
 *                     and 'vars'.
 *
 * @return array{0: int, 1: string, 2: string} Panel data id, height and vars hash.
 */
function intropage_render_cache_key(array $panel): array {
	return [(int) $panel['id'], (string) ($panel['height'] ?? 'normal'), hash('sha256', (string) json_encode($panel['vars'] ?? []))];
}

/**
 * Returns a cached transient render made within the panel's refresh interval.
 *
 * @param array $key     The key from intropage_render_cache_key().
 * @param int   $refresh The panel's refresh interval in seconds.
 *
 * @return array|null The 'data' and 'alarm' kept, or null when there is no
 *                    fresh render.
 */
function intropage_render_cache_get(array $key, int $refresh): ?array {
	$row = db_fetch_row_prepared('SELECT data, alarm
		FROM plugin_intropage_panel_render_cache
		WHERE panel_data_id = ?
		AND height = ?
		AND vars_hash = ?
		AND rendered_at > NOW() - INTERVAL ? SECOND',
		array_merge($key, [$refresh]));

	if (!is_array($row) || !cacti_sizeof($row)) {
		return null;
	}

	return ['data' => (string) ($row['data'] ?? ''), 'alarm' => (string) ($row['alarm'] ?? 'grey')];
}

/**
 * Keeps a transient render for reuse within the panel's refresh interval and
 * drops the panel's renders that are older than that.
 *
 * @param array $key     The key from intropage_render_cache_key().
 * @param array $result  The 'data' and 'alarm' of the render.
 * @param int   $refresh The panel's refresh interval in seconds.
 *
 * @return void
 */
function intropage_render_cache_put(array $key, array $result, int $refresh): void {
	db_execute_prepared('DELETE FROM plugin_intropage_panel_render_cache
		WHERE panel_data_id = ?
		AND rendered_at < NOW() - INTERVAL ? SECOND',
		[$key[0], $refresh]);

	db_execute_prepared('REPLACE INTO plugin_intropage_panel_render_cache
		(panel_data_id, height, vars_hash, data, alarm, rendered_at)
		VALUES (?, ?, ?, ?, ?, NOW())',
		array_merge($key, [$result['data'], $result['alarm']]));
}

/**
 * Drops cached transient renders older than a day or of panel data rows that
 * no longer exist, a bounded number per call. Companion of
 * intropage_purge_orphan_rows(), run by the poller.
 *
 * @param int $limit The most rows deleted per call.
 *
 * @return void
 */
function intropage_purge_render_cache(int $limit): void {
	if (!db_table_exists('plugin_intropage_panel_render_cache')) {
		return;
	}

	db_execute('DELETE FROM plugin_intropage_panel_render_cache
		WHERE rendered_at < NOW() - INTERVAL 1 DAY
		OR panel_data_id NOT IN (SELECT id FROM plugin_intropage_panel_data)
		LIMIT ' . max(1, $limit));
}

/**
 * Drops the cached transient renders of a user's own panels, for example
 * after the user picked another timespan, so the next load renders them
 * anew. System panels render as user 0 and do not depend on the viewer's
 * settings, so their shared renders stay.
 *
 * @param int $user_id The user whose panel renders are dropped.
 *
 * @return void
 */
function intropage_render_cache_forget_user(int $user_id): void {
	if ($user_id <= 0 || !db_table_exists('plugin_intropage_panel_render_cache')) {
		return;
	}

	db_execute_prepared('DELETE rc
		FROM plugin_intropage_panel_render_cache AS rc
		INNER JOIN plugin_intropage_panel_data AS pd
		ON pd.id = rc.panel_data_id
		WHERE pd.user_id = ?',
		[$user_id]);
}

/**
 * Runs a render callback as the given session user with core's per-user
 * session caches removed, and puts the session back as it was afterwards,
 * also when the callback throws. Anything the callback wrote to the session
 * is discarded with it.
 *
 * Core releases intropage supports (see compat in INFO) cache realms, user
 * settings, realm names, tree and simple permissions and the theme in the
 * session without the user id they belong to, and answer from that cache
 * before they look at $_SESSION['sess_user_id']. Switching only the session
 * user would scope the render with whatever user the session last held. The
 * keys are the ones core's auth_clear_session_caches() clears (not in every
 * supported release, so listed here; it also clears global settings and the
 * language), plus the permissions key.
 *
 * @param int      $user_id The user the callback runs as.
 * @param callable $render  The render callback; called without arguments.
 *
 * @return mixed What the callback returned.
 */
function intropage_render_as_session_user(int $user_id, callable $render): mixed {
	$saved = $_SESSION ?? [];

	foreach (['sess_user_realms', 'sess_user_config_array', 'sess_config_array', 'sess_auth_names', 'sess_tree_perms', 'sess_simple_perms', 'sess_simple_template_perms', 'selected_theme', 'sess_user_language', 'sess_user_perms_key'] as $key) {
		unset($_SESSION[$key]);
	}

	intropage_poller_impersonate($user_id);

	try {
		return $render();
	} finally {
		$_SESSION = $saved;
	}
}

/**
 * Runs a panel's update function for the poller. The poller renders the due
 * panels of every user in one process, so each render runs as the panel data
 * row's user without the session caches left behind by the row rendered before
 * it (see intropage_render_as_session_user()).
 *
 * @param string $function The panel's update function.
 * @param array  $panel    The panel to render, as returned by get_panel().
 * @param int    $user_id  The user the panel data belongs to (0 for system panels).
 *
 * @return mixed What the update function returned.
 */
function intropage_poller_render(string $function, array $panel, int $user_id): mixed {
	return intropage_render_as_session_user($user_id, fn () => $function($panel, $user_id));
}

/**
 * Runs a panel's update function. A user-level panel renders in the viewer's
 * own session. A system panel (panel data owned by user 0) renders as user 0,
 * the same as in the poller, because its result is shared by every viewer:
 * it runs through intropage_render_as_session_user(), so the viewer's cached
 * realms, settings and permissions are not used and the viewer's session is
 * put back as it was afterwards, also when the update function throws.
 *
 * Precondition: the caller has closed the session (session_write_close()).
 * While the session is still active a system panel is not rendered and false
 * is returned, because an exit inside the panel would skip the restore and
 * store user 0 in the viewer's session; such a panel keeps its stored result,
 * which the poller renders as user 0.
 *
 * @param string $function The panel's update function.
 * @param array  $panel    The panel to render.
 * @param int    $user_id  The user the panel data belongs to (0 for system panels).
 * @param mixed  ...$args  Extra arguments for the update function, such as the
 *                         timespan the timespan selector passes.
 *
 * @return bool True when the update function ran.
 */
function intropage_panel_render(string $function, array $panel, int $user_id, ...$args): bool {
	if ($user_id !== 0) {
		$function($panel, $user_id, ...$args);

		return true;
	}

	if (session_status() === PHP_SESSION_ACTIVE) {
		return false;
	}

	intropage_render_as_session_user(0, fn () => $function($panel, $user_id, ...$args));

	return true;
}

/**
 * Runs a panel's update function on behalf of a dashboard view and returns
 * the data to display. The panel receives the dashboard's filter values in
 * $panel['vars']. The stored result is rendered unfiltered at the panel data
 * row's height (what the poller uses), so when a filter is active or the
 * panel's height on this dashboard differs, the panel is rendered
 * transiently at that height and the buffered result is returned (with a
 * 'filtered' description when filtered) while the stored row stays
 * untouched; otherwise the panel is updated and stored as before when forced
 * or due. A stored chart (markup holding a script) is refreshed on every
 * load; a transient render, charts included, is reused from the render cache
 * until the panel's refresh interval has passed. System panels render as
 * user 0 (see intropage_panel_render()).
 *
 * @param string $function      The panel's update function.
 * @param array  $panel         The panel, as returned by get_panel().
 * @param int    $user_id       The user the panel data belongs to (0 for system panels).
 * @param bool   $forced_update Whether the user forced the update.
 * @param int    $viewer_id     The user viewing the dashboard.
 * @param int    $dashboard_id  The dashboard being viewed.
 * @param string $height        The panel's height on the dashboard being viewed;
 *                              empty for the panel data row's height.
 *
 * @return array The panel data as returned by get_panel_data(), plus
 *               'filtered' when the result is filtered.
 */
function intropage_panel_view_data(string $function, array $panel, int $user_id, bool $forced_update, int $viewer_id, int $dashboard_id, string $height = ''): array {
	$state = intropage_panel_filter_state((string) $panel['panel_id'], $viewer_id, $dashboard_id);

	$panel['vars'] = $state['vars'];

	$resized = $height !== '' && $height !== ($panel['height'] ?? 'normal');

	if (!$state['active'] && !$resized) {
		// Chart markup is always refreshed, as the stored chart may be stale.
		$chart = str_contains((string) ($panel['panel']['data'] ?? ''), '<script');

		if ($forced_update || $chart || time() > ($panel['last'] + $panel['refresh'])) {
			intropage_panel_render($function, $panel, $user_id);
		}

		return get_panel_data((int) $panel['id'], $user_id);
	}

	if ($resized) {
		$panel['height'] = $height;
	}

	$panel['transient'] = true;

	$key    = intropage_render_cache_key($panel);
	$result = $forced_update ? null : intropage_render_cache_get($key, (int) $panel['refresh']);

	if ($result === null) {
		intropage_panel_render($function, $panel, $user_id);

		$result = intropage_transient_take((int) $panel['id']);

		if ($result !== null) {
			intropage_render_cache_put($key, $result, (int) $panel['refresh']);
		}
	}

	$data = get_panel_data((int) $panel['id'], $user_id);

	if ($result === null) {
		if (!$state['active']) {
			return $data;
		}

		// Never show the shared, unfiltered stored result as filtered.
		$result = ['data' => '', 'alarm' => 'grey'];
	}

	$nonce = function_exists('plugin_intropage_csp_nonce') ? plugin_intropage_csp_nonce() : '';

	$data['data']  = str_replace('###INTROPAGE_CSP_NONCE###', $nonce, $result['data']);
	$data['alarm'] = $result['alarm'];

	if ($state['active']) {
		$data['filtered'] = $state['title'];
	}

	return $data;
}
