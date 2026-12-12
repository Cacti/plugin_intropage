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
 * Loads the Thold plugin's function library. Thold relocated its helpers
 * from the legacy plugins/thold/thold_functions.php to
 * plugins/thold/includes/functions.php, so prefer the new path and fall
 * back to the old one for older Thold installs.
 *
 * @return bool True when a Thold function library was found and loaded.
 *
 * @global array $config Cacti global configuration array; used to resolve
 *                        the plugin base path.
 */
function intropage_load_thold_functions(): bool {
	global $config;

	$candidates = [
		$config['base_path'] . '/plugins/thold/includes/functions.php',
		$config['base_path'] . '/plugins/thold/thold_functions.php',
	];

	foreach ($candidates as $file) {
		if (file_exists($file)) {
			include_once($file);

			return true;
		}
	}

	return false;
}

/**
 * Registers the 'thold' panel category and its 'Last Threshold Events'
 * and 'Threshold' (trend graph) panels with the panel library. Called
 * from initialize_panel_library() while building the full set of
 * available dashboard panels.
 *
 * @return array The panel definitions provided by this file, keyed by
 *               panel id.
 *
 * @global array $registry Populated here with this file's 'thold'
 *                         category metadata.
 */
function register_thold(): array {
	global $registry;

	$registry['thold'] = [
		'name'        => __('Threshold Panels', 'intropage'),
		'description' => __('Panels that provide information about Cacti Thresholding Plugin.', 'intropage')
	];

	$panels = [
		'thold_event' => [
			'name'         => __('Last Threshold Events', 'intropage'),
			'description'  => __('Threshold Plugin Latest Events', 'intropage'),
			'class'        => 'thold',
			'level'        => PANEL_USER,
			'refresh'      => 300,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'half-panel',
			'height'       => 'normal',
			'height_fixed' => false,
			'priority'     => 77,
			'alarm'        => 'green',
			'requires'     => 'thold',
			'update_func'  => 'thold_event',
			'details_func' => 'thold_event_detail',
			'trends_func'  => false
		],
		'graph_thold' => [
			'name'         => __('Threshold', 'intropage'),
			'description'  => __('Threshold Plugin Graph (all, triggered, ...)', 'intropage'),
			'class'        => 'thold',
			'level'        => PANEL_USER,
			'refresh'      => 300,
			'trefresh'     => read_config_option('poller_interval'),
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 18,
			'alarm'        => 'green',
			'requires'     => 'thold',
			'update_func'  => 'graph_thold',
			'details_func' => 'graph_thold_detail',
			'trends_func'  => 'thold_collect'
		],
	];

	return $panels;
}

// ------------------------------------ thold event -----------------------------------------------------
/**
 * Data-update function for the 'thold_event' panel: lists the most
 * recent Threshold plugin trigger/clear events, or reports that the
 * Thold plugin isn't installed. Called from
 * intropage_gather_stats()/get_panel() via the panel definition's
 * 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to determine the row limit and save
 *                       the result.
 *
 * @return void
 */
