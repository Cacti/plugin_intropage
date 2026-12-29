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

define('PANEL_SYSTEM', 0);
define('PANEL_USER',   1);

// Third-party panel registration API (intropage_register_panel() et al.)
include_once(__DIR__ . '/registration.php');

// Dashboard filters (Site multi-select) passed to registered panels
include_once(__DIR__ . '/filters.php');

// Dataset contract, permission-scoped cache, timing telemetry, and dashboard JSON helpers
include_once(__DIR__ . '/intropage_enhancements.php');

if (isset($run_from_poller)) {
	$_SESSION['sess_user_id'] = 0;
}

/**
 * Returns a comma-separated list of device ids the given user is
 * permitted to see, temporarily disabling their 'hide_disabled' user
 * setting so disabled devices aren't excluded from the scope
 * calculation. Called from intropage_device_scope() to resolve a
 * non-simple-permission user's allowed device set.
 *
 * @param int|string $user_id The Cacti user id to resolve allowed
 *                            devices for.
 *
 * @return string|false Comma-separated allowed device ids, or false if
 *                      the user has no visible devices.
 */
function intropage_get_allowed_devices($user_id) {
	$x  = 0;
	$us = read_user_setting('hide_disabled', false, false, $user_id);

	if ($us == 'on') {
		set_user_setting('hide_disabled', '', $user_id);
	}

	try {
		$allowed = get_allowed_devices('', 'null', '-1', $x, (int) $user_id);
	} finally {
		// Put the stored preference back even when the lookup throws
		if ($us == 'on') {
			set_user_setting('hide_disabled', 'on', $user_id);
		}
	}

	if (cacti_count($allowed)) {
		return implode(',', array_column($allowed, 'id'));
	} else {
		return false;
	}
}

/**
 * Resolve a user's device-visibility scope for panel queries.
 *
 * Panels restrict their host queries to the devices a user may see. A user with
 * simple device permissions can see every device, so no host filter is needed;
 * otherwise the panel constrains its query to the allowed host ids. This wraps
 * the two-call permission preamble the panels would otherwise repeat. The
 * caller formats its own IN() clause from 'allowed', because the column and any
 * "AND" prefix differ between panels.
 *
 * @param int|string $user_id Cacti user id whose permissions to resolve.
 *
 * @return array{simple: bool, allowed: string|false}
 *                                                    simple  - true when the user sees every device (no filter needed).
 *                                                    allowed - comma-separated allowed host ids, or false when the user is
 *                                                    simple or has no visible devices.
 */
function intropage_device_scope($user_id): array {
	if (get_simple_device_perms((int) $user_id)) {
		return ['simple' => true, 'allowed' => false];
	}

	return ['simple' => false, 'allowed' => intropage_get_allowed_devices($user_id)];
}

/**
 * Resolve a user's device scope together with the host condition a panel
 * appends to its queries.
 *
 * Builds on intropage_device_scope(). 'cond' is the "<column> IN (...)" text
 * for a restricted user and an empty string when the user sees every device or
 * has no visible devices (callers check 'allowed' before running the query).
 *
 * A panel that declares the dashboard context (the 'site' and 'device'
 * filters, see includes/filters.php) passes its $panel['vars']; the scope is
 * then narrowed to the chosen site and devices that the user may also see,
 * and 'allowed' is false when none is left.
 *
 * @param int|string $user_id Cacti user id whose permissions to resolve.
 * @param string     $column  Column expression with any leading keyword,
 *                            for example "AND host.id" or "WHERE id".
 * @param array      $vars    The panel's dashboard filter values; empty for
 *                            no context.
 *
 * @return array{simple: bool, allowed: string|false, cond: string}
 */
function intropage_device_filter($user_id, string $column, array $vars = []): array {
	$scope   = intropage_device_scope($user_id);
	$context = cacti_sizeof($vars) ? intropage_context_hosts($vars) : null;

	if ($context !== null) {
		if (!$scope['simple']) {
			$visible = $scope['allowed'] === false ? [] : array_map('intval', explode(',', $scope['allowed']));
			$context = array_values(array_intersect($context, $visible));
		}

		$scope = ['simple' => false, 'allowed' => cacti_sizeof($context) ? implode(',', $context) : false];
	}

	$scope['cond'] = $scope['simple'] ? '' : $column . ' IN (' . $scope['allowed'] . ')';

	return $scope;
}

/**
 * Top-level request dispatcher for this page: sets the default action,
 * then routes to the appropriate handler based on which request
 * variables are present (adding a panel, saving dashboard/settings,
 * running a panel action, changing a panel's timespan, or one of the
 * AJAX actions: configure/autoreload/reload/details), exiting after AJAX
 * actions. Called from display_information() before rendering the
 * dashboard.
 *
 * @return void
 */
function process_page_request_variables(): void {
	set_default_action();

	// Actions that change data are only honoured as POST requests, which
	// Cacti protects with its CSRF token. Rendering the panel select is the
	// one read-only intropage_action.
	$posted = intropage_is_post_request();

	if (isset_request_var('intropage_addpanel')) {
		if ($posted) {
			if (get_nfilter_request_var('intropage_action') == 'addpanelcard') {
				// Prints the JSON reply and ends the request; the reply is unit-tested via intropage_action_add_panel_card().
				// @codeCoverageIgnoreStart
				print intropage_action_add_panel_card();
				exit;
				// @codeCoverageIgnoreEnd
			}

			intropage_action_add_panel();
		}
	} elseif (isset_request_var('action') && isset_request_var('save_settings')) {
		if ($posted) {
			intropage_action_settings();
		}
	} elseif (isset_request_var('intropage_action')) {
		// Rendering the panel select, the filter bar and the palette are read-only.
		if ($posted || in_array(get_nfilter_request_var('intropage_action'), ['addpanelselect', 'filterbar', 'palette'], true)) {
			intropage_actions();
		}
	} elseif (isset_request_var('intropage_action_timespan')) {
		if ($posted) {
			intropage_actions_timespan();
		}
	} elseif (get_request_var('action') != '') {
		switch(get_request_var('action')) {
			case 'configure':
				intropage_configure_panel();

				break;
			case 'autoreload':
				intropage_autoreload();

				break;
			case 'reload':
				intropage_reload_panel();

				break;
			case 'details':
				intropage_detail_panel();

				break;
		}

		exit;
	}
}

/**
 * Tells whether the current request was made with the POST method.
 *
 * @return bool True for a POST request.
 */