function thold_event($panel, $user_id): void {
	global $config;

	$lines = get_panel_lines_count($panel['height'], $user_id);

	$important_period = intropage_get_important_period($user_id);

	// Start green so the stepwise escalation ladder below (green -> yellow -> red)
	// can reach yellow for a log that only contains warning/breach events.
	$panel['alarm'] = 'green';

	if (!api_plugin_is_enabled('thold')) {
		$panel['alarm']  = 'yellow';
		$panel['data']   = __('Plugin Thold isn\'t installed or started', 'intropage');
		$panel['detail'] = false;
	} else {
		$simple_perms = get_simple_device_perms($user_id);

		if (!$simple_perms) {
			$allowed_devices = intropage_get_allowed_devices($user_id);
			$host_cond       = 'IN (' . $allowed_devices . ')';
		} else {
			$allowed_devices = false;
			$q_host_cond     = '';
		}

		if (!$simple_perms) {
			$q_host_cond = 'WHERE td.host_id ' . $host_cond;
		}

		if ($allowed_devices !== false || $simple_perms) {
			$data = db_fetch_assoc_prepared("SELECT tl.description AS description,tl.time AS time,
				tl.status AS status, uap0.user_id AS user0, uap1.user_id AS user1, uap2.user_id AS user2
				FROM plugin_thold_log AS tl
				INNER JOIN thold_data AS td
				ON tl.threshold_id=td.id
				INNER JOIN graph_local AS gl
				ON gl.id=td.local_graph_id
				LEFT JOIN graph_templates AS gt
				ON gt.id=gl.graph_template_id
				LEFT JOIN graph_templates_graph AS gtg
				ON gtg.local_graph_id=gl.id
				LEFT JOIN host AS h
				ON h.id=gl.host_id
				LEFT JOIN user_auth_perms AS uap0
				ON (gl.id=uap0.item_id AND uap0.type=1 AND uap0.user_id = ?)
				LEFT JOIN user_auth_perms AS uap1
				ON (gl.host_id=uap1.item_id AND uap1.type=3 AND uap1.user_id = ?)
				LEFT JOIN user_auth_perms AS uap2
				ON (gl.graph_template_id=uap2.item_id AND uap2.type=4 AND uap2.user_id = ?)
				$q_host_cond
				HAVING (user0 IS NULL OR (user1 IS NULL OR user2 IS NULL))
				ORDER BY `time` DESC
				LIMIT " . $lines,
				[$user_id, $user_id, $user_id]);
		} else {
			$data = [];
		}

		if (cacti_sizeof($data)) {
			$panel['data'] .= '<table class="cactiTable inpa_fixed">';

			foreach ($data as $row) {
				$panel['data'] .= '<tr><td class="inpa_first inpa_loglines" title="' . html_escape($row['description']) . '">';

				$color = 'grey';

				if ($row['time'] > (time() - ($important_period))) {
					if (preg_match('/(NORMAL)/i', $row['description'])) {
						$color = 'green';
					} elseif (preg_match('/(ALERT|ERROR)/i', $row['description'])) {
						$color = 'red';
					} elseif (preg_match('/(WARNING)/i', $row['description'])) {
						$color = 'yellow';
					}
				}

				if ($panel['alarm'] == 'grey' && $color == 'green') {
					$panel['alarm'] = 'green';
				}

				if ($panel['alarm'] == 'green' && $color == 'yellow') {
					$panel['alarm'] = 'yellow';
				}

				if ($panel['alarm'] == 'yellow' && $color == 'red') {
					$panel['alarm'] = 'red';
				}

				$panel['data'] .= '<span class="inpa_sq color_' . $color . '"></span>';

				$panel['data'] .= date('y-m-d H:i:s', $row['time']);

				$panel['data'] .= ' ' . html_escape($row['description']);
				$panel['data'] .= '</td></tr>';

				if ($row['status'] == 1 || $row['status'] == 4 || $row['status'] == 7) {
					$panel['alarm'] = 'red';
				} elseif ($panel['alarm'] == 'green' && ($row['status'] == 2 || $row['status'] == 3)) {
					$panel['alarm'] = 'yellow';
				}
			}

			$panel['data'] .= '</table>';
		} else {
			$panel['data'] = __('Without events yet', 'intropage');
		}
	}

	save_panel_result($panel, $user_id);
}

// ------------------------------------ graph_thold -----------------------------------------------------
/**
 * Data-update function for the 'graph_thold' panel: renders a
 * time-series graph of threshold counts (total/triggered/etc.) over
 * the panel's configured timespan from the recorded trend snapshots.
 * Called from intropage_gather_stats()/get_panel() via the panel
 * definition's 'update_func'.
 *
 * @param array $panel    The panel's current definition/data row.
 * @param int   $user_id  The id of the user the panel is being
 *                        rendered for, used to resolve the timespan
 *                        setting and save the result.
 * @param int   $timespan Optional override for the graph's time
 *                        window in seconds; 0 uses the user's/panel's
 *                        configured timespan.
 *
 * @return void
 */