function intropage_is_post_request(): bool {
	return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

/**
 * Handles adding a panel to the current dashboard: creates a new
 * plugin_intropage_panel_data row for the panel if one doesn't already
 * exist (by panel_id), then associates it with the target dashboard.
 * Called from process_page_request_variables() when the
 * 'intropage_addpanel' request variable is present, and from
 * intropage_action_add_panel_card().
 *
 * @return int The plugin_intropage_panel_data row id placed on the
 *             dashboard, or 0 when the panel was not added.
 */
function intropage_action_add_panel(): int {
	$dashboard_id = get_filter_request_var('dashboard_id');

	if (is_numeric(get_nfilter_request_var('intropage_addpanel'))) {
		$addpanel = get_filter_request_var('intropage_addpanel');

		$panel_name = db_fetch_cell_prepared('SELECT panel_id
			FROM plugin_intropage_panel_data
			WHERE id = ?
			AND user_id IN (0, ?)',
			[$addpanel, $_SESSION['sess_user_id']]);

		if (!is_panel_allowed((string) $panel_name)) {
			return 0;
		}
	} else {
		$addpanel = intropage_create_panel_data((string) get_nfilter_request_var('intropage_addpanel'));

		if ($addpanel === 0) {
			return 0;
		}
	}

	if ($addpanel != '' && $dashboard_id > 0) {
		intropage_add_placement($addpanel, $_SESSION['sess_user_id'], $dashboard_id);

		// Refresh the data if allowed
	}

	return ($addpanel != '' && $dashboard_id > 0) ? (int) $addpanel : 0;
}

/**
 * Handles intropage_action=addpanelcard: adds the panel exactly like
 * intropage_action_add_panel() (same validation and permissions) and returns
 * only the new card's markup, so the dashboard can append it without
 * reloading the other panels.
 *
 * @return string A JSON reply: {"success":true,"id":N,"html":"<li ...>"} or
 *                {"success":false}.
 */
function intropage_action_add_panel_card(): string {
	$id = intropage_action_add_panel();

	if ($id <= 0) {
		return (string) json_encode(['success' => false]);
	}

	ob_start();
	intropage_create_panel($id, (int) get_filter_request_var('dashboard_id'));
	$html = (string) ob_get_clean();

	return (string) json_encode(['success' => true, 'id' => $id, 'html' => $html]);
}

/**
 * Places a panel data row on a dashboard of a user. Unless given, the
 * placement starts with the order and height stored on the panel data row,
 * which stay the defaults for new placements while each dashboard keeps its
 * own layout.
 *
 * @param int|string  $panel_id     The plugin_intropage_panel_data row id.
 * @param int|string  $user_id      The user owning the dashboard.
 * @param int|string  $dashboard_id The dashboard to place the panel on.
 * @param int|null    $priority     The placement order, or null to start from
 *                                  the panel data row's priority.
 * @param string|null $height       The placement height, or null to start
 *                                  from the panel data row's height.
 *
 * @return void
 */
function intropage_add_placement($panel_id, $user_id, $dashboard_id, ?int $priority = null, ?string $height = null): void {
	// Placing a panel that is already on the dashboard leaves that placement as it is.
	db_execute_prepared('INSERT INTO plugin_intropage_panel_dashboard
		(panel_id, user_id, dashboard_id, priority, height)
		SELECT ?, ?, ?, COALESCE(?, priority), COALESCE(?, height)
		FROM plugin_intropage_panel_data
		WHERE id = ?
		ON DUPLICATE KEY UPDATE plugin_intropage_panel_dashboard.panel_id = plugin_intropage_panel_dashboard.panel_id',
		[$panel_id, $user_id, $dashboard_id, $priority, $height, $panel_id]);
}

/**
 * Reads the panel order posted by the dashboard: items of the form
 * "panel_<id>", first to last. Reading stops at the first item that is not
 * of that form, so a malformed request reorders nothing past it.
 *
 * @param mixed $xdata The posted xdata value.
 *
 * @return array The panel data row ids, in display order.
 */
function intropage_order_panel_ids($xdata): array {
	$ids = [];

	if (!is_array($xdata)) {
		return $ids;
	}

	foreach ($xdata as $item) {
		if (!is_string($item) || strpos($item, '_') === false) {
			break;
		}

		[, $id] = explode('_', $item, 2);

		if (!filter_var($id, FILTER_VALIDATE_INT)) {
			break;
		}

		$ids[] = (int) $id;
	}

	return $ids;
}

/**
 * Returns the height of a panel on a dashboard: the placement's own height,
 * else the height stored on the panel data row.
 *
 * @param int|string $panel_id     The plugin_intropage_panel_data row id.
 * @param int|string $user_id      The user owning the dashboard.
 * @param int|string $dashboard_id The dashboard the panel is shown on.
 *
 * @return string One of 'normal', 'double' or 'triple'.
 */
function intropage_placement_height($panel_id, $user_id, $dashboard_id): string {
	$height = db_fetch_cell_prepared('SELECT COALESCE(pda.height, pd.height)
		FROM plugin_intropage_panel_data AS pd
		LEFT JOIN plugin_intropage_panel_dashboard AS pda
		ON pda.panel_id = pd.id
		AND pda.user_id = ?
		AND pda.dashboard_id = ?
		WHERE pd.id = ?',
		[$user_id, $dashboard_id, $panel_id]);

	return in_array($height, ['normal', 'double', 'triple'], true) ? $height : 'normal';
}

/**
 * Returns the widths a panel can be resized to by its edge, keyed by the
 * value the dashboard posts.
 *
 * @return array Map of posted value => panel width.
 */
function intropage_placement_widths(): array {
	return [
		'quarter' => 'quarter-panel',
		'half'    => 'half-panel',
		'full'    => 'full-panel',
	];
}

/**
 * Returns the width of a panel on a dashboard: the width the user gave the
 * placement by resizing it, else the given default (the width of the panel's
 * definition). The default is also returned before the upgrade has added the
 * width column.
 *
 * @param int|string $panel_id     The plugin_intropage_panel_data row id.
 * @param int|string $user_id      The user owning the dashboard.
 * @param int|string $dashboard_id The dashboard the panel is shown on.
 * @param string     $default      The width of the panel's definition.
 *
 * @return string The panel width, such as 'quarter-panel'.
 */
function intropage_placement_width($panel_id, $user_id, $dashboard_id, string $default): string {
	if (!db_column_exists('plugin_intropage_panel_dashboard', 'width')) {
		return $default;
	}

	$width = db_fetch_cell_prepared('SELECT width
		FROM plugin_intropage_panel_dashboard
		WHERE panel_id = ?
		AND user_id = ?
		AND dashboard_id = ?',
		[$panel_id, $user_id, $dashboard_id]);

	return in_array($width, intropage_placement_widths(), true) ? $width : $default;
}

/**
 * Saves the width a user gave a panel on one of their dashboards by dragging
 * its edge. Only the user's own placement on that dashboard changes.
 *
 * @param int|string $panel_id     The plugin_intropage_panel_data row id.
 * @param int|string $user_id      The user owning the dashboard.
 * @param int|string $dashboard_id The dashboard the panel is shown on.
 * @param string     $width        The posted width: 'quarter', 'half' or 'full'.
 *
 * @return bool True when the width is one offered and the column exists;
 *              the update changes nothing when the placement is not the
 *              user's.
 */
function intropage_resize_placement_width($panel_id, $user_id, $dashboard_id, string $width): bool {
	$widths = intropage_placement_widths();

	if (!isset($widths[$width]) || !db_column_exists('plugin_intropage_panel_dashboard', 'width')) {
		return false;
	}

	db_execute_prepared('UPDATE plugin_intropage_panel_dashboard
		SET width = ?
		WHERE user_id = ?
		AND panel_id = ?
		AND dashboard_id = ?',
		[$widths[$width], $user_id, $panel_id, $dashboard_id]);

	return true;
}

/**
 * Grows or shrinks a panel by one height step on one dashboard of a user.
 * Other dashboards showing the same panel keep their height. When this is the
 * only placement of the panel data row (for a system panel: across all users),
 * the row's height follows, so the stored render matches the dashboard and
 * need not be rendered live.
 *
 * @param int|string $panel_id     The plugin_intropage_panel_data row id.
 * @param int|string $user_id      The user owning the dashboard.
 * @param int|string $dashboard_id The dashboard the panel is resized on.
 * @param bool       $grow         True to grow, false to shrink.
 *
 * @return void
 */
function intropage_resize_placement($panel_id, $user_id, $dashboard_id, bool $grow): void {
	$steps = ['normal', 'double', 'triple'];
	$step  = (int) array_search(intropage_placement_height($panel_id, $user_id, $dashboard_id), $steps, true) + ($grow ? 1 : -1);

	if (!isset($steps[$step])) {
		return;
	}

	db_execute_prepared('UPDATE plugin_intropage_panel_dashboard
		SET height = ?
		WHERE user_id = ?
		AND panel_id = ?
		AND dashboard_id = ?',
		[$steps[$step], $user_id, $panel_id, $dashboard_id]);

	// Only when the caller's placement on this dashboard is the row's only one.
	$placements = db_fetch_row_prepared('SELECT COUNT(*) AS total,
		SUM(user_id = ? AND dashboard_id = ?) AS own
		FROM plugin_intropage_panel_dashboard
		WHERE panel_id = ?',
		[$user_id, $dashboard_id, $panel_id]);

	if (is_array($placements) && (int) ($placements['total'] ?? 0) === 1 && (int) ($placements['own'] ?? 0) === 1) {
		db_execute_prepared('UPDATE plugin_intropage_panel_data
			SET height = ?
			WHERE id = ?
			AND user_id IN (0, ?)',
			[$steps[$step], $panel_id, $user_id]);
	}
}

/**
 * Returns the dashboard the session is on. A favourite graph can be added from
 * the graph pages before the user opened Intropage in this session, when no
 * dashboard is recorded yet; the user's default dashboard is used then, and
 * the Default dashboard is created when the user has none.
 *
 * @param int $user_id The session user.
 *
 * @return int The dashboard id.
 */
function intropage_session_dashboard_id(int $user_id): int {
	if (!empty($_SESSION['dashboard_id'])) {
		return (int) $_SESSION['dashboard_id'];
	}

	$dashboard_id = (int) db_fetch_cell_prepared('SELECT MIN(dashboard_id)
		FROM plugin_intropage_dashboard
		WHERE user_id = ?',
		[$user_id]);

	if ($dashboard_id <= 0) {
		$dashboard_id = 1;

		db_execute_prepared('INSERT IGNORE INTO plugin_intropage_dashboard
			(user_id, dashboard_id, name)
			VALUES (?, ?, ?)',
			[$user_id, $dashboard_id, __('Default', 'intropage')]);
	} else {
		$dashboard_id = intropage_default_dashboard($user_id);
	}

	$_SESSION['dashboard_id'] = $dashboard_id;

	return $dashboard_id;
}

/**
 * Tells whether a user already has the maximum of nine dashboards. The
 * Actions menu hides the entries that add a dashboard at the limit; this is
 * the server-side check behind it.
 *
 * @param int $user_id The user.
 *
 * @return bool True when the user cannot add another dashboard.
 */
function intropage_dashboard_limit_reached(int $user_id): bool {
	return (int) db_fetch_cell_prepared('SELECT COUNT(*)
		FROM plugin_intropage_dashboard
		WHERE user_id = ?',
		[$user_id]) >= 9;
}

/**
 * Removes a panel from one dashboard of a user. The user's own panel data row
 * is deleted only once no dashboard of theirs places it any more; a system
 * panel's shared row is never deleted.
 *
 * @param int $panel_id     The plugin_intropage_panel_data row id.
 * @param int $user_id      The user owning the dashboard.
 * @param int $dashboard_id The dashboard the panel is removed from.
 *
 * @return void
 */
function intropage_drop_placement(int $panel_id, int $user_id, int $dashboard_id): void {
	db_execute_prepared('DELETE FROM plugin_intropage_panel_dashboard
		WHERE user_id = ?
		AND panel_id = ?
		AND dashboard_id = ?',
		[$user_id, $panel_id, $dashboard_id]);

	$remaining = (int) db_fetch_cell_prepared('SELECT COUNT(*)
		FROM plugin_intropage_panel_dashboard
		WHERE user_id = ?
		AND panel_id = ?',
		[$user_id, $panel_id]);

	if ($remaining === 0) {
		db_execute_prepared('DELETE FROM plugin_intropage_panel_data
			WHERE user_id = ?
			AND id = ?',
			[$user_id, $panel_id]);
	}
}

/**
 * Returns the dashboard a panel request applies to: the posted dashboard_id,
 * else the dashboard last shown in this session.
 *
 * @return int The dashboard id.
 */
function intropage_request_dashboard_id(): int {
	$dashboard_id = (int) get_filter_request_var('dashboard_id');

	if ($dashboard_id <= 0) {
		$dashboard_id = (int) ($_SESSION['dashboard_id'] ?? 1);
	}

	return $dashboard_id;
}

/**
 * Copies the panels of a shared dashboard to a dashboard of another user,
 * keeping the order, height and width each panel has on the shared dashboard.
 * Only panels the receiving user is permitted to see are copied. A system
 * panel (data row of user 0) is shared by every user, so the new dashboard
 * places that same row. A user panel gets its own data row for the receiving
 * user; the owner's rendered result is not copied, and the row is due at once
 * so the poller renders it for the receiving user.
 *
 * @param int|string $owner_id           The user sharing the dashboard.
 * @param int|string $owner_dashboard_id The shared dashboard.
 * @param int|string $user_id            The user receiving the copy.
 * @param int|string $dashboard_id       The user's new dashboard.
 *
 * @return void
 */
function intropage_copy_dashboard_panels($owner_id, $owner_dashboard_id, $user_id, $dashboard_id): void {
	// the width column arrives with an upgrade step
	$width = db_column_exists('plugin_intropage_panel_dashboard', 'width') ? 'pda.width' : 'NULL AS width';

	$placements = db_fetch_assoc_prepared('SELECT pda.panel_id, pda.priority, pda.height, ' . $width . ',
		pd.panel_id AS panel_name, pd.user_id AS owner_id
		FROM plugin_intropage_panel_dashboard AS pda
		INNER JOIN plugin_intropage_panel_data AS pd
		ON pd.id = pda.panel_id
		WHERE pda.dashboard_id = ?
		AND pda.user_id = ?',
		[$owner_dashboard_id, $owner_id]) ?: [];

	foreach ($placements as $placement) {
		if (!is_panel_allowed((string) $placement['panel_name'], (int) $user_id)) {
			continue;
		}

		$priority = isset($placement['priority']) ? (int) $placement['priority'] : null;

		$widths = array_flip(intropage_placement_widths());
		$resize = $widths[$placement['width'] ?? ''] ?? null;

		if ((int) $placement['owner_id'] === 0) {
			intropage_add_placement($placement['panel_id'], $user_id, $dashboard_id, $priority, $placement['height'] ?? null);

			if ($resize !== null) {
				intropage_resize_placement_width($placement['panel_id'], $user_id, $dashboard_id, $resize);
			}

			continue;
		}

		$result = db_execute_prepared('INSERT INTO plugin_intropage_panel_data
			(panel_id, user_id, data, last_update, priority, refresh_interval, trend_interval, fav_graph_id, fav_graph_timespan, height)
			SELECT panel_id, ?, "", DATE_SUB(NOW(), INTERVAL refresh_interval SECOND), priority, refresh_interval, trend_interval, fav_graph_id, fav_graph_timespan, height
			FROM plugin_intropage_panel_data
			WHERE id = ?',
			[$user_id, $placement['panel_id']]);

		if ($result) {
			$data_id = db_fetch_insert_id();

			intropage_add_placement($data_id, $user_id, $dashboard_id, $priority, $placement['height'] ?? null);

			if ($resize !== null) {
				intropage_resize_placement_width($data_id, $user_id, $dashboard_id, $resize);
			}
		}
	}
}

/**
 * Writes definition rows for library panels that have none, such as panels
 * added by a plugin update that kept its version number. Existing definitions
 * are left alone, so an administrator's library refresh stays the way to
 * re-sync changed panels.
 *
 * @param array $panels The panel library, keyed by panel id.
 *
 * @return int The number of panels registered.
 */
function intropage_register_new_panels(array $panels): int {
	$known = array_column((array) db_fetch_assoc('SELECT panel_id FROM plugin_intropage_panel_definition'), 'panel_id', 'panel_id');
	$new   = array_diff_key($panels, $known);

	if (cacti_sizeof($new)) {
		update_registered_panels($new);
	}

	return cacti_sizeof($new);
}

/**
 * Creates the data row of a library panel for the session user, after checking
 * that the panel is defined and the user may see it. A system panel reuses
 * its existing user 0 row instead of adding another one.
 *
 * @param string $panel_id The library panel id, such as 'top5_ping'.
 *
 * @return int The plugin_intropage_panel_data id, or 0 when the panel is
 *             unknown or not allowed.
 */
function intropage_create_panel_data(string $panel_id): int {
	$panel = db_fetch_row_prepared('SELECT *
		FROM plugin_intropage_panel_definition
		WHERE panel_id = ?',
		[$panel_id]);

	if (!is_array($panel) || !cacti_sizeof($panel) || !is_panel_allowed($panel_id)) {
		return 0;
	}

	// A system panel has one data row, user 0's, shared by every dashboard.
	if ($panel['level'] == PANEL_SYSTEM) {
		$system_id = (int) db_fetch_cell_prepared('SELECT id
			FROM plugin_intropage_panel_data
			WHERE panel_id = ?
			AND user_id = 0
			ORDER BY id
			LIMIT 1',
			[$panel_id]);

		if ($system_id > 0) {
			return $system_id;
		}
	}

	$save = [];

	$save['id']               = 0;
	$save['panel_id']         = $panel_id;
	$save['user_id']          = ($panel['level'] == PANEL_SYSTEM ? 0 : $_SESSION['sess_user_id']);
	$save['last_update']      = date('Y-m-d H:i:s', time() - (int) $panel['refresh'] - 1);
	$save['height']           = $panel['height'] ?? 'normal';
	$save['data']             = '';
	$save['priority']         = $panel['priority'];
	$save['alarm']            = $panel['alarm'];
	$save['refresh_interval'] = $panel['refresh'];

	return (int) sql_save($save, 'plugin_intropage_panel_data');
}

/**
 * Adds a dashboard named Network Command holding the Network Command panels
 * the session user may see, in preset order.
 *
 * @return int The new dashboard id, or 0 when the user already has the maximum
 *             of nine dashboards.
 */
function intropage_add_command_dashboard(): int {
	$user_id = (int) $_SESSION['sess_user_id'];

	$count = (int) db_fetch_cell_prepared('SELECT COUNT(*)
		FROM plugin_intropage_dashboard
		WHERE user_id = ?',
		[$user_id]);

	if ($count >= 9) {
		return 0;
	}

	$dashboard_id = (int) db_fetch_cell_prepared('SELECT IFNULL(MAX(dashboard_id), 0) + 1
		FROM plugin_intropage_dashboard
		WHERE user_id = ?',
		[$user_id]);

	db_execute_prepared('INSERT INTO plugin_intropage_dashboard
		(user_id, dashboard_id, name)
		VALUES (?, ?, ?)',
		[$user_id, $dashboard_id, __('Network Command', 'intropage')]);

	$panels   = function_exists('command_preset_panels') ? command_preset_panels() : [];
	$priority = cacti_count($panels);

	// The dashboard lists panels by descending priority.
	foreach ($panels as $panel_id) {
		$data_id = intropage_create_panel_data($panel_id);

		if ($data_id > 0) {
			intropage_add_placement($data_id, $user_id, $dashboard_id, $priority);

			// Fill the panel now rather than leave it empty until the next poll.
			$qpanel = get_panel($data_id, $user_id);
			$update = $qpanel['definition']['update_func'] ?? '';

			// A system panel renders as user 0 only once the session is closed;
			// until then the poller fills it.
			if ($update != '' && function_exists($update)) {
				intropage_panel_render($update, $qpanel, $qpanel['definition']['level'] == PANEL_SYSTEM ? 0 : $user_id);
			}
		}

		$priority--;
	}

	return $dashboard_id;
}

/**
 * Names the user setting that records the layout of one of a user's
 * dashboards. The layout belongs to the dashboard, so each one has its own.
 *
 * @param int $dashboard_id The dashboard id.
 *
 * @return string The settings_user name.
 */
function intropage_dashboard_layout_setting(int $dashboard_id): string {
	return 'intropage_layout_' . $dashboard_id;
}

/**
 * Reads the layout of one of a user's dashboards. The value comes from the
 * database, not read_user_setting(): that function keeps one session cache
 * keyed by setting name alone, so a layout removed behind the session's back
 * (choosing standard, removing the dashboard) would keep drawing as dense,
 * and reading another user's shared dashboard would put that user's layout
 * in the cache under the viewer's own dashboard id.
 *
 * @param int $dashboard_id The dashboard id.
 * @param int $user_id      The user who owns the dashboard.
 *
 * @return string 'dense' or 'standard'.
 */
function intropage_dashboard_layout(int $dashboard_id, int $user_id): string {
	$layout = db_fetch_cell_prepared('SELECT value
		FROM settings_user
		WHERE user_id = ?
		AND name = ?',
		[$user_id, intropage_dashboard_layout_setting($dashboard_id)]);

	return $layout === 'dense' ? 'dense' : 'standard';
}

/**
 * Stores the layout of one of a user's dashboards. The standard layout is
 * the default, so choosing it removes the setting rather than storing it;
 * a dashboard created later under the same id then starts out standard.
 *
 * @param int    $dashboard_id The dashboard id.
 * @param int    $user_id      The user who owns the dashboard.
 * @param string $layout       'dense'; any other value selects standard.
 *
 * @return void
 */
function intropage_set_dashboard_layout(int $dashboard_id, int $user_id, string $layout): void {
	if ($layout === 'dense') {
		set_user_setting(intropage_dashboard_layout_setting($dashboard_id), 'dense', $user_id);
	} else {
		db_execute_prepared('DELETE FROM settings_user
			WHERE user_id = ?
			AND name = ?',
			[$user_id, intropage_dashboard_layout_setting($dashboard_id)]);
	}
}

/**
 * Builds the class list of a dashboard's panel grid. The dense layout puts
 * more, smaller columns on a line and tightens the gaps; "more panels on a
 * line" still widens either layout by one step.
 *
 * @param string $layout 'dense' or 'standard'.
 * @param bool   $wide   Whether the user chose more panels on a line.
 *
 * @return string The classes for the panel_container list.
 */
function intropage_panel_container_class(string $layout, bool $wide): string {
	if ($layout === 'dense') {
		return 'container_col_' . ($wide ? 6 : 4) . ' layout_dense';
	}

	return 'container_col_' . ($wide ? 4 : 3);
}

/**
 * Validates and normalizes a raw dashboard id value (must be a
 * non-negative integer string with no leading zeros) into an integer.
 * Called from intropage_action_settings() to safely parse dashboard
 * ids embedded in dynamic POST field names.
 *
 * @param mixed $value The raw value to validate/parse.
 *
 * @return int|null The parsed dashboard id, or null if $value is not a
 *                  valid non-negative integer string.
 */
function intropage_parse_dashboard_id($value) {
	if (!is_string($value) || preg_match('/\A(?:0|[1-9][0-9]*)\z/D', $value) !== 1) {
		return null;
	}

	$id = filter_var($value, FILTER_VALIDATE_INT, [
		'options' => [
			'min_range' => 0,
			'max_range' => 2147483647,
		],
	]);

	return $id === false ? null : $id;
}

/**
 * Handles saving the dashboard settings form: persists each submitted
 * dashboard's custom name (from dynamically named 'name_{id}' POST
 * fields). Called from process_page_request_variables() when the
 * dashboard settings form is submitted.
 *
 * @return void
 */
function intropage_action_settings(): void {
	foreach ($_POST as $var => $value) {
		if (strpos($var, 'name_') !== false) {
			$dashboard_id = intropage_parse_dashboard_id(str_replace('name_', '', $var));

			if ($dashboard_id === null || !is_string($value)) {
				continue;
			}

			// UPDATE keeps the shared flag, which REPLACE would reset
			db_execute_prepared('UPDATE plugin_intropage_dashboard
				SET name = ?
				WHERE user_id = ?
				AND dashboard_id = ?',
				[$value, $_SESSION['sess_user_id'], $dashboard_id]);
		}
	}

	// panel refresh
	if (api_user_realm_auth('intropage_admin.php')) {
		$panels = db_fetch_assoc_prepared('SELECT pda.panel_id AS panel_name, pda.id AS id
			FROM plugin_intropage_panel_data AS pda
			WHERE pda.user_id IN (0, ?)
			AND pda.fav_graph_id IS NULL',
			[$_SESSION['sess_user_id']]);
	} else {
		$panels = db_fetch_assoc_prepared('SELECT pda.panel_id AS panel_name, pda.id AS id
			FROM plugin_intropage_panel_data AS pda
			WHERE pda.user_id = ?
			AND pda.fav_graph_id IS NULL',
			[$_SESSION['sess_user_id']]);
	}

	if (cacti_sizeof($panels)) {
		foreach ($panels as $panel) {
			// Only the intervals shown on the form are posted; a missing field
			// reads as 0 and must not reset the stored interval.
			foreach (['crefresh_' => 'refresh_interval', 'trefresh_' => 'trend_interval'] as $prefix => $column) {
				if (!isset_request_var($prefix . $panel['id'])) {
					continue;
				}

				$interval = get_filter_request_var($prefix . $panel['id'], FILTER_VALIDATE_INT);

				if ($interval >= 0 && $interval <= 999999999) {
					db_execute_prepared("UPDATE plugin_intropage_panel_data
						SET $column = ?
						WHERE id = ?",
						[$interval, $panel['id']]);
				}
			}
		}
	}

	raise_message(1);
}

/**
 * Builds the Location target after a dashboard is added or removed. A
 * header takes a URL, not HTML, so the page is not HTML-escaped: an escaped
 * '&' would arrive as '&amp;'.
 *
 * @param string $page The Intropage page, built from the configured url_path.
 *
 * @return string The URL to redirect to.
 */
function intropage_dashboard_location(string $page): string {
	return $page . '?header=false';
}

/**
 * Opens the dashboard an action selected in the session.
 *
 * The console hook runs after Cacti has printed part of index.php, too late
 * for a redirect. It sets no page, and display_information() draws the
 * dashboard later in the same request.
 *
 * @param string|null $page  The Intropage page to redirect to, or null on the console.
 * @param string      $query Unescaped text to add to the redirect's query string.
 *
 * @return void
 */
function intropage_open_dashboard(?string $page, string $query = ''): void {
	if ($page === null) {
		set_request_var('dashboard_id', (int) $_SESSION['dashboard_id']);

		return;
	}

	// The redirect ends the request; its URL is tested in a child process.
	// @codeCoverageIgnoreStart
	header('Location: ' . intropage_dashboard_location($page) . $query);

	exit;
	// @codeCoverageIgnoreEnd
}

/**
 * Handles all per-panel/dashboard user actions encoded in the
 * 'intropage_action' request variable (e.g. 'heightless'/'heightmore'
 * to resize a panel, refresh interval changes, enabling/disabling
 * panels, moving panels between dashboards, removing panels, resetting
 * layout), parsing the action name and its numeric argument(s) from the
 * value's underscore-separated segments. Called from
 * process_page_request_variables() when the 'intropage_action' request
 * variable is present.
 *
 * @return void
 *
 * @global mixed $callbackPage Reserved/declared for use by included
 *                             panel-rendering code; not set directly
 *                             here.
 * @global mixed $redirectPage Reserved/declared for use by included
 *                             panel-rendering code; not set directly
 *                             here.
 * @global array $config       Cacti global configuration array; used to
 *                             build redirect URLs.
 */
function intropage_actions(): void {
	global $callbackPage, $redirectPage, $config;

	$actionvar = get_filter_request_var('intropage_action', FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/^([a-z0-9_-]+)$/']]);

	$values = explode('_', $actionvar);

	// few parameters from input type select has format reset_all, refresh_180, ... first is action
	$action = $values[0];

	if (isset($values[1])) {
		$value = trim($values[1]);

		if (is_numeric($value)) {
			// 0 causes issue
			$value = (int)$value;
		}
	} else {
		$value = '';
	}

	if (isset($values[2])) {
		$value_ext = trim($values[2]);
	} else {
		$value_ext = '';
	}

	switch ($action) {
		case 'heightless':
		case 'heightmore':
			if (get_filter_request_var('panel_id')) {
				$panel_id = get_request_var('panel_id');
				$panel_type = db_fetch_cell_prepared('SELECT panel_id FROM plugin_intropage_panel_data WHERE id = ? AND user_id IN (0, ?)',
					[$panel_id, $_SESSION['sess_user_id']]);

				if ($panel_type === 'favourite_graph') {
					intropage_resize_placement_width($panel_id, $_SESSION['sess_user_id'], intropage_request_dashboard_id(), $action == 'heightmore' ? 'half' : 'quarter');
				} else {
					intropage_resize_placement($panel_id, $_SESSION['sess_user_id'], intropage_request_dashboard_id(), $action == 'heightmore');
				}
			}

			break;
		case 'width':
			if (get_filter_request_var('panel_id')) {
				$panel_id = get_request_var('panel_id');
				$panel_type = db_fetch_cell_prepared('SELECT panel_id FROM plugin_intropage_panel_data WHERE id = ? AND user_id IN (0, ?)',
					[$panel_id, $_SESSION['sess_user_id']]);
				$width = $panel_type === 'favourite_graph' && $value === 'full' ? 'half' : (string) $value;
				intropage_resize_placement_width($panel_id, $_SESSION['sess_user_id'], intropage_request_dashboard_id(), $width);
			}

			break;
		case 'addpanelselect':
			intropage_addpanel_select(get_filter_request_var('dashboard_id'));
			exit;
		case 'palette':
			// Prints the panel palette and ends the request; the markup is unit-tested via intropage_panel_palette().
			// @codeCoverageIgnoreStart
			print intropage_panel_palette((int) get_filter_request_var('dashboard_id'));
			exit;
			// @codeCoverageIgnoreEnd
		case 'filter':
			// Prints the JSON reply and ends the request; the reply is unit-tested via intropage_action_filter().
			// @codeCoverageIgnoreStart
			print intropage_action_filter((int) $_SESSION['sess_user_id']);
			exit;
			// @codeCoverageIgnoreEnd
		case 'setdefault':
			// Prints the JSON reply and ends the request; the reply is unit-tested via intropage_action_set_default().
			// @codeCoverageIgnoreStart
			print intropage_action_set_default((int) $_SESSION['sess_user_id']);
			exit;
			// @codeCoverageIgnoreEnd
		case 'savefilters':
			// Prints the JSON reply and ends the request; the reply is unit-tested via intropage_action_save_filters().
			// @codeCoverageIgnoreStart
			print intropage_action_save_filters((int) $_SESSION['sess_user_id']);
			exit;
			// @codeCoverageIgnoreEnd
		case 'filterbar':
			// Prints the filter bar and ends the request; the markup is unit-tested via intropage_filter_bar().
			// @codeCoverageIgnoreStart
			print intropage_filter_bar((int) $_SESSION['sess_user_id'], (int) get_filter_request_var('dashboard_id'));
			exit;
			// @codeCoverageIgnoreEnd
		case 'droppanel':
			if (get_filter_request_var('panel_id')) {
				intropage_drop_placement((int) get_request_var('panel_id'), (int) $_SESSION['sess_user_id'], intropage_request_dashboard_id());
			}

			break;
		case 'removepage':
			if (filter_var($value, FILTER_VALIDATE_INT)) {
				db_execute_prepared('DELETE FROM plugin_intropage_dashboard
				WHERE user_id = ?
				AND dashboard_id = ?',
					[$_SESSION['sess_user_id'], $value]);

				db_execute_prepared('DELETE FROM plugin_intropage_panel_dashboard
				WHERE user_id = ?
				AND dashboard_id = ?',
					[$_SESSION['sess_user_id'], $value]);

				// IntropageHttpTest covers this against a live Cacti.
				// @codeCoverageIgnoreStart
				intropage_set_dashboard_layout($value, (int) $_SESSION['sess_user_id'], 'standard');
				intropage_delete_dashboard_filters((int) $_SESSION['sess_user_id'], (int) $value);
				intropage_forget_default_dashboard((int) $_SESSION['sess_user_id'], (int) $value);
				// @codeCoverageIgnoreEnd

				$_SESSION['dashboard_id'] = db_fetch_cell_prepared('SELECT MIN(dashboard_id)
				FROM plugin_intropage_dashboard
				WHERE user_id = ?',
					[$_SESSION['sess_user_id']]);

				raise_message('dashboard_removed', __('Dashboard has been removed', 'intropage'), MESSAGE_LEVEL_INFO);

				intropage_open_dashboard($redirectPage);
			}

			break;
		case 'addpage':
			if (filter_var($value, FILTER_VALIDATE_INT) && !intropage_dashboard_limit_reached((int) $_SESSION['sess_user_id'])) {
				$dashboard_id = db_fetch_cell_prepared('SELECT IFNULL(MAX(dashboard_id), 0) + 1
				FROM plugin_intropage_dashboard
				WHERE user_id = ?',
					[$_SESSION['sess_user_id']]);

				$_SESSION['dashboard_id'] = $dashboard_id;

				db_execute_prepared('INSERT INTO plugin_intropage_dashboard
				(user_id, dashboard_id, name)
				VALUES (?, ?, ?)',
					[$_SESSION['sess_user_id'], $dashboard_id, __('New Dashboard', 'intropage')]);

				raise_message('dashboard_added', __('Dashboard has been added', 'intropage'), MESSAGE_LEVEL_INFO);

				intropage_open_dashboard($redirectPage);

				break;
			}

			if (intropage_dashboard_limit_reached((int) $_SESSION['sess_user_id'])) {
				raise_message('dashboard_limit', __('You can create up to 9 dashboards.', 'intropage'), MESSAGE_LEVEL_ERROR);
			}

			break;
		case 'addcommand':
			intropage_register_new_panels(initialize_panel_library());

			$command_dashboard = intropage_add_command_dashboard();

			if ($command_dashboard > 0) {
				$_SESSION['dashboard_id'] = $command_dashboard;

				raise_message('dashboard_added', __('Dashboard has been added', 'intropage'), MESSAGE_LEVEL_INFO);

				intropage_open_dashboard($redirectPage);
			}

			break;
		case 'favgraph':
			if (get_filter_request_var('graph_id')) {
				// Only graphs the user may view can become favourites.
				if (!is_graph_allowed((int) get_request_var('graph_id'), (int) $_SESSION['sess_user_id'])) {
					raise_message('custom_error', __('You do not have permission to view this graph', 'intropage'), MESSAGE_LEVEL_ERROR);

					break;
				}

				// already fav?

				$exists = db_fetch_cell_prepared('SELECT COUNT(*)
				FROM plugin_intropage_panel_data
				WHERE user_id = ?
				AND fav_graph_id = ?
				AND fav_graph_timespan = ?',
					[$_SESSION['sess_user_id'], get_request_var('graph_id'), $_SESSION['sess_current_timespan']]);

				if ($exists) {
					// Remove the placements first, so none is left pointing at a deleted row
					db_execute_prepared('DELETE pda
					FROM plugin_intropage_panel_dashboard AS pda
					INNER JOIN plugin_intropage_panel_data AS pd
					ON pd.id = pda.panel_id
					WHERE pd.user_id = ?
					AND pd.fav_graph_id = ?
					AND pd.fav_graph_timespan = ?',
						[$_SESSION['sess_user_id'], get_request_var('graph_id'), $_SESSION['sess_current_timespan']]);

					db_execute_prepared('DELETE FROM plugin_intropage_panel_data
					WHERE user_id = ?
					AND fav_graph_id = ?
					AND fav_graph_timespan = ?',
						[$_SESSION['sess_user_id'], get_request_var('graph_id'), $_SESSION['sess_current_timespan']]);
				}

				if ($_SESSION['sess_current_timespan'] == 0) {
					raise_message('custom_error', __('Cannot add zoomed or custom timespaned graph, changing timespan to Last half hour', 'intropage'), MESSAGE_LEVEL_WARN);
					$span = 1;
				} else {
					$span = $_SESSION['sess_current_timespan'];
				}

				$prio = db_fetch_cell_prepared('SELECT COALESCE(MAX(priority), 0) + 1
				FROM plugin_intropage_panel_data
				WHERE user_id = ?',
					[$_SESSION['sess_user_id']]);

				db_execute_prepared('INSERT INTO plugin_intropage_panel_data
				(user_id, panel_id, height, fav_graph_id, fav_graph_timespan, priority)
				VALUES (?, "favourite_graph", "normal", ?, ?, ?)',
					[$_SESSION['sess_user_id'], get_request_var('graph_id'), $span, $prio]);

				$id = db_fetch_insert_id();

				intropage_add_placement($id, $_SESSION['sess_user_id'], intropage_session_dashboard_id((int) $_SESSION['sess_user_id']));
			}

			break;
		case 'order':
			// Ends in exit(); the parsing is unit-tested via intropage_order_panel_ids().
			// @codeCoverageIgnoreStart
			if (isset_request_var('xdata')) {
				$priority = 90; // >90 are fav. graphs

				foreach (intropage_order_panel_ids(get_nfilter_request_var('xdata')) as $b) {
					// Only this dashboard's placement: panel_data.priority stays
					// the default order for new placements.
					db_execute_prepared('UPDATE plugin_intropage_panel_dashboard
					SET priority = ?
					WHERE user_id = ?
					AND panel_id = ?
					AND dashboard_id = ?',
						[$priority, $_SESSION['sess_user_id'], $b, get_filter_request_var('dashboard_id')]);

					$priority--;
				}
			}

			exit;
			// @codeCoverageIgnoreEnd
		case 'refresh':
			if (is_int($value)) {
				set_user_setting('intropage_autorefresh', $value);
			}

			break;
		case 'lines':
			if (is_int($value)) {
				set_user_setting('intropage_number_of_lines', $value);
			}

			break;
		case 'period':
			if (filter_var($value, FILTER_VALIDATE_INT)) {
				set_user_setting('intropage_important_period', $value);
			}

			break;
		case 'timespan':
			intropage_change_timespan($value);

			break;
		case 'important':
			if ($value == 'first') {
				set_user_setting('intropage_display_important_first', 'on');
			} else {
				set_user_setting('intropage_display_important_first', 'off');
			}

			break;
		case 'loginopt':
			if ($value == 'graph') {
				db_execute_prepared('UPDATE user_auth SET login_opts = 3 WHERE id = ?', [$_SESSION['sess_user_id']]);
			} elseif ($value == 'console' && api_plugin_user_realm_auth('index.php')) {
				// The console start page needs the console realm.
				db_execute_prepared('UPDATE user_auth SET login_opts = 2 WHERE id = ?', [$_SESSION['sess_user_id']]);
			} elseif ($value == 'tab') {
				db_execute_prepared('UPDATE user_auth SET login_opts = 4 WHERE id = ?', [$_SESSION['sess_user_id']]);
			}

			break;
		case 'forcereload':
			$panels = initialize_panel_library();

			update_registered_panels($panels);

			raise_message('panellibrefresh', __('Intropage Panel Library Refreshed from Panel Library', 'intropage'), MESSAGE_LEVEL_INFO);

			break;
		case 'displaywide':
			if ($value == 'on') {
				set_user_setting('intropage_display_wide', 'on');
			} else {
				set_user_setting('intropage_display_wide', 'off');
			}

			break;
		case 'layout':
			$owned = filter_var($value_ext, FILTER_VALIDATE_INT) && db_fetch_cell_prepared('SELECT COUNT(*)
				FROM plugin_intropage_dashboard
				WHERE user_id = ?
				AND dashboard_id = ?',
				[$_SESSION['sess_user_id'], (int) $value_ext]);

			if ($owned) {
				intropage_set_dashboard_layout((int) $value_ext, (int) $_SESSION['sess_user_id'], (string) $value);
			}

			break;
		case 'share':
			db_execute_prepared('UPDATE plugin_intropage_dashboard
			SET shared = 1
			WHERE user_id = ? AND dashboard_id = ?',
				[$_SESSION['sess_user_id'], $_SESSION['dashboard_id']]);

			break;
		case 'unshare':
			db_execute_prepared('UPDATE plugin_intropage_dashboard
			SET shared = 0
			WHERE user_id = ? AND dashboard_id = ?',
				[$_SESSION['sess_user_id'], $_SESSION['dashboard_id']]);

			break;
		case 'useshared':
			if (filter_var($value, FILTER_VALIDATE_INT) && filter_var($value_ext, FILTER_VALIDATE_INT)) {
				$shared = db_fetch_cell_prepared('SELECT shared FROM plugin_intropage_dashboard
				WHERE dashboard_id = ? AND user_id = ?',
					[$value, $value_ext]);

				if ($shared && intropage_dashboard_limit_reached((int) $_SESSION['sess_user_id'])) {
					raise_message('dashboard_limit', __('Cannot use shared dashboard - dashboard limit reached.', 'intropage'), MESSAGE_LEVEL_ERROR);

					break;
				}

				if ($shared) {
					$username = get_username($value_ext);

					$dashboard = db_fetch_row_prepared('SELECT name, user_id
					FROM plugin_intropage_dashboard
					WHERE dashboard_id = ? AND user_id = ?',
						[$value, $value_ext]);

					if (!is_array($dashboard)) {
						$dashboard = ['name' => ''];
					}

					$new_dashboard_id = db_fetch_cell_prepared('SELECT IFNULL(MAX(dashboard_id), 0) + 1
					FROM plugin_intropage_dashboard
					WHERE user_id = ?',
						[$_SESSION['sess_user_id']]);

					db_execute_prepared('INSERT INTO plugin_intropage_dashboard
					(user_id, dashboard_id, name)
					VALUES (?, ?, ?)',
						[$_SESSION['sess_user_id'], $new_dashboard_id, $username . '-' . $dashboard['name']]);

					// The copy itself is unit-tested through intropage_copy_dashboard_panels().
					// @codeCoverageIgnoreStart
					intropage_copy_dashboard_panels($value_ext, $value, $_SESSION['sess_user_id'], $new_dashboard_id);
					// @codeCoverageIgnoreEnd

					// IntropageHttpTest covers this against a live Cacti.
					// @codeCoverageIgnoreStart
					intropage_set_dashboard_layout((int) $new_dashboard_id, (int) $_SESSION['sess_user_id'], intropage_dashboard_layout($value, (int) $value_ext));
					intropage_copy_dashboard_filters((int) $value_ext, (int) $value, (int) $_SESSION['sess_user_id'], (int) $new_dashboard_id);
					// @codeCoverageIgnoreEnd

					raise_message('dashboard_added', __('Dashboard has been added, please wait few poller cycle for data', 'intropage'), MESSAGE_LEVEL_INFO);

					$_SESSION['dashboard_id'] = (int) $new_dashboard_id;

					intropage_open_dashboard($redirectPage, '&dashboard_id=' . (int) $new_dashboard_id);
				} else {
					raise_message('share_panel_error', __('Error - trying share non-shared dashboard', 'intropage'), MESSAGE_LEVEL_ERROR);
				}
			}

			break;
	}
}

/**
 * Handles timespan-change actions encoded in the
 * 'intropage_action_timespan' request variable: stores the user's new
 * timespan preference and immediately re-runs the data-update function
 * for every trend-capable panel currently on the user's dashboards
 * using the new timespan. Called from
 * process_page_request_variables() when the
 * 'intropage_action_timespan' request variable is present.
 *
 * @return void
 *
 * @global array $config Reserved/declared for parity with other
 *                       functions in this file; not used directly
 *                       here.
 */
function intropage_actions_timespan(): void {
	global $config;

	$actionvar = get_filter_request_var('intropage_action_timespan', FILTER_VALIDATE_REGEXP, ['options' => ['regexp' => '/^([a-z0-9_-]+)$/']]);

	$values = explode('_', $actionvar);

	// few parameters from input type select has format reset_all, refresh_180, ... first is action
	$action = $values[0];

	if (isset($values[1])) {
		$value = trim($values[1]);
	} else {
		$value = '';
	}

	switch ($action) {
		case 'timespan':
			intropage_change_timespan($value);

			break;
	}
}

/**
 * Applies a timespan chosen in either timespan selector: stores it for the
 * session user, drops the cached renders of the user's own panels (they were
 * made for the previous timespan) and re-renders the trend panels on the
 * user's dashboards with it. The session is still open here, so a system
 * panel is not re-rendered (see intropage_panel_render()): it keeps its
 * stored result, rendered as user 0 by the poller, as it does not follow the
 * viewer's timespan.
 *
 * @param int|string $value The timespan in seconds, as selected.
 *
 * @return void
 */
function intropage_change_timespan($value): void {
	$user_id = (int) $_SESSION['sess_user_id'];

	if (filter_var($value, FILTER_VALIDATE_INT)) {
		set_user_setting('intropage_timespan', $value);
	}

	intropage_render_cache_forget_user($user_id);

	$panels = db_fetch_assoc_prepared('SELECT DISTINCT ipd.id, ipd.user_id
		FROM plugin_intropage_panel_dashboard AS ipda
		INNER JOIN plugin_intropage_panel_data AS ipd
		ON ipda.panel_id = ipd.id
		WHERE ipda.user_id = ?
		AND ipd.user_id IN (0, ?)',
		[$user_id, $user_id]) ?: [];

	foreach ($panels as $panel) {
		$owner_id   = (int) $panel['user_id'];
		$qpanel     = get_panel($panel['id'], $owner_id);
		$definition = $qpanel['definition'];

		if (!empty($definition['trends_func']) && function_exists($definition['update_func'])) {
			intropage_panel_render($definition['update_func'], $qpanel, $owner_id, $value);
		}
	}
}

/**
 * Determines whether a panel is currently usable: it must exist in the
 * (already availability-pruned) panel library, and if it declares
 * required plugin dependencies, all of those plugins must be enabled.
 * Called throughout this plugin (e.g. panel update functions,
 * intropage_actions_timespan()) before running a panel's logic.
 *
 * @param string $panel_id The panel id to check.
 *
 * @return bool True if the panel exists and its required plugins (if
 *              any) are all enabled, false otherwise.
 */
function is_panel_enabled(string $panel_id): bool {
	$panels = initialize_panel_library();

	// Panel library prunes unavailable panels
	if (!isset($panels[$panel_id])) {
		return false;
	}

	if ($panels[$panel_id]['requires'] !== false) {
		$plugins = explode(',', $panels[$panel_id]['requires']);
		$good    = true;

		foreach ($plugins as $plugin) {
			$plugin = trim($plugin);

			if (!api_plugin_is_enabled($plugin)) {
				$good = false;
			}
		}

		if (!$good) {
			return false;
		}
	}

	return true;
}

/**
 * Determines whether a user is permitted to view a given panel, based
 * on the union of their own JSON-encoded panel permissions and those of
 * any user groups they belong to, caching the resolved permission set
 * per user for the duration of the request. Called from
 * get_allowed_panels() and other panel-visibility checks.
 *
 * @param string $panel_id The panel id to check permission for.
 * @param int    $user_id  The user id to check; 0 uses the current
 *                         session user.
 *
 * @return bool True if the user (directly or via a group) is permitted
 *              to view the panel, false otherwise.
 */
function is_panel_allowed(string $panel_id, int $user_id = 0): bool {
	static $permissions = [];

	if ($user_id == 0) {
		$user_id = $_SESSION['sess_user_id'];
	}

	if (!isset($permissions[$user_id])) {
		// group permission

		// See if they have access to any group realms
		$user_groups = db_fetch_assoc_prepared('SELECT *
			FROM user_auth_group_members
			WHERE user_id = ?',
			[$user_id]);

		if (cacti_sizeof($user_groups)) {
			foreach ($user_groups as $g) {
				$g_perm = db_fetch_cell_prepared('SELECT permissions
				FROM plugin_intropage_user_group_auth
				WHERE user_group_id = ?',
					[$g['group_id']]);

				if ($g_perm) {
					$g_perm = json_decode($g_perm, true);

					// A malformed permission set grants nothing.
					foreach (is_array($g_perm) ? $g_perm : [] as $pid => $data) {
						if ($data == 'on') {
							$permissions[$user_id][$pid] = 'on';
						}
					}
				}
			}
		}

		$u_perm = db_fetch_cell_prepared('SELECT permissions
			FROM plugin_intropage_user_auth
			WHERE user_id = ?',
			[$user_id]);

		if ($u_perm) {
			$u_perm = json_decode($u_perm, true);

			// A malformed permission set grants nothing.
			foreach (is_array($u_perm) ? $u_perm : [] as $pid => $data) {
				if ($data == 'on') {
					$permissions[$user_id][$pid] = 'on';
				}
			}
		}
	}

	if (isset($permissions[$user_id][$panel_id])) {
		if ($permissions[$user_id][$panel_id] == 'on') {
			return true;
		}
	}

	return false;
}

/**
 * Returns the full set of panel ids a user is permitted to view, based
 * on the union of their own JSON-encoded panel permissions and those of
 * any user groups they belong to. Called from hmib_config_arrays()-
 * style setup code and from display.php to determine a user's panel
 * count.
 *
 * @param int $user_id The user id to resolve; 0 uses the current
 *                     session user.
 *
 * @return array|false A map of panel_id => 'on' for allowed panels, or
 *                     false if the user has no stored permissions.
 */
function get_allowed_panels(int $user_id = 0) {
	if ($user_id == 0) {
		$user_id = $_SESSION['sess_user_id'];
	}

	$permissions = [];

	// group permission

	// See if they have access to any group realms
	$user_groups = db_fetch_assoc_prepared('SELECT *
		FROM user_auth_group_members
		WHERE user_id = ?',
		[$user_id]);

	if (cacti_sizeof($user_groups)) {
		foreach ($user_groups as $g) {
			$g_perm = db_fetch_cell_prepared('SELECT permissions
			FROM plugin_intropage_user_group_auth
			WHERE user_group_id = ?',
				[$g['group_id']]);

			if ($g_perm) {
				$g_perm = json_decode($g_perm, true);

				// A malformed permission set grants nothing.
				foreach (is_array($g_perm) ? $g_perm : [] as $panel_id => $data) {
					if ($data == 'on') {
						$permissions[$panel_id] = 'on';
					}
				}
			}
		}
	}

	$u_perm = db_fetch_cell_prepared('SELECT permissions
			FROM plugin_intropage_user_auth
			WHERE user_id = ?',
		[$user_id]);

	if ($u_perm) {
		$u_perm = json_decode($u_perm, true);

		// A malformed permission set grants nothing.
		foreach (is_array($u_perm) ? $u_perm : [] as $panel_id => $data) {
			if ($data == 'on') {
				$permissions[$panel_id] = 'on';
			}
		}
	}

	return (cacti_sizeof($permissions) ? $permissions : false);
}

/**
 * Removes the panels of a dashboard that the user is no longer permitted to
 * see: the dashboard link and the user's own panel data row.
 *
 * @param int $user_id      The user whose dashboard is cleaned up.
 * @param int $dashboard_id The dashboard to clean up.
 *
 * @return int The number of panels removed.
 */
function intropage_remove_prohibited_panels(int $user_id, int $dashboard_id): int {
	$panels = db_fetch_assoc_prepared('SELECT pd.panel_id AS panel_name, pd.id AS id
		FROM plugin_intropage_panel_data AS pd
		INNER JOIN plugin_intropage_panel_dashboard AS pda
		ON pd.id = pda.panel_id
		WHERE pda.user_id = ?
		AND pda.dashboard_id = ?',
		[$user_id, $dashboard_id]) ?: [];

	$removed = 0;

	foreach ($panels as $one) {
		if (!is_panel_allowed($one['panel_name'])) {
			db_execute_prepared('DELETE FROM plugin_intropage_panel_dashboard
				WHERE user_id = ?
				AND dashboard_id = ?
				AND panel_id = ?',
				[$user_id, $dashboard_id, $one['id']]);

			db_execute_prepared('DELETE FROM plugin_intropage_panel_data
				WHERE user_id = ?
				AND id = ?',
				[$user_id, $one['id']]);

			$removed++;
		}
	}

	return $removed;
}

/**
 * Determines whether the current user may view an existing panel row. The
 * admin alert and maintenance panels are rendered for every user and are not
 * listed on the permission forms, so they are always visible; every other
 * panel needs the per-user or per-group permission.
 *
 * @param mixed $panel_id The panel_id (name) stored on the panel data row.
 *
 * @return bool True if the panel may be shown to the current user.
 */
function intropage_panel_visible($panel_id): bool {
	$panel_id = (string) $panel_id;

	if ($panel_id === 'admin_alert' || $panel_id === 'maint') {
		return true;
	}

	return is_panel_allowed($panel_id);
}

/**
 * Builds the force-reload control shown in a force-enabled panel's
 * header. Clicking it invokes reload_panel() (see js/intropage.js),
 * which spins the fa-sync-alt glyph while the panel reloads.
 *
 * @param int|string $panel_id The id of the panel the control reloads.
 *
 * @return string The reload button markup, including the fa-sync-alt
 *                glyph.
 */
function intropage_panel_reload_button($panel_id): string {
	return sprintf(
		"<button type='button' id='reloadid_%s' title='%s' class='ccTool reload_panel_now' data-tool='refresh'><i class='fa fa-sync-alt'></i></button>",
		$panel_id,
		__esc('Reload Panel', 'intropage')
	);
}

/**
 * Builds a dashboard panel's shared card-chrome header: the left-hand
 * drag handle, the title and the per-card tools (shrink/grow height,
 * maximize, reload, remove). The severity is conveyed with the plugin's
 * existing per-theme color_<alarm> class so it follows the active theme.
 *
 * @param int|string $panel_id     The panel's data-row id.
 * @param string     $name         The already-escaped panel title.
 * @param string     $alarm        Severity class suffix (red/yellow/green/grey).
 * @param string     $height       Current height step (normal/double/triple).
 * @param string     $drop_url     The disable-panel (remove) href.
 * @param bool       $has_details  Whether the panel exposes a details view.
 * @param bool       $force        Whether the force-reload control is shown.
 * @param bool       $height_fixed Whether the panel's height is locked.
 * @param string     $filtered     Description of the dashboard filters the
 *                                 panel is rendered with; when set, a
 *                                 filtered indicator carries it as tooltip.
 * @param string     $width        The panel's width on this dashboard.
 *
 * @return string The <header> markup for the card.
 */
function intropage_panel_header($panel_id, $name, $alarm, $height, $drop_url, $has_details, $force, $height_fixed, string $filtered = '', string $width = 'quarter-panel'): string {
	$h  = '<header class="ccCardHeader color_' . $alarm . '">';
	$h .= '<button type="button" class="ccDrag" aria-label="' . __esc('Reorder panel', 'intropage') . '" title="' . __esc('Drag to reorder', 'intropage') . '"><i class="fa fa-bars"></i></button>';
	$h .= '<h2 class="ccTitle">' . $name . '</h2>';

	if ($filtered !== '') {
		$h .= '<span class="intropage_filtered" title="' . html_escape($filtered) . '" aria-label="' . html_escape($filtered) . '"><i class="fa fa-filter"></i></span>';
	}

	$is_fav = db_fetch_cell_prepared("SELECT EXISTS(SELECT 1 FROM plugin_intropage_panel_data
		WHERE id = ? AND panel_id='favourite_graph')",
		[$panel_id]);

	$h .= '<span class="ccTools">';

	if (!$height_fixed) {
		if ($is_fav) {
			if ($width == 'half-panel') {
				$h .= sprintf('<button type="button" id="heightless_id_%s" data-panel="panel_%s" class="ccTool heightless" data-tool="shrink" title="%s"><i class="fas fa-compress-arrows-alt"></i></button>', $panel_id, $panel_id, __esc('Smaller graph', 'intropage'));
			} else {
				$h .= sprintf('<button type="button" id="heightmore_id_%s" data-panel="panel_%s" class="ccTool heightmore" data-tool="grow" title="%s"><i class="fas fa-expand-arrows-alt"></i></button>', $panel_id, $panel_id, __esc('Bigger graph', 'intropage'));
			}
		} else {
			if ($height == 'double' || $height == 'triple') {
				$h .= sprintf('<button type="button" id="heightless_id_%s" data-panel="panel_%s" class="ccTool heightless" data-tool="shrink" title="%s"><i class="fa fa-arrow-up"></i></button>', $panel_id, $panel_id, __esc('Fewer rows', 'intropage'));
			}

			if ($height == 'normal' || $height == 'double') {
				$h .= sprintf('<button type="button" id="heightmore_id_%s" data-panel="panel_%s" class="ccTool heightmore" data-tool="grow" title="%s"><i class="fa fa-arrow-down"></i></button>', $panel_id, $panel_id, __esc('More rows', 'intropage'));
			}
		}
	}

	if ($has_details) {
		$h .= sprintf('<button type="button" class="ccTool maxim" data-tool="maximize" detail-panel="%s" title="%s"><i class="fa fa-window-maximize"></i></button>', $panel_id, __esc('Show Details', 'intropage'));
	}

	if ($force) {
		$h .= intropage_panel_reload_button($panel_id);
	}

	$h .= sprintf('<a href="%s" data-panel="panel_%s" class="ccTool droppanel" data-tool="remove" title="%s"><i class="fa fa-times"></i></a>', html_escape($drop_url), $panel_id, __esc('Disable panel', 'intropage'));
	$h .= '</span>';
	$h .= '</header>';

	return $h;
}

/**
 * Resolves a panel data row for rendering: the user it renders as is the
 * row's owner (user 0 for a system row), and the panel is looked up by the
 * row id, so the row the dashboard asked for is the row rendered and stored.
 * A user can hold several rows of one panel, so a lookup by panel id could
 * return another of them.
 *
 * @param array $row A plugin_intropage_panel_data row, with 'id' and 'user_id'.
 *
 * @return array{0: int, 1: array} The owner user id and the get_panel() result.
 */
function intropage_panel_row_source(array $row): array {
	$user_id = (int) ($row['user_id'] ?? 0);

	return [$user_id, get_panel((int) $row['id'], $user_id)];
}

/**
 * AJAX endpoint that reloads and renders a single dashboard panel's
 * header and body markup: forces an update when the panel's stored
 * data contains a &lt;script&gt; tag or the client explicitly requested a
 * forced reload, otherwise updates only when the panel's refresh
 * interval has elapsed, then prints the panel's header controls
 * (reload/detail/resize/remove links) and its rendered data. Called
 * from process_page_request_variables() when action=reload.
 *
 * @return void This function prints its output directly and calls
 *              exit().
 *
 * @global array $panels Populated by initialize_panel_library(); used
 *                       to resolve the panel's definition and render
 *                       options.
 * @global array $config Cacti global configuration array; used to
 *                       build the disable-panel redirect URL.
 */
function intropage_reload_panel(): void {
	global $panels, $config;

	$login_opts = get_login_opts();

	if ($login_opts == 4) {
		$redirectPage = $config['url_path'] . 'plugins/intropage/intropage.php';
	} else {
		$redirectPage = 'index.php';
	}

	$panel_id = get_filter_request_var('panel_id');

	$forced_update = get_nfilter_request_var('force') == 'true' ? true : false;

	$dashboard_id = intropage_request_dashboard_id();
	$height       = intropage_placement_height($panel_id, $_SESSION['sess_user_id'], $dashboard_id);

	$panel = db_fetch_row_prepared('SELECT *
		FROM plugin_intropage_panel_data
		WHERE id = ?
		AND user_id IN (0, ?)',
		[$panel_id, $_SESSION['sess_user_id']]);

	if (is_array($panel) && cacti_sizeof($panel) && !intropage_panel_visible($panel['panel_id'])) {
		print __('Panel not found', 'intropage');

		return;
	}

	// Close the session to allow other tabs to operate
	session_write_close();

	if (is_array($panel) && cacti_sizeof($panel)) {
		// Source panel (not favgraph)
		if (isset($panels[$panel['panel_id']])) {
			$spanel = $panels[$panel['panel_id']];
		}

		if ($panel['fav_graph_id'] > 0) {
			$width                                      = intropage_placement_width($panel_id, $_SESSION['sess_user_id'], $dashboard_id, 'quarter-panel');
			if ($width == 'full-panel') {
				$width = 'half-panel';
			}
			$data                                       = intropage_favourite_graph($panel['fav_graph_id'], $panel['fav_graph_timespan'], $width);
			$panels[$panel['panel_id']]['height_fixed'] = false;
		} elseif (isset($spanel) && cacti_sizeof($spanel) > 0) {
			$function = $spanel['update_func'];
			// This endpoint exits; the lookup is unit-tested via intropage_panel_row_source().
			// @codeCoverageIgnoreStart
			[$user_id, $qpanel] = intropage_panel_row_source($panel);
			// @codeCoverageIgnoreEnd

			if (function_exists($function)) {
				// @codeCoverageIgnoreStart
				if (!is_panel_enabled($panel['panel_id'])) {
					// A registered (or built-in) panel whose required plugin was
					// disabled after it was added to a dashboard must not keep
					// executing its callback.
					$data = ['alarm' => 'grey', 'data' => __('This panel is unavailable because its required plugin is disabled.', 'intropage')];
				} else {
					// Reload or show the stored data, or render the panel for
					// the dashboard's active filters and height without storing it.
					$data = intropage_panel_view_data($function, $qpanel, $user_id, $forced_update, (int) $_SESSION['sess_user_id'], $dashboard_id, $height);
				}
				// @codeCoverageIgnoreEnd
			} else {
				$data = __('The Panel includes a render function but it does not exist.', 'intropage');
			}
		} else {
			$data = __('The Panel does not have a render function.', 'intropage');
		}

		$name   = isset($data['name']) ? html_escape($data['name']) : __esc('Not Found', 'intropage');
		$alarm  = isset($data['alarm']) && $data['alarm'] !== '' ? $data['alarm'] : 'grey';

		// View glue: header markup is unit-tested via intropage_panel_header();
		// this endpoint prints then exit()s, so it is unreachable from the unit suite.
		// @codeCoverageIgnoreStart
		$drop_url     = "$redirectPage?intropage_action=droppanel&panel_id=$panel_id&dashboard_id=" . $_SESSION['dashboard_id'];
		$force        = isset($panels[$panel['panel_id']]['force']) && $panels[$panel['panel_id']]['force'] === true;
		$has_details  = $panel['fav_graph_id'] > 0 || !empty($spanel['details_func']);
		$height_fixed = !empty($panels[$panel['panel_id']]['height_fixed']);
		$filtered     = (string) ($data['filtered'] ?? '');

		print intropage_panel_header($panel_id, $name, $alarm, $height, $drop_url, $has_details, $force, $height_fixed, $filtered, $width ?? 'quarter-panel');

		print "<div class='panel_data ccCardBody'>";
		// @codeCoverageIgnoreEnd

		if (isset($data['data']) && trim((string) $data['data']) != '') {
			print $data['data'];
		} else {
			print __('No Data Found.  Either wait for next check, <br/>or use the Force Reload if available.', 'intropage');
		}
	} else {
		// This endpoint prints then exit()s, so it is unreachable from the unit suite.
		// @codeCoverageIgnoreStart
		print '<div class="panel_header color_grey">';
		print '<div class="panel_name">' . __('Panel not found', 'intropage') . '</div>';

		printf("<div class='panel_actions'></div>");
		print '</div>'; // end of header
		print "<div class='panel_data'>";

		print __('Panel not found', 'intropage');
		// @codeCoverageIgnoreEnd
	}

	print '</div>'; // end of panel_data
	exit;
}

/**
 * Builds the title row of a panel's detail view.
 *
 * @param array $data The detail function's result: 'name' and 'alarm'.
 *
 * @return string The title row markup, with the name and colour escaped.
 */
function intropage_detail_title(array $data): string {
	return '<div class="cactiTableTitleRow">'
		. '<div class="cactiTableTitle">' . html_escape((string) $data['name']) . '</div>'
		. '<div class="cactiTableButton"><i class="fas fa-circle color_' . html_escape((string) $data['alarm']) . '_bubble"></i></div>'
		. '</div>';
}

/**
 * Builds the label of a panel row in the panel settings form: the panel
 * name and its description as a tooltip.
 *
 * @param array $panel The panel row: 'name' and 'description'.
 *
 * @return string The label markup, with the name and description escaped.
 */
function intropage_panel_setting_label(array $panel): string {
	return '<div class="formFieldName">' . html_escape((string) $panel['name']) . '</div>'
		. '<div class="cactiTooltipHint fa fa-question-circle">'
		. '<span style="display:none;">' . html_escape((string) $panel['description']) . '</span>'
		. '</div>';
}

/**
 * AJAX endpoint that renders a panel's detail view: invokes the panel
 * definition's 'details_func' and prints the resulting title/alarm/
 * detail markup. Called from process_page_request_variables() when
 * action=details.
 *
 * @return void This function prints its output directly and calls
 *              exit().
 *
 * @global array $panels Populated by initialize_panel_library();
 *                       reserved/declared for parity with other
 *                       functions in this file; not used directly here.
 */
function intropage_detail_panel(): void {
	global $panels;

	$panel_id = get_filter_request_var('panel_id');

	// Look the row up before get_panel(), which would create a row for an id that does not exist
	$panel_name = db_fetch_cell_prepared('SELECT panel_id
		FROM plugin_intropage_panel_data
		WHERE id = ?
		AND user_id IN (0, ?)',
		[$panel_id, $_SESSION['sess_user_id']]);

	if (!intropage_panel_visible($panel_name)) {
		print __('Panel Not Found', 'intropage');

		return;
	}

	if ($panel_name === 'favourite_graph') {
		$graph = db_fetch_row_prepared('SELECT fav_graph_id, fav_graph_timespan
			FROM plugin_intropage_panel_data
			WHERE id = ?
			AND user_id = ?
			AND panel_id = ?',
			[$panel_id, $_SESSION['sess_user_id'], 'favourite_graph']);

		if (!is_array($graph) || (int) ($graph['fav_graph_id'] ?? 0) <= 0) {
			print __('Panel Not Found', 'intropage');

			return;
		}

		session_write_close();

		$data = intropage_favourite_graph((int) $graph['fav_graph_id'], (int) $graph['fav_graph_timespan'], 'half-panel', true);

		print intropage_detail_title($data);
		print $data['data'];

		return;
	}

	$panel = get_panel($panel_id, $_SESSION['sess_user_id']);

	// Close the session to allow other tabs to operate
	session_write_close();

	if (cacti_sizeof($panel)) {
		$spanel         = $panel['definition'];
		$data['alarm']  = $spanel['alarm'];
		$data['name']   = $spanel['name'];
		$data['detail'] = '';

		$function = $spanel['details_func'];

		// @codeCoverageIgnoreStart
		if (!is_panel_enabled($panel_name)) {
			$data['detail'] = __('This panel is unavailable because its required plugin is disabled.', 'intropage');
		} elseif (function_exists($function)) {
			$data = $function();
		} else {
			$data['detail'] = __('Details Function does not exist.', 'intropage');
		}

		// Printed before exit(); the title markup is unit-tested via intropage_detail_title().
		print intropage_detail_title($data);
		print $data['detail'];
		// @codeCoverageIgnoreEnd
	} else {
		print __('Panel Not Found', 'intropage');
	}

	exit;
}

/**
 * Record a completed collection, including the first run after installation.
 * The poller runs under its process lock. Trend names are not unique.
 *
 * @return void
 */
function intropage_poller_finished(): void {
	db_execute_prepared('INSERT INTO plugin_intropage_trends (name, value)
		SELECT ?, NOW() FROM DUAL
		WHERE NOT EXISTS (SELECT 1 FROM plugin_intropage_trends WHERE name = ?)',
		['ar_poller_finish', 'ar_poller_finish']);

	db_execute_prepared('UPDATE plugin_intropage_trends SET cur_timestamp = NOW() WHERE name = ?',
		['ar_poller_finish']);
}

/**
 * AJAX endpoint polled by the dashboard's auto-refresh JS: compares the
 * timestamp of the last completed poller cycle against the last time
 * this user's dashboard was refreshed, printing '1' (and recording a
 * new displayed-timestamp) if a refresh is warranted, or '0' otherwise.
 * Called from process_page_request_variables() when action=autoreload.
 *
 * @return void This function prints its output directly and calls
 *              exit().
 */
function intropage_autoreload(): void {
	$last_poller = db_fetch_cell_prepared('SELECT unix_timestamp(cur_timestamp)
		FROM plugin_intropage_trends
		WHERE name = ?',
		['ar_poller_finish']);

	$last_disp = db_fetch_cell_prepared('SELECT unix_timestamp(cur_timestamp)
		FROM plugin_intropage_trends
		WHERE name = ?',
		['ar_displayed_' . $_SESSION['sess_user_id']]);

	if (!$last_disp) {
		db_execute_prepared('INSERT INTO plugin_intropage_trends (name,value)
			VALUES (?, NOW())',
			['ar_displayed_' . $_SESSION['sess_user_id']]);

		$last_disp = $last_poller;
	}

	if ($last_poller > $last_disp) {
		db_execute_prepared('UPDATE plugin_intropage_trends
			SET cur_timestamp = NOW(), value = NOW()
			WHERE name = ?',
			['ar_displayed_' . $_SESSION['sess_user_id']]);

		print '1';
	} else {
		print '0';
	}

	exit;
}

/**
 * Resolves a panel's current stored data row (by numeric row id or by
 * panel_id) together with its static definition, creating a default
 * data row on first access if none exists yet (e.g. for a favorite
 * graph or a panel not yet added to the user's dashboard), and
 * decorates the result with a human-readable 'next update in' suffix
 * on its name. Called throughout this plugin (intropage_reload_panel(),
 * panel update functions, intropage_actions_timespan(), etc.) to fetch
 * a panel's combined data+definition.
 *
 * @param int|string $panel_id The panel's numeric row id, or its
 *                             string panel_id.
 * @param int        $user_id  The user id to scope the panel data to;
 *                             0 for system-level panels.
 *
 * @return array The combined panel data (id, panel_id, name, and other
 *               stored/derived fields) plus its 'definition' sub-array.
 */
function get_panel($panel_id, int $user_id = 0): array {
	// Either fetch by row id or panel_id
	if (is_numeric($panel_id)) {
		$panel = db_fetch_row_prepared('SELECT *, UNIX_TIMESTAMP(last_update) AS ts
			FROM plugin_intropage_panel_data
			WHERE id = ?
			AND user_id IN (0, ?)
			LIMIT 1',
			[$panel_id, $user_id]);

		if (is_array($panel) && isset($panel['panel_id'])) {
			$panel_id = $panel['panel_id'];
		}
	} else {
		$panel = db_fetch_row_prepared('SELECT *, UNIX_TIMESTAMP(last_update) AS ts
			FROM plugin_intropage_panel_data
			WHERE panel_id = ?
			AND user_id IN(0, ?)
			LIMIT 1',
			[$panel_id, $user_id]);
	}

	$definition = db_fetch_row_prepared('SELECT *
		FROM plugin_intropage_panel_definition
		WHERE panel_id = ?',
		[$panel_id]);

	// favourite graph exception
	if (!is_array($definition) || !cacti_sizeof($definition)) {
		$definition =  [];

		$definition['name']     = '';
		$definition['refresh']  = 300;
		$definition['trefresh'] = false;
		$definition['level']    = $_SESSION['sess_user_id'];
		$definition['priority'] = 99;
		$definition['alarm']    = 'grey';
		$definition['height']   = 'normal';
	}

	// Prefix the title with its source ("Core -" / "Plugin -") so every place
	// that renders the definition name (dashboard cards, detail dialog) shows
	// where the panel came from.
	$definition['name'] = intropage_prefix_panel_name((string) $panel_id, (string) $definition['name']);

	if (is_array($panel) && cacti_sizeof($panel)) {
		$last_update      = $panel['ts'];
		$refresh_interval = $panel['refresh_interval'];
		$trend_interval   = $panel['trend_interval'];
		$next_update      = $last_update + $refresh_interval - time();
		$panel['height']  = $panel['height'] ?? 'normal';

		$panel['name']    = $definition['name'] . __(' [Upd. in %s/%s]', intropage_readable_interval($next_update), intropage_readable_interval($refresh_interval), 'intropage');
	} else {
		$last_update      = time();
		$refresh_interval = $definition['refresh'];
		$trend_interval   = $definition['trefresh'];
		$next_update      = $refresh_interval;

		$panel = [];

		$panel['id']               = 0;
		$panel['panel_id']         = $panel_id;
		$panel['user_id']          = ($definition['level'] == PANEL_SYSTEM ? 0 : $_SESSION['sess_user_id']);
		$panel['last_update']      = date('Y-m-d H:i:s', $last_update);
		$panel['data']             = '';
		$panel['priority']         = $definition['priority'];
		$panel['alarm']            = $definition['alarm'];
		$panel['refresh_interval'] = $definition['refresh'];
		$panel['trend_interval']   = $definition['trefresh'];
		$panel['height']           = $definition['height'];

		// A row id that matches no row (deleted meanwhile, or not the user's)
		// must not create a row named after the number; only a panel id does.
		$panel['id']   = is_numeric($panel_id) ? 0 : sql_save($panel, 'plugin_intropage_panel_data');
		$panel['name'] = $definition['name'] . __(' [Upd. in %s/%s]', intropage_readable_interval($next_update), intropage_readable_interval($definition['refresh']), 'intropage');
	}

	return [
		'id'         => $panel['id'],
		'panel_id'   => $panel_id,
		'name'       => $panel['name'],
		'last'       => $last_update,
		'data'       => '',
		'next'       => $next_update,
		'alarm'      => $panel['alarm'],
		'refresh'    => $refresh_interval,
		'trefresh'   => $trend_interval,
		'panel'      => $panel,
		'definition' => $definition,
		'height'     => $panel['height']
	];
}

/**
 * Formats a duration in seconds as a human-readable interval string
 * (seconds/minutes/hours/days), choosing the largest applicable unit
 * and an optional abbreviated form. Called from get_panel() to build
 * each panel's 'next update in' display text.
 *
 * @param float $value The duration in seconds to format.
 * @param int   $round The number of decimal places to round the
 *                     displayed value to.
 * @param bool  $short Whether to use abbreviated unit labels (e.g.
 *                     'Sec'/'Min'/'Hrs') instead of full words.
 *
 * @return string The formatted interval string, or '-' if $value is
 *                not positive.
 */
function intropage_readable_interval(float $value, int $round = 0, bool $short = true): string {
	if ($value <= 0) {
		return '-';
	}

	if ($value < 60) {
		$value = round($value, $round);

		return $short ? __('%s Sec', $value, 'intropage') : __('%s Seconds', $value, 'intropage');
	} else {
		$value = $value / 60;
	}

	if ($value < 60) {
		$value = round($value, $round);

		return $short ? __('%s Min', $value, 'intropage') : __('%s Minutes', $value, 'intropage');
	} else {
		$value = $value / 60;
	}

	if ($value < 24) {
		$value = round($value, $round);

		return $short ? __('%s Hrs', $value, 'intropage') : __('%s Hours', $value, 'intropage');
	} else {
		$value = $value / 24;
		$value = round($value, $round);

		return __('%s Days', $value, 'intropage');
	}
}

/**
 * Returns the list of users whose panel data should be processed: just
 * the current session user when running interactively in a web
 * request, or every enabled user with an Intropage auth row when
 * running from the poller. Called from the poller/collection flow to
 * determine which users' panels to update.
 *
 * @return array A list of rows each containing at least an 'id' key.
 *
 * @global array $config Cacti global configuration array; used to
 *                       determine whether this is a web request.
 */
function get_user_list(): array {
	global $config;

	if ($config['is_web'] && $_SESSION['sess_user_id'] > 0) {
		// specific user wants his panel only
		$users = [
			[
				'id' => $_SESSION['sess_user_id']
			]
		];
	} else { // poller wants all
		$users = db_fetch_assoc_prepared('SELECT t1.id AS id
			FROM user_auth AS t1
			JOIN plugin_intropage_user_auth AS t2
			ON t1.id = t2.user_id
			WHERE t1.enabled = ?',
			['on']) ?: [];
	}

	return $users;
}

/**
 * Sets the session user a poller row runs as and returns it as an integer.
 * Panel definitions that have no data row yet come back from the poller's
 * LEFT JOIN with a NULL user_id; those are system panels and run as user 0,
 * so they neither fail get_panel()'s int parameter nor inherit the user of
 * the row processed before them.
 *
 * @param mixed $user_id The user_id column of the poller row, possibly null.
 *
 * @return int The user id now stored in the session.
 */
function intropage_poller_impersonate($user_id): int {
	$user_id = (int) $user_id;

	$_SESSION['sess_user_id'] = $user_id;

	return $user_id;
}

/**
 * Returns how the poller looks up the panel of a due row: by its data row id,
 * so the row that is due is the row rendered and stored, or by the panel id
 * for a system panel that has no data row yet (get_panel() then creates it).
 * Looking a row up by panel id would return the first row of that panel the
 * user can read, which need not be the due row.
 *
 * @param array $upanel A row from intropage_poller_due_panels().
 *
 * @return int|string The data row id, or the panel id when there is no row.
 */
function intropage_poller_panel_ref(array $upanel) {
	return (int) ($upanel['id'] ?? 0) > 0 ? (int) $upanel['id'] : (string) $upanel['panel_id'];
}

/**
 * Selects the panel data rows the poller has to refresh: those whose
 * refresh interval has passed and system panels that have no row yet. Rows
 * of users that no longer exist are left out, so the poller does not run
 * panel code for them (Cacti logs an authentication error for each).
 *
 * @return array The due rows.
 */
function intropage_poller_due_panels(): array {
	return db_fetch_assoc('SELECT pd.panel_id, pd.name, ud.id, ud.user_id, level,
		pd.refresh, ud.refresh_interval, pd.update_func
		FROM plugin_intropage_panel_definition AS pd
		LEFT JOIN plugin_intropage_panel_data AS ud
		ON pd.panel_id = ud.panel_id
		LEFT JOIN user_auth AS ua
		ON ua.id = ud.user_id
		WHERE (UNIX_TIMESTAMP(last_update) < UNIX_TIMESTAMP() - refresh_interval
		OR (last_update IS NULL AND level = 0))
		AND (ud.user_id IS NULL OR ud.user_id = 0 OR ua.id IS NOT NULL)') ?: [];
}

/**
 * Deletes dashboard links, panel data rows, dashboards and auto-refresh
 * markers of users that no longer exist, a bounded number per call. The user_remove hook does this when a
 * user is deleted while the plugin is active; rows are left behind when it
 * was not. System rows (user 0) are never touched, and nothing is deleted
 * when the user table cannot be read or is empty.
 *
 * @param int $limit The most rows deleted from each table per call.
 *
 * @return void
 */
function intropage_purge_orphan_rows(int $limit = 500): void {
	if ((int) db_fetch_cell('SELECT COUNT(*) FROM user_auth') === 0) {
		return;
	}

	$limit = max(1, $limit);

	db_execute('DELETE FROM plugin_intropage_panel_dashboard
		WHERE user_id > 0
		AND user_id NOT IN (SELECT id FROM user_auth)
		LIMIT ' . $limit);

	db_execute('DELETE FROM plugin_intropage_panel_data
		WHERE user_id > 0
		AND user_id NOT IN (SELECT id FROM user_auth)
		LIMIT ' . $limit);

	db_execute('DELETE FROM plugin_intropage_dashboard
		WHERE user_id > 0
		AND user_id NOT IN (SELECT id FROM user_auth)
		LIMIT ' . $limit);

	// Auto-refresh markers are named ar_displayed_<user id>.
	db_execute("DELETE FROM plugin_intropage_trends
		WHERE name REGEXP '^ar_displayed_[0-9]+$'
		AND CAST(SUBSTRING(name, 14) AS UNSIGNED) NOT IN (SELECT id FROM user_auth)
		LIMIT " . $limit);

	intropage_purge_orphan_filters($limit);
	intropage_purge_render_cache($limit);
}

/**
 * Persists a panel's freshly computed data/alarm state back to its
 * plugin_intropage_panel_data row and updates its last-update
 * timestamp. Called at the end of every panel's data-update function.
 *
 * @param array $panel   The panel's data row, including 'id', 'data',
 *                       and 'alarm'.
 * @param int   $user_id The user id to scope the update to; 0 for
 *                       system-level panels.
 *
 * @return void
 */
function save_panel_result(array $panel, int $user_id = 0): void {
	// A filtered render is returned to the viewer but never stored, so the
	// shared stored result stays unfiltered.
	if (!empty($panel['transient'])) {
		intropage_transient_store($panel);

		return;
	}

	db_execute_prepared('UPDATE plugin_intropage_panel_data
		SET data = ?, alarm = ?, user_id = ?, last_update = NOW()
		WHERE id = ?',
		[$panel['data'], $panel['alarm'], $user_id, $panel['id']]);
}

/**
 * Fetches a panel's stored rendered data/alarm/last-update/height
 * fields (plus a formatted recheck interval), substituting a
 * placeholder message when no data has been collected yet. Called from
 * intropage_reload_panel() and display-rendering code to obtain a
 * panel's current display content.
 *
 * @param int|string $panel_id The panel's numeric row id or string
 *                             panel_id.
 * @param int        $user_id  The user id to scope the panel data to;
 *                             0 for system-level panels.
 *
 * @return array The panel's data row (id, data, alarm, last_update,
 *               height, recheck) plus its resolved 'name'.
 */
function get_panel_data($panel_id, int $user_id = 0): array {
	$panel = get_panel($panel_id, $user_id);

	$data = db_fetch_row_prepared("SELECT id, data, alarm, last_update, height,
		concat(floor(TIME_FORMAT(SEC_TO_TIME(refresh_interval), '%H') / 24), 'd ',
		MOD(TIME_FORMAT(SEC_TO_TIME(refresh_interval), '%H'), 24), 'h:',
		TIME_FORMAT(SEC_TO_TIME(refresh_interval), '%im')) AS recheck
		FROM plugin_intropage_panel_data
		WHERE id = ?
		AND user_id IN (0, ?)",
		[$panel['id'], $user_id]);

	if (!is_array($data)) {
		$data = [];
	}

	if (cacti_sizeof($data) && trim((string) ($data['data'] ?? '')) == '') {
		if (!empty($panel['force'])) {
			$data['data'] = __('No Data Present.  Either Force Update, or wait for next Cacti Polling cycle.', 'intropage');
		} else {
			$data['data'] = __('No Data Present.  This Panel does not allow for Forced Updates.  You will have to wait until the Cacti\'s Poller to perform the check.', 'intropage');
		}
	}

	$data['name'] = $panel['name'];

	/* Cached panel markup is generated by the poller and stored nonce-free with
	 * a placeholder; substitute this request's live CSP nonce at render time so
	 * the inline chart scripts are authorized under the page's current nonce. */
	if (is_array($data) && isset($data['data'])) {
		$nonce        = function_exists('plugin_intropage_csp_nonce') ? plugin_intropage_csp_nonce() : '';
		$data['data'] = str_replace('###INTROPAGE_CSP_NONCE###', $nonce, (string) $data['data']);
	}

	return $data;
}

/**
 * Checks whether a user has been granted Cacti's console-access realm
 * (realm id 8). Called from include/tab.php and intropage_console_after()
 * to decide whether a user has full console access alongside Intropage.
 *
 * @param int $user_id The user id to check.
 *
 * @return bool True if the user has console-access realm permission,
 *              false otherwise.
 */
function get_console_access(int $user_id): bool {
	return (db_fetch_assoc_prepared('SELECT realm_id
		FROM user_auth_realm
		WHERE user_id = ?
		AND user_auth_realm.realm_id=8',
		[$user_id])) ? true : false;
}

/**
 * Builds (and request-caches in a static/session variable) the full
 * panel library by including every file in panellib/ and calling its
 * 'register_*' function, pruning any panel whose required plugin(s)
 * aren't installed/enabled and optionally auto-unregistering their
 * stored data when 'intropage_unregister' is enabled. Called
 * throughout this plugin (display_information(), panel action
 * handlers, is_panel_enabled(), etc.) wherever the set of available
 * panels is needed.
 *
 * @return array The available panel definitions, keyed by panel id.
 *
 * @global array $config   Cacti global configuration array; used to
 *                         locate the panellib directory.
 * @global array $registry Populated here with each panellib file's
 *                         category metadata (via its 'register_*'
 *                         function).
 */
function initialize_panel_library(): array {
	global $config, $registry;

	static $panel_library = [];

	// A registration mutation in this request raises this flag to discard the
	// cached library so the next build reflects the change.
	if (!empty($GLOBALS['intropage_panel_library_stale'])) {
		$panel_library = [];
		$GLOBALS['intropage_panel_library_stale'] = false;
	}

	if (!cacti_sizeof($panel_library)) {
		$panels    = [];
		$uninstall = [];

		$files  = glob($config['base_path'] . '/plugins/intropage/panellib/*.php') ?: [];

		if (cacti_sizeof($files)) {
			foreach ($files as $file) {
				$basename = str_replace('.php', '', basename($file));

				if (basename($file) != 'index.php') {
					include_once($file);
				}

				if (function_exists('register_' . $basename)) {
					$base_panels = call_user_func('register_' . $basename);

					// Check to see if the panel should be activated
					foreach ($base_panels as $panel_id => $p) {
						// Tag built-in panels with the reserved 'intropage'
						// owner so their titles are prefixed "Core -".
						$base_panels[$panel_id]['plugin'] = 'intropage';

						if (isset($p['requires']) && $p['requires'] !== false) {
							$plugins = explode(',', $p['requires']);

							foreach ($plugins as $plugin) {
								$status = db_fetch_cell_prepared('SELECT `status`
									FROM plugin_config
									WHERE directory = ?',
									[$plugin]);

								if (empty($status)) {
									$uninstall[] = $panel_id;
									unset($base_panels[$panel_id]);

									break;
								}
							}
						}
					}

					$panels += $base_panels;
				}
			}
		}

		// Handle panels whose required plugin is no longer installed.
		intropage_unregister_missing_panels($uninstall);

		// Merge in panels published by third-party plugins via the
		// registration API. These are kept in a separate table and
		// contributed last so they can extend, but never silently clobber,
		// the built-in panellib panels.
		$panel_library = intropage_merge_registered_panels($panels);

		// Drop panels an administrator has disabled on the Panel Library
		// management page (core or third-party), so they are hidden from
		// dashboards, the panel picker and the poller without deleting data.
		// When the disabled panels cannot be read, offer no panels rather
		// than ones an administrator turned off; nothing is cached, so the
		// next call builds the library again.
		$disabled = intropage_disabled_panel_ids();

		if ($disabled === null) {
			$panel_library = [];

			return [];
		}

		foreach ($disabled as $disabled_id) {
			unset($panel_library[$disabled_id]);
		}

		$_SESSION['intropage_panel_library'] = $panel_library;
	}

	return $panel_library;
}

/**
 * Removes the stored footprint (dashboard placements, data and definition
 * rows) of panels whose required plugin is no longer installed, when the
 * administrator has enabled automatic unregistering. Factored out of
 * initialize_panel_library() so the cleanup is unit-testable in isolation.
 *
 * @param array $uninstall Panel ids whose required plugin is missing.
 *
 * @return void
 */
function intropage_unregister_missing_panels(array $uninstall): void {
	if (!cacti_sizeof($uninstall) || read_config_option('intropage_unregister') != 'on') {
		return;
	}

	foreach ($uninstall as $panel_id) {
		$id = db_fetch_cell_prepared('SELECT id
			FROM plugin_intropage_panel_data
			WHERE panel_id = ?',
			[$panel_id]);

		if ($id > 0) {
			db_execute_prepared('DELETE FROM plugin_intropage_panel_dashboard
				WHERE panel_id = ?',
				[$id]);

			db_execute_prepared('DELETE FROM plugin_intropage_panel_data
				WHERE id = ?',
				[$id]);

			db_execute_prepared('DELETE FROM plugin_intropage_panel_definition
				WHERE panel_id = ?',
				[$panel_id]);
		}
	}
}

/**
 * Merges the panels published by third-party plugins through the registration
 * API into a built-in panel library array. Registered panels are contributed
 * last so they can extend, but never silently clobber, the built-in panellib
 * panels. Factored out of initialize_panel_library() for unit-testability.
 *
 * @param array $library The built-in panel library, keyed by panel id.
 *
 * @return array The library with enabled registrations merged in.
 */
function intropage_merge_registered_panels(array $library): array {
	$registered = intropage_load_registered_panels();

	if (cacti_sizeof($registered)) {
		$library += $registered;
	}

	return $library;
}

/**
 * Bulk-upserts a set of panel definitions into
 * plugin_intropage_panel_definition, used to (re-)synchronize the
 * database with the panel library's in-code definitions. Intended to
 * be called after modifying registered panel definitions (e.g. by a
 * third-party plugin via intropage_add_panel()) to persist them.
 *
 * @param array $panels The panel definitions to upsert, keyed by
 *                      panel id, each with the full set of definition
 *                      fields (name, level, class, priority, alarm,
 *                      requires, update_func, details_func,
 *                      trends_func, refresh, trefresh, description,
 *                      height).
 *
 * @return void
 */
function update_registered_panels(array $panels): void {
	$prefix = 'INSERT INTO plugin_intropage_panel_definition
		(panel_id, name, level, class, priority, alarm, requires, update_func, details_func, trends_func, refresh, trefresh, description, height) VALUES';

	$suffix = 'ON DUPLICATE KEY UPDATE
		name=VALUES(name),
		level=VALUES(level),
		class=VALUES(class),
		priority=VALUES(priority),
		alarm=VALUES(alarm),
		requires=VALUES(requires),
		update_func=VALUES(update_func),
		details_func=VALUES(details_func),
		trends_func=VALUES(trends_func),
		refresh=VALUES(refresh),
		trefresh=VALUES(trefresh),
		description=VALUES(description),
		height=VALUES(height)';

	$sql    = [];
	$params = [];

	if (cacti_sizeof($panels)) {
		foreach ($panels as $panel_id => $panel) {
			$sql[]  = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
			$params = array_merge($params, [
				$panel_id, $panel['name'], $panel['level'], $panel['class'],
				$panel['priority'], $panel['alarm'], $panel['requires'],
				$panel['update_func'], $panel['details_func'], $panel['trends_func'],
				$panel['refresh'], $panel['trefresh'], $panel['description'], $panel['height'],
			]);
		}

		db_execute_prepared($prefix . implode(', ', $sql) . $suffix, $params);
	}
}

/**
 * Renders a user's chosen favorite graph as an embedded graph image for
 * a given timespan, sized according to the user's configured panel
 * line count. Called from intropage_reload_panel() when rendering a
 * panel backed by a favorite graph rather than a registered panel
 * definition.
 *
 * @param int $fav_graph_id       The local_graph_id of the favorite
 *                                graph to render.
 * @param int $fav_graph_timespan A graph_timeshifts key selecting the
 *                                graph's display timespan.
 * @param string $width          The graph panel's width on this dashboard.
 * @param bool $show_legend      Whether to include the legend in the graph.
 *
 * @return array|null The rendered panel result ('name', 'alarm',
 *                    'data'), a placeholder without the graph title
 *                    when the session user may not view the graph, or
 *                    null if $fav_graph_id is not set.
 *
 * @global array $config           Cacti global configuration array;
 *                                 used to build the graph image URL and
 *                                 include the time library.
 * @global array $graph_timeshifts Map of timespan key => display label,
 *                                 used to build the graph's title.
 */
function intropage_favourite_graph(int $fav_graph_id, int $fav_graph_timespan, string $width = 'quarter-panel', bool $show_legend = false) {
	global $config, $graph_timeshifts;

	$lines = intropage_get_lines($_SESSION['sess_user_id']);

	if ($lines == 5) {
		$graph_height = 100;
	} elseif ($lines == 10) {
		$graph_height = 170;
	} else {
		$graph_height = 250;
	}

	if (!empty($fav_graph_id)) {
		// Re-check on every render: graph permissions can change after the favourite was added.
		if (!is_graph_allowed($fav_graph_id, (int) $_SESSION['sess_user_id'])) {
			return [
				'name'  => __('Favorite Graph', 'intropage'),
				'alarm' => 'grey',
				'data'  => __('You do not have permission to view this graph', 'intropage'),
			];
		}

		$result = [
			'name'   => '', // we don't need name here
			'alarm'  => 'grey',
			'data'   => '',
		];

		include_once($config['base_path'] . '/lib/time.php');

		$result['name'] .= ' ' . db_fetch_cell_prepared('SELECT title_cache
			FROM graph_templates_graph
			WHERE local_graph_id = ?',
			[$fav_graph_id]);

		$result['name'] .= ' - ' . $graph_timeshifts[$fav_graph_timespan];

		$timespan        = [];
		$first_weekdayid = read_user_setting('first_weekdayid');

		get_timespan($timespan, time(),$fav_graph_timespan , $first_weekdayid);

		$result['data'] = '<table class="cactiTable"><tr><td class="center"><img class="intrograph" src="' . $config['url_path'] .
			'graph_image.php' .
			'?local_graph_id=' . $fav_graph_id .
			'&graph_height=' . $graph_height .
			'&graph_width=' . ($width == 'half-panel' ? 600 : 300) .
			'&disable_cache=true' .
			'&graph_start=' . $timespan['begin_now'] .
			'&graph_end=' . $timespan['end_now'] .
			($show_legend ? '' : '&graph_nolegend=true') .
			'" /></td></tr></table>';

		return $result;
	}

	return null;
}

/**
 * Encodes one pie or treemap data column as a JavaScript array literal.
 * Labels come from the database (for example device template names), so
 * they are encoded as JSON with the characters that can end a string or a
 * script element escaped, instead of being pasted into the script.
 *
 * @param mixed $label The column label.
 * @param mixed $value The column value; non-numeric values become 0.
 *
 * @return string The column literal followed by a trailing comma.
 */
function intropage_chart_column($label, $value): string {
	$flags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE;

	return json_encode([(string) $label, is_numeric($value) ? $value + 0 : 0], $flags) . ',';
}

/**
 * Renders one of this plugin's panel chart types (line, pie, or other
 * supported chart shape described by $dispdata) as embedded HTML/JS
 * (e.g. a C3/D3-based chart), sizing the chart according to the user's
 * configured panel line count. Called from nearly every panellib
 * data-update function to turn its gathered data into displayable
 * panel content.
 *
 * @param array $dispdata The chart data/config, keyed by chart type
 *                        (e.g. 'line', 'pie') with that type's
 *                        expected sub-structure (titles, labels, data
 *                        series).
 * @param int   $user_id  The id of the user the chart is being
 *                        rendered for, used to size the chart.
 *
 * @return string The rendered HTML/JS markup for the chart.
 */
function intropage_prepare_graph(array $dispdata, int $user_id): string {
	global $config;

	$lines = intropage_get_lines($user_id);

	if ($lines == 5) {
		$graph_height = 180;
	} elseif ($lines == 10) {
		$graph_height = 200;
	} else {
		$graph_height = 270;
	}

	$content = '';

	// line graph
	if (isset($dispdata['line'])) {
		$xid = 'x' . substr(md5($dispdata['line']['title1']), 0, 7);

		$columns   = [];
		$axes      = [];
		$axis      = [];
		$color_def = [];

		// Add the X Axis first
		$columns[] = array_merge(['x'], $dispdata['line']['label1']);

		// Add upto 5 Lines
		for ($i = 1; $i < 6; $i++) {
			if (isset($dispdata['line']["data$i"]) && cacti_sizeof($dispdata['line']["data$i"])) {
				$current_title = $dispdata['line']["title$i"];

				// set correct color for down/triggered, ...
				if (preg_match('/\b(DOWN|TRIG)\b/', strtoupper($dispdata['line']["title$i"]))) {
					$color_def[$dispdata['line']["title$i"]] = '#ff0000';
				} elseif (preg_match('/\b(RECO|BREA)\b/', strtoupper($dispdata['line']["title$i"]))) {
					$color_def[$dispdata['line']["title$i"]] = '#dddd00';
				} elseif (preg_match('/\b(UP|OK)\b/', strtoupper($dispdata['line']["title$i"]))) {
					$color_def[$dispdata['line']["title$i"]] = '#00ff00';
				} elseif (preg_match('/\b(DISA)\b/', strtoupper($dispdata['line']["title$i"]))) {
					$color_def[$dispdata['line']["title$i"]] = '#cccccc';
				}

				$columns[] = array_merge([$dispdata['line']["title$i"]], $dispdata['line']["data$i"]);

				if ($i == 2) {
					$axes[$current_title] = 'y2';
				} else {
					$axes[$current_title] = 'y';
				}
			}
		}

		if (cacti_sizeof($color_def)) {
			$colors = '';

			foreach ($color_def as $key => $value) {
				$colors .= $key . "':'" . $value . "',";
			}
		}

		$chart = [
			'bindto' => "#line_$xid",
			'size'   => [
				'height' => $graph_height
			],
			'point' => [
				'r' => 1.5
			],
			'zoom' => [
				'enabled' => 'true',
				'type'    => 'drag'
			],
			'data' => [
				'type'   => 'line',
				'x'      => 'x',
				'Format' => '%Y-%m-%d %H:%M:%S',
				'colors' => $color_def,
			]
		];

		// Setup the Axis
		$axis['x'] = [
			'type' => 'timeseries',
			'tick' => [
				'format'  => '%H:%M',
				'culling' => ['max' => 6],
			]
		];

		if (isset($dispdata['line']['unit1'])) {
			$axis['y'] = [
				'tick' => [
					'culling' => ['max' => 8]
				],
				'label' => [
					'text' => $dispdata['line']['unit1']['title'],
				],
				'show' => true
			];
		}

		if (isset($dispdata['line']['unit2'])) {
			$axis['y2'] = [
				'tick' => [
					'culling' => ['max' => 8]
				],
				'label' => [
					'text' => $dispdata['line']['unit2']['title'],
				],
				'show' => true,
			];
		}

		$chart['data']['columns'] = $columns;
		$chart['data']['axes']    = $axes;
		$chart['axis']            = $axis;

		$chart_data = json_encode($chart);
		$content .= '<div style="height: ' . $graph_height . 'px;" class="chart_wrapper center" id="line_' . $xid . '"></div>';
		$content .= '<script type="text/javascript" ###INTROPAGE_CSP_NONCE###>';
		$content .= 'panels.line_' . $xid . ' = bb.generate(' . $chart_data . ');';
		$content .= '</script>';
	} // line graph end

	// bar graph - up to 8 values
	if (isset($dispdata['bar'])) {
		$xid       = 'x' . substr(md5($dispdata['bar']['title1']), 0, 7);
		$columns   = [];
		$axes      = [];
		$axis      = [];
		$color_def = [];
		$group     = [];

		// Add the X Axis first
		$columns[] = array_merge(['x'], $dispdata['bar']['label1']);

		for ($i = 0; $i < 8; $i++) {
			if (isset($dispdata['bar']["data$i"]) && cacti_sizeof($dispdata['bar']["data$i"])) {
				$columns[] = array_merge([$dispdata['bar']["title$i"]], $dispdata['bar']["data$i"]);

				$axes[$dispdata['bar']["title$i"]] = 'y';
				array_push($group, $dispdata['bar']["title$i"]);
			}
		}

		$groups = [$group];

		$chart = [
			'bindto' => "#bar_$xid",
			'size'   => [
				'height' => $graph_height
			],
			'zoom' => [
				'enabled' => 'true',
				'type'    => 'drag'
			],
			'data' => [
				'type'   => 'bar',
				'x'      => 'x',
				'Format' => '%Y-%m-%d %H:%M:%S',
			],
			'bar' => [
				'width' => 7,
			]
		];
		// Setup the Axis
		$axis['x'] = [
			'type' => 'timeseries',
			'tick' => [
				'format'  => '%H:%M',
				'culling' => ['max' => 6],
			]
		];

		if (isset($dispdata['bar']['unit1'])) {
			$axis['y'] = [
				'tick' => [
					'culling' => ['max' => 8]
				],
				'label' => [
					'text' => $dispdata['bar']['unit1']['title'],
				],
				'show' => true
			];
		}

		$chart['data']['columns'] = $columns;
		$chart['data']['groups']  = $groups;

		$chart['data']['axes']    = $axes;
		$chart['axis']            = $axis;

		$chart_data = json_encode($chart);
		$content .= '<div style="height: ' . $graph_height . 'px;" class="chart_wrapper center" id="bar_' . $xid . '"></div>';
		$content .= '<script type="text/javascript" ###INTROPAGE_CSP_NONCE###>';
		$content .= 'panels.bar_' . $xid . ' = bb.generate(' . $chart_data . ');';
		$content .= '</script>';
	} // bar graph end

	if (isset($dispdata['pie'])) {
		$xid = 'x' . substr(md5($dispdata['pie']['title']), 0, 7);

		$content .= "<div class='chart_wrapper center' id=\"pie_$xid\"></div>";
		$content .= '<script type="text/javascript" ###INTROPAGE_CSP_NONCE###>';
		$content .= 'panels.pie_' . $xid . ' = bb.generate({';
		$content .= " bindto: \"#pie_$xid\",";

		$content .= ' size: {';
		$content .= "  height: $graph_height";
		$content .= ' },';

		$content .= ' data: {';
		$content .= '  columns: [';

		foreach ($dispdata['pie']['data'] as $key => $value) {
			$content .= intropage_chart_column($dispdata['pie']['label'][$key], $value);
		}

		$content .= '  ],';
		$content .= "  type: 'pie',";
		$content .= '  },';

		$content .= '  pie: {';
		$content .= '    label: {';
		$content .= '      format: function (value, ratio, id) {';
		$content .= '        return (value);';
		$content .= '      }';
		$content .= '    }';
		$content .= '  },';

		$content .= "legend: { position: 'right' },";

		$content .= '});';
		$content .= '</script>';
	}   // pie graph end

	if (isset($dispdata['treemap'])) {
		$xid = 'x' . substr(md5($dispdata['treemap']['title']), 0, 7);

		$content .= "<div class='chart_wrapper center' id=\"treemap_$xid\"></div>";
		$content .= '<script type="text/javascript" ###INTROPAGE_CSP_NONCE###>';
		$content .= 'panels.treemap_' . $xid . ' = bb.generate({';
		$content .= " bindto: \"#treemap_$xid\",";

		$content .= ' size: {';
		$content .= "  height: $graph_height";
		$content .= ' },';

		$content .= ' data: {';
		$content .= '  columns: [';

		foreach ($dispdata['treemap']['data'] as $key => $value) {
			$content .= intropage_chart_column($dispdata['treemap']['label'][$key], $value);
		}

		$content .= '  ],';
		$content .= "  type: 'treemap',";
		$content .= '  labels: {';
		$content .= "    colors: '#fff'";
		$content .= '  }';
		$content .= '  },';

		$content .= '  treemap: {';
		$content .= '    label: {';
		$content .= '      threshold: 0.03, show: true,';
		$content .= '    }';
		$content .= '  },';

		$content .= '});';
		$content .= '</script>';
	}   // treemap graph end

	return ($content);
}

/**
 * Efficiently reads the last N lines of a (potentially large) log file
 * by seeking and reading backwards in chunks, avoiding loading the
 * entire file into memory. Called from analyse_log()/analyse_log_detail()
 * to scan the Cacti log for recent error patterns.
 *
 * @param string $log_file  Path to the log file to read.
 * @param int    $nbr_lines The number of trailing lines to return.
 * @param bool   $adaptive  Whether to scale the internal read buffer
 *                          size based on $nbr_lines (more efficient for
 *                          small requests) instead of always using a
 *                          4096-byte buffer.
 *
 * @return array|false An array of the last $nbr_lines lines, or false
 *                     if the file doesn't exist/isn't readable.
 */
function tail_log(string $log_file, int $nbr_lines = 1000, bool $adaptive = true) {
	if (!(file_exists($log_file) && is_readable($log_file))) {
		return false;
	}

	$f_handle = @fopen($log_file, 'rb');

	if ($f_handle === false) {
		return false;
	}

	$stat = fstat($f_handle);

	if ($stat !== false && $stat['size'] === 0) {
		fclose($f_handle);

		return array();
	}

	if (!$adaptive) {
		$buffer = 4096;
	} else {
		$buffer = ($nbr_lines < 2 ? 64 : ($nbr_lines < 10 ? 512 : 4096));
	}

	fseek($f_handle, -1, SEEK_END);

	if (fread($f_handle, 1) != "\n") {
		$nbr_lines -= 1;
	}

	// Start reading
	$output = '';
	$chunk  = '';

	// While we would like more
	while (ftell($f_handle) > 0 && $nbr_lines >= 0) {
		// Figure out how far back we should jump
		$seek = min(ftell($f_handle), $buffer);
		// Do the jump (backwards, relative to where we are)
		fseek($f_handle, -$seek, SEEK_CUR);
		// Read a chunk and prepend it to our output
		$output = ($chunk = fread($f_handle, $seek)) . $output;
		// Jump back to where we started reading
		fseek($f_handle, -mb_strlen((string) $chunk, '8bit'), SEEK_CUR);
		// Decrease our line counter
		$nbr_lines -= substr_count((string) $chunk, "\n");
	}

	// While we have too many lines (Because of buffer size we might have read too many)
	while ($nbr_lines++ < 0) {
		// Find first newline and remove all text before that
		$output = substr($output, strpos($output, "\n") + 1);
	}

	// A final newline terminates the last record; it is not an extra log row.
	if (substr($output, -1) === "\n") {
		$output = substr($output, 0, -1);
	}

	// Close file
	fclose($f_handle);

	return explode("\n", $output);
}

/**
 * Formats a byte count as a human-readable size string with the
 * appropriate binary unit suffix (B/kB/MB/GB/etc). Called when
 * rendering file/database sizes in panel displays.
 *
 * @param int|string $bytes    The size in bytes to format.
 * @param int        $decimals The number of decimal places to include.
 *
 * @return string The formatted size string with unit suffix.
 */
function human_filesize($bytes, int $decimals = 2): string {
	$size   = ['B', 'kB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'];
	$factor = (int) floor((strlen((string) $bytes) - 1) / 3);

	return sprintf("%.{$decimals}f", (float) $bytes / pow(1024, $factor)) . @$size[$factor];
}

/**
 * Maps a panel's width and height to the grid span class that sizes its
 * card: panel_<rows>_<columns>, where columns is 1 for a quarter panel,
 * 2 for any other fixed width, and "full" for a panel that spans the whole
 * row whatever the dashboard's column count.
 *
 * @param string $width  The panel width ('quarter-panel', 'half-panel' or
 *                       'full-panel').
 * @param string $height The panel height ('normal', 'double' or 'triple').
 *
 * @return string The grid span class.
 */
function intropage_panel_grid_class(string $width, string $height): string {
	$rows = ['normal' => 1, 'double' => 2, 'triple' => 3][$height] ?? 1;

	if ($width == 'quarter-panel') {
		$columns = '1';
	} elseif ($width == 'full-panel') {
		$columns = 'full';
	} else {
		$columns = '2';
	}

	return 'panel_' . $rows . '_' . $columns;
}

/**
 * Prints an empty placeholder &lt;li&gt; grid item for a panel, sized
 * according to its width/height class, which the dashboard's client-
 * side JS then populates via an async reload call. Called while
 * rendering the dashboard's panel grid for each panel a user has
 * enabled.
 *
 * @param int $panel_id     The panel's plugin_intropage_panel_data row
 *                          id.
 * @param int $dashboard_id The dashboard this panel item belongs to.
 *
 * @return void
 *
 * @global array $config Reserved/declared for parity with other
 *                       functions in this file; not used directly
 *                       here.
 */
function intropage_create_panel(int $panel_id, int $dashboard_id): void {
	global $config;

	$panels = initialize_panel_library();

	$act_param = db_fetch_row_prepared('SELECT panel_id
		FROM plugin_intropage_panel_data
		WHERE id = ?',
		[$panel_id]);

	if (!is_array($act_param)) {
		$act_param = ['panel_id' => '', 'height' => 'normal'];
	}

	$panel_type = $act_param['panel_id'];

	if ($panel_type == 'favourite_graph') {
		$width  = 'quarter-panel';
		$height = 'normal';
	} else {
		$width = $panels[$panel_type]['width'];
		// this dashboard's height, not the panel definition's
		$height = intropage_placement_height($panel_id, $_SESSION['sess_user_id'], $dashboard_id);
	}

	// the width the user gave the panel on this dashboard by its edge
	$width = intropage_placement_width($panel_id, $_SESSION['sess_user_id'], $dashboard_id, (string) $width);
	if ($panel_type == 'favourite_graph' && $width == 'full-panel') {
		$width = 'half-panel';
	}

	$class = intropage_panel_grid_class($width, $height);

	$filter = intropage_panel_filter_state((string) $panel_type, (int) ($_SESSION['sess_user_id'] ?? 0), $dashboard_id);
	$attrs  = cacti_sizeof($filter['names']) ? ' data-filters="' . html_escape(implode(',', $filter['names'])) . '"' : '';

	if ($panel_type == 'favourite_graph') {
		$attrs .= ' data-favourite-graph="1"';
	}

	print '<li id="panel_' . $panel_id . '" class="' . $class . ' grid_item"' . $attrs . '>';
	print '<div class="panel_wrapper">';

	// The stored result of a filtered panel is unfiltered, so the wrapper stays
	// empty with a spinner until the reload renders it for the filters.
	if ($filter['active']) {
		print '<div class="intropage_filter_loading" title="' . html_escape($filter['title']) . '"><i class="fa fa-spinner fa-spin"></i></div>';
	}

	print '</div>'; // end of wrapper
	print '</li>';
}

/**
 * Lists the panels the session user can add to a dashboard: every defined
 * panel not already on it (except the Admin alert), labelled with its source
 * ("Core - ", "<Plugin> - ") and ordered by that label. Each entry carries the
 * value the add request posts (the user's or the shared panel data row id
 * when one exists, else the panel id), whether the user may see the panel
 * and whether the panel is enabled. Used by the Panels menu and the panel
 * palette.
 *
 * @param int $dashboard_id The dashboard to list addable panels for.
 *
 * @return array List of ['panel_id', 'name' (not escaped), 'value',
 *               'allowed', 'enabled'].
 */
function intropage_addable_panels(int $dashboard_id): array {
	$add_panels = db_fetch_assoc_prepared('SELECT DISTINCT pd.panel_id, pd.name
		FROM plugin_intropage_panel_definition AS pd
		LEFT JOIN plugin_intropage_panel_data AS ppd
		ON pd.panel_id = ppd.panel_id
		WHERE pd.panel_id NOT IN (
			SELECT pda.panel_id
			FROM plugin_intropage_panel_data AS pda
			INNER JOIN plugin_intropage_panel_dashboard AS pd
			ON pda.id = pd.panel_id
			WHERE pd.user_id IN (0, ?)
			AND pd.dashboard_id = ?
		)',
		[$_SESSION['sess_user_id'], $dashboard_id]) ?: [];

	// Prefix each label with the panel's source, matching the Panel Library
	// list, and order by the prefixed label so the list stays grouped by
	// source even though the label no longer matches the database name.
	foreach ($add_panels as &$panel) {
		$panel['name'] = intropage_prefix_panel_name($panel['panel_id'], (string) $panel['name']);
	}

	unset($panel);

	usort($add_panels, function ($a, $b) {
		return strnatcasecmp(html_escape($a['name']), html_escape($b['name']));
	});

	$addable = [];

	foreach ($add_panels as $panel) {
		if ($panel['panel_id'] == 'admin_alert') {
			continue;
		}

		$uniqid = db_fetch_cell_prepared('SELECT id
			FROM plugin_intropage_panel_data
			WHERE user_id IN (0, ?)
			AND panel_id = ?',
			[$_SESSION['sess_user_id'], $panel['panel_id']]);

		$addable[] = [
			'panel_id' => $panel['panel_id'],
			'name'     => $panel['name'],
			'value'    => ($uniqid > 0) ? $uniqid : $panel['panel_id'],
			'uniqid'   => $uniqid,
			'allowed'  => is_panel_allowed($panel['panel_id']),
			'enabled'  => is_panel_enabled($panel['panel_id']),
		];
	}

	return $addable;
}

/**
 * Renders the 'add panel' dropdown for a dashboard, listing panels not
 * already present on it, disabling entries the user isn't permitted to
 * view and omitting ones whose required plugin isn't enabled. Called
 * while rendering the dashboard toolbar.
 *
 * @param int $dashboard_id The dashboard to list addable panels for.
 *
 * @return void
 */
function intropage_addpanel_select(int $dashboard_id): void {
	// display always, even if it is empty
	print "<select id='intropage_addpanel'>";
	print '<option value="0">' . __('Panels ...', 'intropage') . '</option>';

	foreach (intropage_addable_panels($dashboard_id) as $panel) {
		$name = html_escape($panel['name']);

		if (!$panel['allowed']) {
			print "<option value='addpanel_" . $panel['uniqid'] . "' disabled='disabled'>" . __('%s (no permission)', $name, 'intropage') . '</option>';
		} elseif ($panel['enabled']) {
			print "<option value='" . html_escape((string) $panel['value']) . "'>" . $name . '</option>';
		}
	}

	print '</select>';
	print '&nbsp; &nbsp;';
}

/**
 * Builds the panel palette of a dashboard: a side drawer listing the panels
 * the user may add (allowed and enabled, not yet on the dashboard), grouped
 * by panel category and searchable. Each panel is a button that adds it on
 * click or Enter and that can be dragged onto the dashboard. Returned on its
 * own by intropage_action=palette so the dashboard can refresh it after a
 * panel is added or removed.
 *
 * @param int $dashboard_id The dashboard to list addable panels for.
 *
 * @return string The <aside id='intropage_palette'> markup.
 *
 * @global array $registry The panel categories, filled by
 *                         initialize_panel_library().
 */
function intropage_panel_palette(int $dashboard_id): string {
	global $registry;

	$library = initialize_panel_library();
	$groups  = [];

	foreach (intropage_addable_panels($dashboard_id) as $panel) {
		if (!$panel['allowed'] || !$panel['enabled']) {
			continue;
		}

		$class = (string) ($library[$panel['panel_id']]['class'] ?? '');
		$label = (string) ($registry[$class]['name'] ?? ($class !== '' ? $class : __('Other Panels', 'intropage')));

		$groups[$label][] = $panel + ['description' => (string) ($library[$panel['panel_id']]['description'] ?? '')];
	}

	uksort($groups, 'strnatcasecmp');

	$html = "<aside id='intropage_palette' class='intropage_palette' aria-labelledby='intropage_palette_title' hidden='hidden'>" .
		"<div class='intropage_palette_head'>" .
		"<h2 id='intropage_palette_title'>" . __esc('Add Panels', 'intropage') . '</h2>' .
		"<button type='button' class='intropage_palette_close' title='" . __esc('Close', 'intropage') . "' aria-label='" . __esc('Close', 'intropage') . "'><i class='fa fa-times'></i></button>" .
		'</div>' .
		"<input type='search' id='intropage_palette_search' class='intropage_palette_search' placeholder='" . __esc('Search panels', 'intropage') . "' aria-label='" . __esc('Search panels', 'intropage') . "'>" .
		"<p class='intropage_palette_hint'>" . __esc('Click a panel or press Enter to add it, or drag it onto the dashboard.', 'intropage') . '</p>' .
		"<div class='intropage_palette_groups'>";

	foreach ($groups as $label => $panels) {
		$html .= "<section class='intropage_palette_group'><h3>" . html_escape($label) . '</h3>';

		foreach ($panels as $panel) {
			$html .= "<button type='button' class='intropage_palette_item' draggable='true'" .
				" data-panel='" . html_escape((string) $panel['value']) . "'" .
				" data-search='" . html_escape(mb_strtolower($panel['name'] . ' ' . $panel['description'] . ' ' . $label)) . "'>" .
				"<span class='intropage_palette_name'>" . html_escape($panel['name']) . '</span>' .
				($panel['description'] !== '' ? "<span class='intropage_palette_desc'>" . html_escape($panel['description']) . '</span>' : '') .
				'</button>';
		}

		$html .= '</section>';
	}

	$html .= '</div>' .
		"<p class='intropage_palette_empty'" . (cacti_sizeof($groups) ? " hidden='hidden'" : '') . '>' . __esc('No panels to add', 'intropage') . '</p>' .
		'</aside>';

	return $html;
}

/**
 * Builds the toolbar button that opens the panel palette.
 *
 * @return string The button markup.
 */
function intropage_panel_palette_button(): string {
	return "<a href='#' class='pic' id='intropage_palette_open' role='button' aria-controls='intropage_palette' aria-expanded='false'" .
		" title='" . __esc('Add panels from the Panel Library', 'intropage') . "'><i class='intro_glyph fa fa-th-large'></i></a>&nbsp; &nbsp;";
}

/**
 * Turns DNS records into the addresses they carry.
 *
 * @param array $records Records as returned by dns_get_record(); AAAA
 *                       records carry 'ipv6', A records carry 'ip'.
 *
 * @return string[] The valid addresses, in the order of the records.
 */
function intropage_ntp_record_addresses(array $records): array {
	$addresses = [];

	foreach ($records as $record) {
		$address = $record['ipv6'] ?? $record['ip'] ?? '';

		if (filter_var($address, FILTER_VALIDATE_IP) !== false) {
			$addresses[] = $address;
		}
	}

	return $addresses;
}

/**
 * Resolves a host name to its IPv6 and IPv4 addresses, IPv6 first. The
 * system resolver is asked as well, so names that only exist in the hosts
 * file keep working.
 *
 * @param string $host The host name.
 *
 * @return string[] The addresses, empty when the name does not resolve.
 */
function intropage_ntp_lookup(string $host): array {
	$aaaa  = @dns_get_record($host, DNS_AAAA);
	$a     = @dns_get_record($host, DNS_A);
	$local = gethostbyname($host);

	return array_values(array_unique(array_merge(
		intropage_ntp_record_addresses(is_array($aaaa) ? $aaaa : []),
		intropage_ntp_record_addresses(is_array($a) ? $a : []),
		filter_var($local, FILTER_VALIDATE_IP) !== false ? [$local] : []
	)));
}

/**
 * Picks the addresses to ask for the time. An IP address, with or without
 * the brackets IPv6 literals are written with, is used as it is. A name
 * gives its first IPv6 and its first IPv4 address, in that order, so a
 * server that is only reachable over one family costs one timeout.
 *
 * @param string        $host   The NTP server setting.
 * @param callable|null $lookup Resolver taking a name and returning
 *                              addresses; defaults to intropage_ntp_lookup().
 *
 * @return string[] The addresses to try, empty when the name does not resolve.
 */
function intropage_ntp_addresses(string $host, ?callable $lookup = null): array {
	$host = trim($host, " \t[]");

	if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
		return [$host];
	}

	$lookup ??= 'intropage_ntp_lookup';

	$found = array_values($lookup($host));
	$ipv6  = array_values(array_filter($found, static fn ($address) => strpos($address, ':') !== false));
	$ipv4  = array_values(array_diff($found, $ipv6));

	return array_merge(array_slice($ipv6, 0, 1), array_slice($ipv4, 0, 1));
}

/**
 * Asks one address for the time with an NTP request over UDP.
 *
 * @param string $address IPv4 or IPv6 address, without brackets.
 * @param int    $port    UDP port of the server.
 * @param int    $timeout Seconds to wait for the answer.
 *
 * @return int|string The remote Unix timestamp, or an 'error: ...' string.
 */
function intropage_ntp_query(string $address, int $port = 123, int $timeout = 5) {
	$target = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? '[' . $address . ']' : $address;

	// only an address is opened: a name here would be resolved by the socket call, without the IPv6 first order
	$errstr = 'not an IP address';
	$sock   = filter_var($address, FILTER_VALIDATE_IP) === false ? false : @stream_socket_client('udp://' . $target . ':' . $port, $errno, $errstr, $timeout);

	if ($sock === false) {
		return 'error: connect to ' . $address . ' failed: ' . $errstr;
	}

	stream_set_timeout($sock, $timeout);

	// the client request: version 3, mode 3, the other 47 bytes are zero
	fwrite($sock, "\x1b" . str_repeat("\x00", 47));

	$recv = fread($sock, 48);
	$meta = stream_get_meta_data($sock);

	fclose($sock);

	if ($meta['timed_out']) {
		return 'error: no answer from ' . $address . ' within ' . $timeout . ' seconds';
	}

	if (!is_string($recv) || strlen($recv) < 48) {
		return 'error: short answer from ' . $address;
	}

	$data = unpack('N12', $recv);

	// the transmit timestamp is the ninth 32 bit word; NTP counts seconds from 1900, Unix time from 1970
	return (int) ($data[9] - 2208988800);
}

/**
 * Queries an NTP server and returns the server's Unix timestamp, used to
 * detect local clock drift. The server may be an IPv4 or IPv6 address, the
 * latter also in brackets, or a name. Called from ntp_dns()
 * (panellib/misc.php) for the 'NTP/DNS Status' panel.
 *
 * @param string        $host    The NTP server setting.
 * @param int           $port    UDP port of the server.
 * @param int           $timeout Seconds to wait for each address.
 * @param callable|null $lookup  Name resolver, see intropage_ntp_addresses().
 *
 * @return int|string The remote Unix timestamp, or an 'error: ...' string
 *                    describing the last failure.
 */
function ntp_time(string $host, int $port = 123, int $timeout = 5, ?callable $lookup = null) {
	$addresses = intropage_ntp_addresses($host, $lookup);

	if ($addresses === []) {
		return 'error: unable to resolve ' . trim($host);
	}

	$result = '';

	foreach ($addresses as $address) {
		$result = intropage_ntp_query($address, $port, $timeout);

		if (is_int($result)) {
			return $result;
		}
	}

	return $result;
}

/**
 * Graph_buttons/graph_buttons_thumbnails hook: adds an 'Add to
 * Favorites/Intropage' button to Cacti's graph view toolbar, letting
 * the user pin the current graph as a favorite-graph panel on their
 * dashboard. Called by Cacti's graph rendering via the
 * 'graph_buttons'/'graph_buttons_thumbnails' hooks.
 *
 * @param array $data The graph button context data supplied by Cacti
 *                    (e.g. the current graph's local_graph_id).
 *
 * @return void
 *
 * @global array $config       Cacti global configuration array; used
 *                             to build URLs.
 * @global mixed $callbackPage Reserved/declared for use by included
 *                             code; not set directly here.
 * @global mixed $redirectPage Populated here with the page to redirect
 *                             to based on the user's login options.
 */
function intropage_graph_button($data): void {
	global $config, $callbackPage, $redirectPage;

	static $script_printed = false;

	$login_opts = get_login_opts();

	if ($login_opts == 4) {
		$redirectPage = $config['url_path'] . 'plugins/intropage/intropage.php';
	} else {
		$redirectPage = 'index.php';
	}

	if (is_panel_allowed('favourite_graph')) {
		$local_graph_id = $data[1]['local_graph_id'];

		$_SESSION['sess_current_timespan'] ??= read_user_setting('default_timespan');

		if ($_SESSION['sess_current_timespan'] == 0) { // zoom or custom timespan
			$fav = '<i class="fa fa-eye-slash" title="' . __esc('Cannot add to Dashboard. Custom timespan.', 'intropage') . '"></i>';
		} else {
			$present = db_fetch_cell_prepared('SELECT COUNT(*)
				FROM plugin_intropage_panel_data
				WHERE user_id = ?
				AND fav_graph_id = ?
				AND fav_graph_timespan = ?',
				[$_SESSION['sess_user_id'], $local_graph_id, $_SESSION['sess_current_timespan']]);

			if ($present) {
				$fav = '<i class="fa fa-eye-slash" title="' . __esc('Remove from Dashboard', 'intropage') . '"></i>';
			} else {
				$fav = '<i class="fa fa-eye" title="' . __esc('Add to Dashboard', 'intropage') . '"></i>';
			}
		}

		print '<a class="iconLink intropage_favgraph" href="#" data-action="' . html_escape($redirectPage) . '" data-graph="' . (int) $local_graph_id . '">' . $fav . '</a><br/>';

		if (!$script_printed) {
			$script_printed = true;

			print intropage_favgraph_script();
		}
	}
}

/**
 * Builds the script that turns a favorite-graph button click into a POST to
 * the dashboard page. The button is rendered on Cacti's graph pages, outside
 * the dashboard's own JavaScript, and a state change has to carry the CSRF
 * token.
 *
 * @return string The script element, bound once per page.
 */
function intropage_favgraph_script(): string {
	$nonce = function_exists('plugin_intropage_csp_nonce') ? plugin_intropage_csp_nonce() : '';

	return '<script type="text/javascript" ' . $nonce . '>' .
		'$(document).off("click.intropageFav").on("click.intropageFav", "a.intropage_favgraph", function(event) {' .
		'event.preventDefault();' .
		'var link = $(this);' .
		'var form = $("<form method=\"post\"></form>").attr("action", link.attr("data-action"));' .
		'var fields = { intropage_action: "favgraph", graph_id: link.attr("data-graph"), __csrf_magic: csrfMagicToken };' .
		'$.each(fields, function(name, value) { $("<input type=\"hidden\"/>").attr("name", name).val(value).appendTo(form); });' .
		'form.appendTo("body");' .
		'form.get(0).submit();' .
		'});' .
		'</script>';
}

/**
 * Resolves (and caches in the session) the current user's effective
 * login-options value, handling explicit 'loginopt_console'/
 * 'loginopt_tab'/'loginopt_graph' action requests as session overrides,
 * otherwise reading the user's stored login_opts from the database.
 * Called from intropage_login_options_navigate(), include/tab.php, and
 * display_information() to decide navigation/rendering behavior.
 *
 * @param bool $refresh Whether to force re-reading the value from the
 *                      database even if already cached in the session.
 *
 * @return int The resolved login_opts value.
 */
function get_login_opts(bool $refresh = false): int {
	$requested = '';

	if (isset_request_var('intropage_action') && intropage_is_post_request()) {
		$requested = get_nfilter_request_var('intropage_action');
	}

	if ($requested == 'loginopt_console') {
		$_SESSION['intropage_login_opts'] = 1;
	} elseif ($requested == 'loginopt_tab') {
		$_SESSION['intropage_login_opts'] = 4;
	} elseif ($requested == 'loginopt_graph') {
		$_SESSION['intropage_login_opts'] = 2;
	} elseif (empty($_SESSION['intropage_login_opts']) || $refresh) {
		$login_opts = db_fetch_cell_prepared('SELECT login_opts
			FROM user_auth
			WHERE id = ?',
			[$_SESSION['sess_user_id']]);

		$_SESSION['intropage_login_opts'] = $login_opts;
	}

	return $_SESSION['intropage_login_opts'];
}

/**
 * AJAX/form endpoint rendering the panel configuration dialog: lets the
 * user rename their dashboards and override each panel's (and, for
 * admins, each system panel's and trend collector's) refresh interval
 * away from its default. Called from process_page_request_variables()
 * when action=configure.
 *
 * @return void
 *
 * @global array $config              Reserved/declared for parity with
 *                                    other functions in this file; not
 *                                    used directly here.
 * @global mixed $callbackPage        Reserved/declared for use by
 *                                    included code; not set directly
 *                                    here.
 * @global mixed $redirectPage        The form's target action URL,
 *                                    expected to already be set by the
 *                                    caller.
 * @global array $trend_timespans     Reserved/declared for parity with
 *                                    other functions in this file; not
 *                                    used directly here.
 * @global array $intropage_intervals The refresh-interval option list
 *                                    used to populate each panel's
 *                                    interval dropdown.
 */
function intropage_configure_panel(): void {
	global $config, $callbackPage, $redirectPage, $trend_timespans, $intropage_intervals;

	$dashboards = array_rekey(
		db_fetch_assoc_prepared('SELECT dashboard_id, name
			FROM plugin_intropage_dashboard
			WHERE user_id = ?
			ORDER BY dashboard_id',
			[$_SESSION['sess_user_id']]),
		'dashboard_id', 'name'
	);

	print '<div>';

	form_start($redirectPage, 'intropage_settings_form');

	html_start_box(__('Dashboard Names', 'intropage'), '100%', false, 3, 'center', '');

	$class = 'odd';

	foreach ($dashboards as $f => $name) {
		$class = ($class == 'odd' ? 'even' : 'odd');

		print '<div id="row_name_' . $f . '" class="formRow ' . $class . '">
			<div class="formColumnLeft">
				<div class="formFieldName">' . __('Dashboard %s', $f, 'intropage') . '</div>
			</div>
			<div class="formColumnRight">
				<div class="formData">';

		print '<input type="text" class="ui-state-default ui-corner-all" name="name_' . $f . '" value="' . html_escape($name) . '">';

		print '</div></div>';
	}

	html_end_box();

	$panels = db_fetch_assoc_prepared('SELECT pda.panel_id, pda.id,
		pd.name, pd.level, pd.description,
		refresh_interval, refresh AS default_refresh, pda.user_id AS user_id
		FROM plugin_intropage_panel_data AS pda
		INNER JOIN plugin_intropage_panel_definition AS pd
		ON pd.panel_id = pda.panel_id
		WHERE pda.user_id = ?
		AND pda.fav_graph_id IS NULL
		ORDER BY level, name',
		[$_SESSION['sess_user_id']]);

	if (cacti_sizeof($panels)) {
		html_start_box(__('User Level Panel Update Frequencies', 'intropage'), '100%', false, 3, 'center', '');

		$class = 'odd';

		foreach ($panels as $panel) {
			$class = ($class == 'odd' ? 'even' : 'odd');

			// Don't show admin pages to normal users
			if ($panel['level'] == 0 && !api_user_realm_auth('intropage_admin.php')) {
				continue;
			}

			print '<div id="row_crefresh_' . $panel['id'] . '" class="formRow ' . $class . '">
				<div class="formColumnLeft">
					' . intropage_panel_setting_label($panel) . '
				</div>
				<div class="formColumnRight">
					<div class="formData">';

			form_dropdown(
				'crefresh_' . $panel['id'],
				$intropage_intervals, '', '',
				$panel['refresh_interval'],
				__('Default', 'intropage'),
				$panel['default_refresh']
			);

			print '</div></div>';
		}

		html_end_box();
	}

	if (api_plugin_user_realm_auth('intropage_admin.php')) {
		$panels = db_fetch_assoc_prepared('SELECT DISTINCTROW pda.panel_id, pda.id,
			pd.name, pd.level, pd.description,
			refresh_interval, refresh AS default_refresh, pda.user_id AS user_id
			FROM plugin_intropage_panel_data AS pda
			INNER JOIN plugin_intropage_panel_definition AS pd
			ON pd.panel_id = pda.panel_id
			WHERE pda.user_id = 0
			AND pd.level = 0
			AND pda.fav_graph_id IS NULL
			ORDER BY level, name');

		if (cacti_sizeof($panels)) {
			html_start_box(__('System Panel Update Frequencies (All Authorized Users)', 'intropage'), '100%', false, 3, 'center', '');

			$class = 'odd';

			foreach ($panels as $panel) {
				$class = ($class == 'odd' ? 'even' : 'odd');

				// Don't show admin pages to normal users
				if ($panel['level'] == 0 && !api_user_realm_auth('intropage_admin.php')) {
					continue;
				}

				print '<div id="row_crefresh_' . $panel['id'] . '" class="formRow ' . $class . '">
					<div class="formColumnLeft">
						' . intropage_panel_setting_label($panel) . '
					</div>
					<div class="formColumnRight">
						<div class="formData">';

				form_dropdown(
					'crefresh_' . $panel['id'],
					$intropage_intervals, '', '',
					$panel['refresh_interval'],
					__('Default', 'intropage'),
					$panel['default_refresh']
				);

				print '</div></div>';
			}

			html_end_box();
		}

		$panels = db_fetch_assoc_prepared('SELECT DISTINCTROW pda.panel_id, pda.id,
			pd.name, pd.level, pd.description,
			trend_interval, refresh AS default_refresh, pda.user_id AS user_id
			FROM plugin_intropage_panel_data AS pda
			INNER JOIN plugin_intropage_panel_definition AS pd
			ON pd.panel_id = pda.panel_id
			WHERE pda.user_id = ?
			AND pda.fav_graph_id IS NULL
			AND pd.trends_func != ""
			ORDER BY level, name',
			[$_SESSION['sess_user_id']]);

		if (cacti_sizeof($panels)) {
			html_start_box(__('Trend Update Frequencies', 'intropage'), '100%', false, 3, 'center', '');

			$class = 'odd';

			foreach ($panels as $panel) {
				$class = ($class == 'odd' ? 'even' : 'odd');

				print '<div id="row_crefresh_' . $panel['id'] . '" class="formRow ' . $class . '">
					<div class="formColumnLeft">
						' . intropage_panel_setting_label($panel) . '
					</div>
					<div class="formColumnRight">
						<div class="formData">';

				form_dropdown(
					'trefresh_' . $panel['id'],
					$intropage_intervals, '', '',
					$panel['trend_interval'],
					__('Default', 'intropage'),
					$panel['default_refresh']
				);

				print '</div></div>';
			}

			html_end_box();
		}
	}

	// The settings dialog (js/intropage.js) supplies the Save and Cancel buttons
	// and submits the form itself, so leave out core's AJAX submit handling.
	form_hidden_box('save_settings', 1, '');
	form_hidden_box('action', 'save', '');

	form_end(false);

	print '</div>';
}

/**
 * Formats a numeric value (bytes or otherwise) as a human-readable
 * string with a metric (decimal, factor 1000) or binary (factor 1024)
 * unit suffix, supporting both large (K/M/G/T/P) and small
 * (m/µ/n/p) magnitudes. Called throughout panel rendering wherever a
 * general numeric metric needs unit-scaled display.
 *
 * @param float $bytes     The value to format.
 * @param bool  $decimal   Whether to scale by powers of 1000 (true) or
 *                         1024 (false).
 * @param int   $precision The number of decimal places to round the
 *                         displayed value to.
 *
 * @return string|int The formatted value with its unit suffix, or the
 *                    integer 0 if $bytes is 0.
 */
function human_readable(float $bytes, bool $decimal = true, int $precision = 2) {
	if ($decimal) {
		$factor = 1000;
	} else {
		$factor = 1024;
	}

	if ($bytes == 0) {
		return 0;
	}

	if ($bytes < 1) {
		$sizes = [0 => '', -1 => 'm', -2 => 'µ', - 3 => 'n', -4 => 'p'];
	} else {
		$sizes = [0 => '', 1 => 'K', 2 => 'M', 3 => 'G', 4 => 'T', 5=> 'P'];
	}

	$i = (int) floor(log(abs($bytes)) / log($factor));
	$d = pow($factor, $i);

	if (!array_key_exists($i, $sizes)) {
		if (function_exists('cacti_log')) {
			cacti_log('INTROPAGE WARNING: Bytes = [' . $bytes . '], Factor = [' . $factor . '], i = [' . $i . '] d = [' . $d . ']');
			cacti_debug_backtrace('intropage-hr');
		} else {
			print 'INTROPAGE WARNING: Bytes = [' . $bytes . '], Factor = [' . $factor . '], i = [' . $i . '] d = [' . $d . ']';
		}
		$size = '<unknown>';
		$i    = 1;
	} else {
		$size = $sizes[$i];
	}

	return round(empty($d) ? 0 : ($bytes / pow($factor, $i)), $precision) . ' ' . $size;
}

/**
 * Computes the number of table rows a panel should display, scaling
 * the user's configured base line count by the panel's height class
 * (normal/double/triple). Called from list-rendering panel update
 * functions to determine their SQL LIMIT.
 *
 * @param string $height  The panel's height class ('normal', 'double',
 *                        or 'triple').
 * @param int    $user_id The user id to resolve the base line count
 *                        for.
 *
 * @return int The number of rows to display.
 */
function get_panel_lines_count(string $height, int $user_id): int {
	$lines = intropage_get_lines($user_id);

	if (!is_numeric($lines)) {
		$lines = 5;
	} elseif ($height == 'double') {
		$lines *= 2;
	} elseif ($height == 'triple') {
		$lines *= 3;
	}

	return $lines;
}

/**
 * Reads a user's configured base panel line count (falling back to the
 * system default, then to 5 if unset/invalid). Called from
 * get_panel_lines_count() and intropage_favourite_graph() to determine
 * how many rows/what size to render.
 *
 * @param int $user_id The user id to resolve the setting for.
 *
 * @return int The resolved line count (at least 1, defaulting to 5).
 */
function intropage_get_lines(int $user_id): int {
	$lines = read_user_setting('intropage_number_of_lines', read_config_option('intropage_number_of_lines'), false, $user_id);

	if (!is_numeric($lines) || $lines <= 0) {
		$lines = 5;
	}

	return (int) $lines;
}

/**
 * Reads a user's Important Period setting, the window in seconds within
 * which panel events are highlighted. The poller has no declared-default
 * fallback for read_config_option(), so an unsaved or invalid value falls
 * back to the declared default of one hour. 'Disabled' (-1) returns the
 * current Unix time, a window that reaches back to the epoch.
 *
 * @param int $user_id The user id to resolve the setting for.
 *
 * @return int The important period in seconds, always positive.
 */
function intropage_get_important_period(int $user_id): int {
	$period = read_user_setting('intropage_important_period', read_config_option('intropage_important_period'), false, $user_id);

	if (!is_numeric($period)) {
		return 3600;
	}

	$period = (int) $period;

	if ($period == -1) {
		return time();
	}

	return $period > 0 ? $period : 3600;
}

/**
 * Checks whether a user holds the realm that a plugin page file belongs to,
 * looked up for that user rather than from the session. The poller renders
 * the panels of every user in one process, and core caches realm answers in
 * the session without the user id, so api_plugin_user_realm_auth() there
 * answers for whichever user was checked first. On cores that provide
 * api_plugin_realm_is_disabled() a realm of a disabled plugin is refused, as
 * api_plugin_user_realm_auth() does there.
 *
 * @param string $file    The plugin page, for example 'thold_graph.php'.
 * @param int    $user_id The user to check.
 *
 * @return bool True when the user holds the page's realm.
 *
 * @global array $user_auth_realm_filenames Core's map of page => realm id.
 */
function intropage_user_realm_auth(string $file, int $user_id): bool {
	global $user_auth_realm_filenames;

	$realm_id = (int) ($user_auth_realm_filenames[basename($file)] ?? 0);

	if ($realm_id <= 0 || $user_id <= 0
		|| (function_exists('api_plugin_realm_is_disabled') && api_plugin_realm_is_disabled($realm_id))) {
		return false;
	}

	return (bool) is_realm_allowed($realm_id, $user_id);
}