function graph_thold($panel, $user_id, $timespan = 0): void {
	global $config;

	$panel['alarm'] = 'green';

	intropage_load_thold_functions();

	$graph =  [
			'line' => [
			'title'  => __('Thresholds: ', 'intropage'),
			'label1' => [],
			'data1'  => [],
			'label2' => [],
			'data2'  => [],
			'label3' => [],
			'data3'  => [],
		],
	];

	if (!api_plugin_is_enabled('thold')) {
		$panel['alarm'] = 'grey';
		$panel['data']  = __('Thold plugin not installed/running', 'intropage');
	} elseif (api_plugin_user_realm_auth('thold_graph.php')) {
		if ($timespan == 0) {
			if (isset($_SESSION['sess_user_id'])) {
				$timespan = read_user_setting('intropage_timespan', read_config_option('intropage_timespan'), false, $_SESSION['sess_user_id']);
			} else {
				$timespan = $panel['refresh'];
			}
		}

		if (!isset($panel['refresh_interval'])) {
			$refresh = db_fetch_cell_prepared('SELECT refresh_interval
				FROM plugin_intropage_panel_data
				WHERE id = ?',
				[$panel['id']]);
		} else {
			$refresh = $panel['refresh'];
		}

		$rows = db_fetch_assoc_prepared("SELECT cur_timestamp AS `date`, value
			FROM plugin_intropage_trends
			WHERE cur_timestamp > date_sub(NOW(), INTERVAL ? SECOND)
			AND name = 'thold_trig'
			ORDER BY cur_timestamp ASC",
			[$timespan]);

		if (cacti_sizeof($rows)) {
			$graph['line']['title1']         = __('Triggered', 'intropage');
			$graph['line']['unit1']['title'] = 'Triggered';

			$last = 0;

			foreach ($rows as $row) {
				$graph['line']['label1'][] = $row['date'];
				$graph['line']['data1'][]  = $row['value'];
				$last                      = $row['value'];
			}

			if ($last > 0) {
				$panel['alarm'] = 'red';
			}
		} else {
			unset($graph['line']['label1']);
			unset($graph['line']['data1']);
		}

		$rows = db_fetch_assoc_prepared("SELECT cur_timestamp AS `date`, value
			FROM plugin_intropage_trends
			WHERE cur_timestamp > date_sub(NOW(), INTERVAL ? SECOND)
			AND name = 'thold_brea'
			ORDER BY cur_timestamp ASC",
			[$timespan]);

		if (cacti_sizeof($rows)) {
			$graph['line']['title2']         = __('Breached', 'intropage');
			$graph['line']['unit2']['title'] = 'Breached';

			$last = 0;

			foreach ($rows as $row) {
				$graph['line']['label2'][] = $row['date'];
				$graph['line']['data2'][]  = $row['value'];
				$last                      = $row['value'];
			}

			if ($last > 0 && $panel['alarm'] == 'green') {
				$panel['alarm'] = 'yellow';
			}
		} else {
			unset($graph['line']['label2']);
			unset($graph['line']['data2']);
		}

		$rows = db_fetch_assoc_prepared("SELECT cur_timestamp AS `date`, value
			FROM plugin_intropage_trends
			WHERE cur_timestamp > date_sub(NOW(), INTERVAL ? SECOND)
			AND name = 'thold_disa'
			ORDER BY cur_timestamp ASC",
			[$timespan]);

		if (cacti_sizeof($rows)) {
			$graph['line']['title3']         = __('Disabled', 'intropage');
			$graph['line']['unit3']['title'] = 'Disabled';

			foreach ($rows as $row) {
				$graph['line']['label3'][] = $row['date'];
				$graph['line']['data3'][]  = $row['value'];
			}
		} else {
			unset($graph['line']['label3']);
			unset($graph['line']['data3']);
		}

		if (isset($graph['line']['data1']) || isset($graph['line']['data2']) || isset($graph['line']['data3'])) {
			$panel['data'] = intropage_prepare_graph($graph, $user_id);
		} else {
			unset($graph);
			$panel['data'] = __('Waiting for data', 'intropage');
		}
	} else {
		$panel['data'] = __('You don\'t have plugin permission', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

// ------------------------------------ graph_thold -----------------------------------------------------
/**
 * Detail-view renderer for the 'graph_thold' panel, showing an
 * expanded view of threshold trend data. Called via the panel
 * definition's 'details_func' when the user opens the panel's detail
 * view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */
function graph_thold_detail(): array {
	global $config, $sql_where;

	intropage_load_thold_functions();

	$panel = [
		'name'   => __('Threshold Details', 'intropage'),
		'alarm'  => 'green',
		'detail' => '',
	];

	if (!api_plugin_is_enabled('thold')) {
		$panel['alarm']   = 'grey';
		$panel['detail']  = __('Thold plugin not installed/running', 'intropage');
	} elseif (api_plugin_user_realm_auth('thold_graph.php')) {
		$t_all  = 0;
		$t_brea = 0;
		$t_trig = 0;
		$t_disa = 0;

		$sql_where = '';
		$x         = get_allowed_thresholds($sql_where, 'null', 1, $t_all, $_SESSION['sess_user_id']);

		if (db_column_exists('thold_data', 'thold_per_enabled')) {
			$cond_ena  = "(td.thold_enabled = 'on' AND td.thold_per_enabled = 'on')";
			$cond_disa = "(td.thold_per_enabled = '' OR td.thold_enabled = '')";
		} else {
			$cond_ena  = "td.thold_enabled = 'on'";
			$cond_disa = "td.thold_enabled = ''";
		}

		$sql_where     = '( h.status = 3 AND ( ' . $cond_ena . ' AND (td.thold_alert != 0 OR td.bl_alert > 0)))';
		$t_brea_result = get_allowed_thresholds($sql_where, 'null', '', $t_brea, $_SESSION['sess_user_id']);

		$sql_where = ' h.status = 3 AND ' . $cond_ena . ' AND ((td.thold_alert != 0 AND td.thold_fail_count >= td.thold_fail_trigger) 
			OR (td.bl_alert > 0 AND td.bl_fail_count >= td.bl_fail_trigger))';
		$t_trig_result = get_allowed_thresholds($sql_where, 'null', '', $t_trig, $_SESSION['sess_user_id']);

		$sql_where = ' h.status = 3 AND ' . $cond_disa;
		$x         = get_allowed_thresholds($sql_where, 'null', 1, $t_disa, $_SESSION['sess_user_id']);

		$count = $t_all + $t_brea + $t_trig + $t_disa;

		$panel['detail'] = '<table class="cactiTable">';
		$panel['detail'] .= '<tr class="tableHeader"><th class="left">' . __('Status', 'intropage') . '</th><th class="right">' . __('Thresholds', 'intropage') . '</th></tr>';

		$url_suffix = '</a>';

		if (api_plugin_user_realm_auth('thold_graph.php')) {
			$url_prefix = '<a class="linkEditMain" href="' . html_escape($config['url_path'] . 'plugins/thold/thold_graph.php?tab=thold&triggered=%s') . '">';

			$panel['detail'] .= '<tr class="odd">
				<td class="left">' . sprintf($url_prefix, '-1') . __('All', 'intropage') . '</a></td>
				<td class="right">' . number_format_i18n($t_all, -1) . '</td></tr>';

			$panel['detail'] .= '<tr class="even">
				<td class="left">' . sprintf($url_prefix, '1') . __('Breached', 'intropage') . '</a><span class="inpa_sq color_yellow"></span></td>
				<td class="right">' . number_format_i18n($t_brea, -1) . '</td></tr>';

			$panel['detail'] .= '<tr class="odd">
				<td class="left">' . sprintf($url_prefix, '3') . __('Triggered', 'intropage') . '</a><span class="inpa_sq color_red"></span></td>
				<td class="right">' . number_format_i18n($t_trig, -1) . '</td></tr>';

			$panel['detail'] .= '<tr class="even">
				<td class="left">' . sprintf($url_prefix, '0') . __('Disabled', 'intropage') . '</a></td>
				<td class="right">' . number_format_i18n($t_disa, -1) . '</td></tr>';
		} else {
			$panel['detail'] .= '<tr class="odd">
				<td class="left">' . __('All', 'intropage') . '</td>
				<td class="right">' . number_format_i18n($t_all, -1) . '</td></tr>';

			$panel['detail'] .= '<tr class="even">
				<td class="left">' . __('Breached', 'intropage') . '</td>
				<td class="right"></span>' . number_format_i18n($t_brea, -1) . '<span class="inpa_sq color_yellow"></td></tr>';

			$panel['detail'] .= '<tr class="odd">
				<td class="left">' . __('Triggered', 'intropage') . '</td>
				<td class="right">' . number_format_i18n($t_trig, -1) . '<span class="inpa_sq color_red"></span></td></tr>';

			$panel['detail'] .= '<tr class="even">
				<td class="left">' . __('Disabled', 'intropage') . '</td>
				<td class="right">' . number_format_i18n($t_disa, -1) . '</td></tr>';
		}

		$panel['detail'] .= '</table>';

		// alarms and details
		if ($t_brea > 0) {
			$panel['alarm']   = 'yellow';
			$panel['detail'] .= '<b>' . __('Breached: ', 'intropage') . '</b><br/>';

			foreach ($t_brea_result as $host) {
				$panel['detail'] .= html_escape($host['name_cache']) . '<br/>';
			}

			$panel['detail'] .= '<br/><br/>';
		}

		if ($t_trig > 0) {
			$panel['alarm']   = 'red';
			$panel['detail'] .= '<b>' . __('Triggered: ', 'intropage') . '</b><br/>';

			foreach ($t_trig_result as $host) {
				$panel['detail'] .= html_escape($host['name_cache']) . '<br/>';
			}
			$panel['detail'] .= '<br/><br/>';
		}
	} else {
		$panel['detail'] = __('You don\'t have permission to Thresholds', 'intropage');
	}

	return $panel;
}

// ------------------------------------ thold_events -----------------------------------------------------
/**
 * Detail-view renderer for the 'thold_event' panel, showing an
 * expanded list of recent Threshold plugin events. Called via the
 * panel definition's 'details_func' when the user opens the panel's
 * detail view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */
function thold_event_detail(): array {
	global $config;

	intropage_load_thold_functions();

	$panel = [
		'name'   => __('Last Threshold Events', 'intropage'),
		'alarm'  => 'green',
		'detail' => '',
	];

	if (!api_plugin_is_enabled('thold')) {
		$panel['alarm']  = 'yellow';
		$panel['detail'] = __('Plugin Thold isn\'t installed or started', 'intropage');
	} else {
		$simple_perms = get_simple_device_perms($_SESSION['sess_user_id']);

		if (!$simple_perms) {
			$allowed_devices = intropage_get_allowed_devices($_SESSION['sess_user_id']);
			$host_cond       = 'IN (' . $allowed_devices . ')';
			$q_host_cond     = 'WHERE td.host_id ' . $host_cond;
		} else {
			$allowed_devices = false;
			$q_host_cond     = '';
		}

		$data = db_fetch_assoc_prepared("SELECT tl.description as description,tl.time as time,
			tl.status as status, uap0.user_id AS user0, uap1.user_id AS user1, uap2.user_id AS user2
			FROM plugin_thold_log AS tl
			INNER JOIN thold_data AS td
			ON tl.threshold_id=td.id
			INNER JOIN graph_local AS gl
			ON gl.id=td.local_graph_id
			LEFT JOIN graph_templates AS gt
			ON gt.id=gl.graph_template_id
			LEFT JOIN graph_templates_graph AS gtg
			ON gtg.local_graph_id=gl.id
			LEFT JOIN host AS h
			ON h.id=gl.host_id
			LEFT JOIN user_auth_perms AS uap0
			ON (gl.id=uap0.item_id AND uap0.type=1 AND uap0.user_id = ?)
			LEFT JOIN user_auth_perms AS uap1
			ON (gl.host_id=uap1.item_id AND uap1.type=3 AND uap1.user_id = ?)
			LEFT JOIN user_auth_perms AS uap2
			ON (gl.graph_template_id=uap2.item_id AND uap2.type=4 AND uap2.user_id = ?)
			$q_host_cond
			HAVING (user0 IS NULL OR (user1 IS NULL OR user2 IS NULL))
			ORDER BY `time` DESC
			LIMIT 30",
			[$_SESSION['sess_user_id'], $_SESSION['sess_user_id'], $_SESSION['sess_user_id']]);

		if (cacti_sizeof($data)) {
			$panel['detail'] .= '<table class="cactiTable">';
			$panel['detail'] .= '<tr class="tableHeader"><th class="left">' . __('Description', 'intropage') . '</th>
				<th class="right">' . __('Date', 'intropage') . '</th></tr>';

			$i = 0;

			foreach ($data as $row) {
				$class = ($i % 2 == 0 ? 'odd' : 'even');
				$panel['detail'] .= '<tr class="' . $class . '">
					<td class="left">' . html_escape($row['description']) . '</td>
					<td class="right">' . date('Y-m-d H:i:s', $row['time']) . '</td>
				</tr>';

				if ($row['status'] == 1 || $row['status'] == 4 || $row['status'] == 7) {
					$panel['alarm'] = 'red';
				} elseif ($panel['alarm'] == 'green' && ($row['status'] == 2 || $row['status'] == 3)) {
					$panel['alarm'] = 'yellow';
				}

				$i++;
			}

			$panel['detail'] .= '</table>';
		} else {
			$panel['detail'] = __('Without events yet', 'intropage');
		}
	}

	return $panel;
}

/**
 * Trend-collection function for the 'graph_thold' panel: records a
 * point-in-time snapshot of Threshold plugin counts (e.g. triggered/
 * disabled) into plugin_intropage_trends, when the Thold plugin is
 * enabled. Called from intropage_gather_stats() via the panel
 * definition's 'trends_func'.
 *
 * @return void
 */
function thold_collect(): void {
	global $config;

	// update in poller
	$users = get_user_list();

	// Skip quietly when Thold is absent or does not expose its threshold API,
	// rather than fataling the intropage poller.
	if (!intropage_load_thold_functions() || !function_exists('get_allowed_thresholds')) {
		return;
	}

	foreach ($users as $user) {
		$user_id = (int) $user['id'];

		// Cacti 1.2.29 to 1.2.31 cache graph permissions in the session without
		// the user id, so each user's counts run without the previous user's cache.
		intropage_render_as_session_user($user_id, fn () => thold_collect_user($user_id));
	}
}

/**
 * Records one user's Threshold trend snapshot (breached, triggered and
 * disabled thresholds on the devices the user may see) into
 * plugin_intropage_trends. Called from thold_collect() for each user, with
 * the user as the session user (see intropage_render_as_session_user()).
 *
 * @param int $user_id The user the counts are recorded for.
 *
 * @return void
 */
function thold_collect_user(int $user_id): void {
	$t_brea = 0;
	$t_trig = 0;
	$t_disa = 0;

	$simple_perms = get_simple_device_perms($user_id);

	if (!$simple_perms) {
		$allowed_devices = intropage_get_allowed_devices($user_id);
		$host_cond       = 'IN (' . $allowed_devices . ')';
	} else {
		$allowed_devices = false;
		$q_host_cond     = '';
	}

	if (!$simple_perms) {
		$q_host_cond = 'td.host_id ' . $host_cond;
	}

	if ($allowed_devices !== false || $simple_perms) {
		$x         = '';
		$sql_where = '';

		if (db_column_exists('thold_data', 'thold_per_enabled')) {
			$cond_ena  = "(td.thold_enabled = 'on' AND td.thold_per_enabled = 'on')";
			$cond_disa = "(td.thold_per_enabled = '' OR td.thold_enabled = '')";
		} else {
			$cond_ena  = "td.thold_enabled = 'on'";
			$cond_disa = "td.thold_enabled = ''";
		}

		$sql_where     = '( h.status = 3 AND ( ' . $cond_ena . ' AND (td.thold_alert != 0 OR td.bl_alert > 0)))';
		$t_brea_result = get_allowed_thresholds($sql_where, 'null', 1, $t_brea, $user_id);

		$sql_where = ' h.status = 3 AND ' . $cond_ena . ' AND ((td.thold_alert != 0 AND td.thold_fail_count >= td.thold_fail_trigger) 
			OR (td.bl_alert > 0 AND td.bl_fail_count >= td.bl_fail_trigger))';
		$t_trig_result = get_allowed_thresholds($sql_where, 'null', 1, $t_trig, $user_id);

		$sql_where = ' h.status = 3 AND ' . $cond_disa;
		$x         = get_allowed_thresholds($sql_where, 'null', 1, $t_disa, $user_id);

		db_execute_prepared("INSERT INTO plugin_intropage_trends
			(name,value,user_id)
			VALUES ('thold_brea', ?, ?)",
			[$t_brea, $user_id]);

		db_execute_prepared("INSERT INTO plugin_intropage_trends
			(name,value,user_id)
			VALUES ('thold_disa', ?, ?)",
			[$t_disa, $user_id]);

		db_execute_prepared("INSERT INTO plugin_intropage_trends
			(name,value,user_id)
			VALUES ('thold_trig', ?, ?)",
			[$t_trig, $user_id]);
	} else {
		db_execute_prepared("INSERT INTO plugin_intropage_trends
			(name,value,user_id)
			VALUES ('thold_brea', 0, ?)",
			[$user_id]);

		db_execute_prepared("INSERT INTO plugin_intropage_trends
			(name,value,user_id)
			VALUES ('thold_disa', 0, ?)",
			[$user_id]);

		db_execute_prepared("INSERT INTO plugin_intropage_trends
			(name,value,user_id)
			VALUES ('thold_trig', 0, ?)",
			[$user_id]);
	}
}
