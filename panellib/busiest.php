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
 * Registers the 'busiest' panel category and its seven 'busiest
 * device/interface' panels (CPU, ucd/net load, hard drive space,
 * uptime, interface traffic, interface errors, interface utilization)
 * with the panel library. Called from initialize_panel_library() while
 * building the full set of available dashboard panels.
 *
 * @return array The panel definitions provided by this file, keyed by
 *               panel id.
 *
 * @global array $registry Populated here with this file's 'busiest'
 *                         category metadata.
 */
function register_busiest(): array {
	global $registry;

	$registry['busiest'] = [
		'name'        => __('The busiest', 'intropage'),
		'description' => __('Panels that finds the busiest hosts.', 'intropage')
	];

	$panels = [
		'busiest_cpu' => [
			'name'         => __('Busiest CPU', 'intropage'),
			'description'  => __('Devices with the busiest CPU (Host MIB)', 'intropage'),
			'class'        => 'busiest',
			'level'        => PANEL_USER,
			'refresh'      => 300,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => false,
			'priority'     => 69,
			'alarm'        => 'grey',
			'requires'     => false,
			'update_func'  => 'busiest_cpu',
			'details_func' => 'busiest_cpu_detail',
			'trends_func'  => false
		],
		'busiest_load' => [
			'name'         => __('Busiest ucd/net - Load', 'intropage'),
			'description'  => __('Devices with the highest Load (ucd/net)', 'intropage'),
			'class'        => 'busiest',
			'level'        => PANEL_USER,
			'refresh'      => 300,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => false,
			'priority'     => 69,
			'alarm'        => 'grey',
			'requires'     => false,
			'update_func'  => 'busiest_load',
			'details_func' => 'busiest_load_detail',
			'trends_func'  => false
		],
		'busiest_hdd' => [
			'name'         => __('Busiest Hard Drive Space', 'intropage'),
			'description'  => __('Devices with the highest Hard Drive Space used (Host MIB)', 'intropage'),
			'class'        => 'busiest',
			'level'        => PANEL_USER,
			'refresh'      => 300,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => false,
			'priority'     => 69,
			'alarm'        => 'grey',
			'requires'     => false,
			'update_func'  => 'busiest_hdd',
			'details_func' => 'busiest_hdd_detail',
			'trends_func'  => false
		],
		'busiest_uptime' => [
			'name'         => __('Busiest uptime', 'intropage'),
			'description'  => __('Devices with the highest uptime', 'intropage'),
			'class'        => 'busiest',
			'level'        => PANEL_USER,
			'refresh'      => 300,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => false,
			'priority'     => 69,
			'alarm'        => 'grey',
			'requires'     => false,
			'update_func'  => 'busiest_uptime',
			'details_func' => 'busiest_uptime_detail',
			'trends_func'  => false
		],
		'busiest_traffic' => [
			'name'         => __('Busiest Interface in/out traffic', 'intropage'),
			'description'  => __('Devices with the highest in/out traffic (Interface)', 'intropage'),
			'class'        => 'busiest',
			'level'        => PANEL_USER,
			'refresh'      => 300,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => false,
			'priority'     => 69,
			'alarm'        => 'grey',
			'requires'     => false,
			'update_func'  => 'busiest_traffic',
			'details_func' => 'busiest_traffic_detail',
			'trends_func'  => false
		],
		'busiest_interface_error' => [
			'name'         => __('Busiest Interface error', 'intropage'),
			'description'  => __('Devices with the highest errors/discards (Interface)', 'intropage'),
			'class'        => 'busiest',
			'level'        => PANEL_USER,
			'refresh'      => 300,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => false,
			'priority'     => 69,
			'alarm'        => 'grey',
			'requires'     => false,
			'update_func'  => 'busiest_interface_error',
			'details_func' => 'busiest_interface_error_detail',
			'trends_func'  => false
		],
		'busiest_interface_utilization' => [
			'name'         => __('Busiest Interface utilization', 'intropage'),
			'description'  => __('Ports with the highest interface utilization', 'intropage'),
			'class'        => 'busiest',
			'level'        => PANEL_USER,
			'refresh'      => 300,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => false,
			'priority'     => 68,
			'alarm'        => 'grey',
			'requires'     => false,
			'update_func'  => 'busiest_interface_util',
			'details_func' => 'busiest_interface_util_detail',
			'trends_func'  => false
		],
	];

	return $panels;
}

// ------------------------------------ busiest cpu -----------------------------------------------------
/**
 * Data-update function for the 'busiest_cpu' panel: lists the devices
 * within the user's device scope with the busiest CPU (via the Host
 * MIB data). Called from intropage_gather_stats()/get_panel() via the
 * panel definition's 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to resolve device scope and save the
 *                       result.
 *
 * @return void The 'please enable DS stats' notice or the panel data is
 *              saved via save_panel_result(); the function returns no value.
 */
function busiest_cpu($panel, $user_id): void {
	global $config;

	$lines = get_panel_lines_count($panel['height'], $user_id);

	$panel['alarm'] = 'grey';

	$console_access = get_console_access($user_id);

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['data'] = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';

		if ($console_access) {
			$panel['data'] .= '<a class="pic" href="' . $config['url_path'] . 'settings.php?tab=data">' . __('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['data'] .= __('Ask admin to enable DS stats', 'intropage') . '</a>';
		}

		save_panel_result($panel, $user_id);

		return;
	}

	$scope           = intropage_device_scope($user_id);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	$ds = db_fetch_row("SELECT id, name
		FROM data_template
		WHERE hash = 'f6e7d21c19434666bbdac00ccef9932f'");

	if (($allowed_devices !== false || $simple_perms) && is_array($ds) && cacti_sizeof($ds)) {
		$columns = " dtd.local_data_id AS ldid, concat(dtd.name_cache,' - ', dsh.rrd_name) AS name, dsh.average AS xvalue, dsh.peak AS xpeak ";

		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$query = " FROM data_template_data AS dtd
			LEFT JOIN data_source_stats_hourly AS dsh
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN data_local AS dl
			ON dl.id = dtd.local_data_id
			LEFT JOIN host as h on h.id = dl.host_id
			WHERE h.disabled != 'on'
			$q_host_cond
			AND dsh.average IS NOT NULL
			AND dtd.data_template_id = " . (int) $ds['id'] . '
			ORDER BY dsh.average DESC
			LIMIT ' . (int) $lines;

		$avg    = db_fetch_cell('SELECT AVG(average)' . $query);
		$result = db_fetch_assoc("SELECT $columns $query");

		if (cacti_sizeof($result)) {
			$panel['data'] = '<table class="cactiTable inpa_fixed">' .
				'<tr class="tableHeader">' .
					'<th class="left inpa_first">' . html_escape($ds['name']) . '</th>' .
					'<th class="right">' . __('Average', 'intropage') . '</th>' .
					'<th class="right">' . __('Peak', 'intropage') . '</th>' .
				'</tr>';

			$i = 0;

			foreach ($result as $row) {
				$graph_id = db_fetch_cell_prepared('SELECT DISTINCT(gti.local_graph_id)
					FROM graph_templates_item AS gti
					LEFT JOIN data_template_rrd AS dtr
					ON gti.task_item_id = dtr.id
					WHERE dtr.local_data_id = ?
					LIMIT 1',
					[$row['ldid']]);

				$color = 'green';

				if ($row['xvalue'] > 70) {
					$color = 'red';
				} elseif ($row['xvalue'] > 50) {
					$color = 'yellow';
				}

				$panel['data'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '">';
				$panel['data'] .= '<td class="left inpa_loglines" title="' . html_escape($row['name']) . '"><i class="fas fa-chart-area bus_graph" bus_id="' . $graph_id . '"></i>' . html_escape($row['name']) . '</td>';
				$panel['data'] .= '<td class="right intropage_1">' . round($row['xvalue'], 2) . ' % <span class="inpa_sq color_' . $color . '"></span></td>';
				$panel['data'] .= '<td class="right intropage_1">' . round($row['xpeak'], 2) . ' %</td></tr>';

				// Allow a small tolerance over 100%. DSSTATS stores averaged/summarized
				// values, so used can legitimately land a fraction above total (e.g.
				// 100.004%). Only warn on a meaningful overshoot that indicates broken data.
				if ($row['xvalue'] > 110 || $row['xpeak'] > 110) {
					$host_id = db_fetch_cell_prepared('SELECT host_id
						FROM data_local
						WHERE id = ?',
						[$row['ldid']]);

					cacti_log("WARNING: Problem with DSSTAT data for Device[$host_id] and DS[{$row['ldid']}].  Please investigate or clear DSSTAT data.", false, 'INTROPAGE');
				}

				$i++;
			}

			$panel['data'] .= '<tr class="odd"><td>' . __('Average of all allowed DS', 'intropage') . '</td><td class="right" colspan="2">' . round($avg, 2) . ' %</td></tr>';
			$panel['data'] .= '</table>';
		} else {
			$panel['data'] = __('Waiting for data or you don\'t have permission for any device with this template.', 'intropage');
		}
	} else {
		$panel['data'] = __('You don\'t have permissions to any hosts or there isn\'t any host with this template', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

// ------------------------------------ busiest load -----------------------------------------------------
/**
 * Data-update function for the 'busiest_load' panel: lists the devices
 * within the user's device scope with the highest system load (via
 * ucd/net data). Called from intropage_gather_stats()/get_panel() via
 * the panel definition's 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to resolve device scope and save the
 *                       result.
 *
 * @return void The 'please enable DS stats' notice or the panel data is
 *              saved via save_panel_result(); the function returns no value.
 */
function busiest_load($panel, $user_id): void {
	global $config;

	$lines = get_panel_lines_count($panel['height'], $user_id);

	$panel['alarm'] = 'grey';

	$console_access = get_console_access($user_id);

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['data'] = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';

		if ($console_access) {
			$panel['data'] .= '<a class="pic" href="' . $config['url_path'] . 'settings.php?tab=data">' . __('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['data'] .= __('Ask admin to enable DS stats', 'intropage') . '</a>';
		}

		save_panel_result($panel, $user_id);

		return;
	}

	$scope           = intropage_device_scope($user_id);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	$ds = db_fetch_row("SELECT id, name
		FROM data_template
		WHERE hash='9b82d44eb563027659683765f92c9757'");

	if (($allowed_devices !== false || $simple_perms) && is_array($ds) && cacti_sizeof($ds)) {
		$columns = " dtd.local_data_id AS ldid, concat(dtd.name_cache,' - ', dsh.rrd_name) AS name, dsh.average AS xvalue, dsh.peak AS xpeak ";

		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$query = " FROM data_template_data AS dtd
			LEFT JOIN data_source_stats_hourly AS dsh
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN data_local AS dl
			ON dl.id = dtd.local_data_id
			LEFT JOIN host as h on h.id = dl.host_id
			WHERE h.disabled != 'on'
			$q_host_cond
			AND dsh.average IS NOT NULL
			AND dtd.data_template_id = " . (int) $ds['id'] . '
			ORDER BY dsh.average DESC
			LIMIT ' . (int) $lines;

		$avg    = db_fetch_cell('SELECT AVG(average)' . $query);
		$result = db_fetch_assoc("SELECT $columns $query");

		if (cacti_sizeof($result)) {
			$panel['data'] = '<table class="cactiTable inpa_fixed">' .
				'<tr class="tableHeader">' .
					'<th class="left inpa_first">' . html_escape($ds['name']) . '</th>' .
					'<th class="right">' . __('Average', 'intropage') . '</th>' .
					'<th class="right">' . __('Peak', 'intropage') . '</th>' .
				'</tr>';

			$i = 0;

			foreach ($result as $row) {
				$graph_id = db_fetch_cell_prepared('SELECT DISTINCT(gti.local_graph_id)
					FROM graph_templates_item AS gti
					LEFT JOIN data_template_rrd AS dtr
					ON gti.task_item_id = dtr.id
					WHERE dtr.local_data_id = ?
					LIMIT 1',
					[$row['ldid']]);

				$color = 'green';

				if ($row['xvalue'] > 1) {
					$color = 'red';
				} elseif ($row['xvalue'] > 0.5) {
					$color = 'yellow';
				}

				$panel['data'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '">';
				$panel['data'] .= '<td class="left inpa_loglines" title="' . html_escape($row['name']) . '"><i class="fas fa-chart-area bus_graph" bus_id="' . $graph_id . '"></i>' . html_escape($row['name']) . '</td>';
				$panel['data'] .= "<td class='right'>" . round($row['xvalue'], 2) . '<span class="inpa_sq color_' . $color . '"></span></td>';
				$panel['data'] .= "<td class='right'>" . round($row['xpeak'], 2) . '</td></tr>';

				$i++;
			}

			$panel['data'] .= '<tr class="odd"><td>' . __('Average of all allowed DS', 'intropage') . '</td><td class="right" colspan="2">' . round($avg, 2) . '</td></tr>';
			$panel['data'] .= '</table>';
		} else {
			$panel['data'] = __('Waiting for data or you don\'t have permission for any device with this template.', 'intropage');
		}
	} else {
		$panel['data'] = __('You don\'t have permissions to any hosts or there isn\'t any host with this template', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

// ------------------------------------ busiest_hdd  -----------------------------------------------------
/**
 * Data-update function for the 'busiest_hdd' panel: lists the devices
 * within the user's device scope with the highest hard drive space
 * used (via the Host MIB data). Called from
 * intropage_gather_stats()/get_panel() via the panel definition's
 * 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to resolve device scope and save the
 *                       result.
 *
 * @return void The 'please enable DS stats' notice or the panel data is
 *              saved via save_panel_result(); the function returns no value.
 */
function busiest_hdd($panel, $user_id): void {
	global $config;

	$lines = get_panel_lines_count($panel['height'], $user_id);

	$panel['alarm'] = 'grey';

	$console_access = get_console_access($user_id);

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['data'] = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';

		if ($console_access) {
			$panel['data'] .= '<a class="pic" href="' . $config['url_path'] . 'settings.php?tab=data">' . __('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['data'] .= __('Ask admin to enable DS stats', 'intropage') . '</a>';
		}

		save_panel_result($panel, $user_id);

		return;
	}

	$scope           = intropage_device_scope($user_id);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	$ds = db_fetch_row("SELECT id,name
		FROM data_template
		WHERE hash='d814fa3b79bd0f8933b6e0834d3f16d0'");

	if (($allowed_devices !== false || $simple_perms) && is_array($ds)) {
		$columns = " name_cache AS name, dsh.local_data_id AS ldid,
			100*average/(SELECT average FROM data_source_stats_hourly WHERE local_data_id = ldid AND rrd_name='hdd_total' ) AS xvalue,
			100*peak/(SELECT peak FROM data_source_stats_hourly WHERE local_data_id = ldid AND rrd_name='hdd_total') AS xpeak ";

		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$query = " FROM data_template_data AS dtd
			LEFT JOIN data_source_stats_hourly AS dsh
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN data_local AS dl
			ON dl.id = dtd.local_data_id
			LEFT JOIN host as h on h.id = dl.host_id
			WHERE h.disabled != 'on'
			$q_host_cond
			AND dsh.rrd_name = 'hdd_used'
			AND dtd.data_template_id = " . (int) $ds['id'] . '
			ORDER BY xvalue DESC
			LIMIT ' . (int) $lines;

		$result = db_fetch_assoc("SELECT $columns $query");

		// avg
		$columns = " dtd.local_data_id AS ldid,100*average/(SELECT average FROM data_source_stats_hourly WHERE local_data_id = ldid AND rrd_name='hdd_total' ) AS xvalue ";

		$query = " FROM data_template_data AS dtd
			LEFT JOIN data_source_stats_hourly AS dsh
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN data_local AS dl
			ON dl.id = dtd.local_data_id
			WHERE dsh.rrd_name = 'hdd_used'
			$q_host_cond
			AND dtd.data_template_id = " . (int) $ds['id'];

		$avg = busiest_rows_average(db_fetch_assoc('SELECT ' . $columns . ' ' . $query));

		if (cacti_sizeof($result)) {
			$panel['data'] = '<table class="cactiTable inpa_fixed">' .
				'<tr class="tableHeader">' .
					'<th class="left inpa_first">' . html_escape($ds['name']) . '</th>' .
					'<th class="right">' . __('Average', 'intropage') . '</th>' .
					'<th class="right">' . __('Peak', 'intropage') . '</th>' .
				'</tr>';

			$i = 0;

			foreach ($result as $row) {
				$graph_id = db_fetch_cell_prepared('SELECT DISTINCT(gti.local_graph_id)
					FROM graph_templates_item AS gti
					LEFT JOIN data_template_rrd AS dtr
					ON gti.task_item_id = dtr.id
					WHERE dtr.local_data_id = ?
					LIMIT 1',
					[$row['ldid']]);

				$color = 'green';

				if ($row['xvalue'] > 90) {
					$color = 'red';
				} elseif ($row['xvalue'] > 70) {
					$color = 'yellow';
				}

				$panel['data'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '">';
				$panel['data'] .= '<td class="left inpa_loglines" title="' . html_escape($row['name']) . '"><i class="fas fa-chart-area bus_graph" bus_id="' . $graph_id . '"></i>' . html_escape($row['name']) . '</td>';
				$panel['data'] .= '<td class="right">' . round($row['xvalue'], 2) . ' % <span class="inpa_sq color_' . $color . '"></span></td>';
				$panel['data'] .= '<td class="right">' . round($row['xpeak'], 2) . ' %</td></tr>';

				// Allow a small tolerance over 100%. DSSTATS stores averaged/summarized
				// values, so used can legitimately land a fraction above total (e.g.
				// 100.004%). Only warn on a meaningful overshoot that indicates broken data.
				if ($row['xvalue'] > 110 || $row['xpeak'] > 110) {
					$host_id = db_fetch_cell_prepared('SELECT host_id
						FROM data_local
						WHERE id = ?',
						[$row['ldid']]);

					cacti_log("WARNING: Problem with DSSTAT data for Device[$host_id] and DS[{$row['ldid']}].  Please investigate or clear DSSTAT data.", false, 'INTROPAGE');
				}

				$i++;
			}

			$panel['data'] .= '<tr class="odd"><td>' . __('Average of all allowed DS', 'intropage') . '</td><td class="right" colspan="2">' . round($avg, 2) . ' %</td></tr>';
			$panel['data'] .= '</table>';
		} else {
			$panel['data'] = __('Waiting for data or you don\'t have permission for any device with this template.', 'intropage');
		}
	} else {
		$panel['data'] = __('You don\'t have permissions to any hosts or there isn\'t any host with this template', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

// ------------------------------------ busiest uptime -----------------------------------------------------
/**
 * Data-update function for the 'busiest_uptime' panel: lists the
 * devices within the user's device scope with the highest reported
 * uptime. Called from intropage_gather_stats()/get_panel() via the
 * panel definition's 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to resolve device scope and save the
 *                       result.
 *
 * @return void
 */
function busiest_uptime($panel, $user_id): void {
	global $config;

	$lines = get_panel_lines_count($panel['height'], $user_id);

	$panel['alarm'] = 'grey';

	$console_access = get_console_access($user_id);

	$scope           = intropage_device_scope($user_id);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	if ($allowed_devices !== false || $simple_perms) {
		$columns = ' id, description, snmp_sysUpTimeInstance';

		if (!$simple_perms) {
			$q_host_cond = 'AND id ' . $host_cond;
		}

		$query = " FROM host
			WHERE disabled != 'on'
			$q_host_cond
			ORDER BY snmp_sysUpTimeInstance DESC
			LIMIT " . (int) $lines;

		$avg    = db_fetch_cell('SELECT AVG(snmp_sysUpTimeInstance)' . $query);
		$result = db_fetch_assoc("SELECT $columns $query");

		if (cacti_sizeof($result)) {
			$panel['data'] = '<table class="cactiTable inpa_fixed">' .
				'<tr class="tableHeader">' .
					'<th class="left inpa_first">' . __('Host', 'intropage') . '</th>' .
					'<th class="right">' . __('Uptime', 'intropage') . '</th>' .
				'</tr>';

			$i = 0;

			foreach ($result as $row) {
				if ($console_access) {
					$panel['data'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left inpa_loglines"><a class="linkEditMain" href="' . html_escape($config['url_path'] . 'host.php?action=edit&id=' . $row['id']) . '">' . html_escape($row['description']) . '</a></td>';
				} else {
					$panel['data'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left inpa_loglines">' . html_escape($row['description']) . '</td>';
				}

				$panel['data'] .= "<td class='right'>" . get_daysfromtime($row['snmp_sysUpTimeInstance'] / 100) . '</td></tr>';

				$i++;
			}

			$panel['data'] .= '<tr class="odd"><td>' . __('Average of all allowed hosts', 'intropage') . '</td><td class="right">' . get_daysfromtime($avg / 100) . '</td></tr>';
			$panel['data'] .= '</table>';
		} else {
			$panel['data'] = __('Waiting for data or you don\'t have permission for any device', 'intropage');
		}
	} else {
		$panel['data'] = __('You don\'t have permissions to any hosts', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

/**
 * Returns the FROM/WHERE part shared by the Busiest averages: the data
 * sources of a data template on enabled devices within the user's scope,
 * the same devices the Busiest lists are taken over.
 *
 * @param int    $ds_id       The data template id.
 * @param string $q_host_cond The user's device condition, '' or
 *                            'AND dl.host_id IN (...)'.
 *
 * @return string The query part, starting with FROM.
 */
function busiest_average_from(int $ds_id, string $q_host_cond): string {
	return " FROM data_template_data AS dtd
		LEFT JOIN data_source_stats_hourly AS dsh
		ON dtd.local_data_id = dsh.local_data_id
		LEFT JOIN data_local AS dl
		ON dl.id = dtd.local_data_id
		LEFT JOIN host AS h
		ON h.id = dl.host_id
		WHERE h.disabled != 'on'
		$q_host_cond
		AND dtd.data_template_id = $ds_id";
}

/**
 * Returns the average in + out traffic of the data sources the Busiest
 * traffic panel lists.
 *
 * @param int    $ds_id       The traffic data template id.
 * @param string $q_host_cond The user's device condition.
 *
 * @return float The average over the data sources with both values, 0
 *               when there are none.
 */
function busiest_traffic_average(int $ds_id, string $q_host_cond): float {
	$rows = db_fetch_assoc("SELECT dtd.local_data_id AS ldid,
		average + (SELECT average FROM data_source_stats_hourly WHERE local_data_id = ldid AND rrd_name='traffic_in' ) AS xvalue " .
		busiest_average_from($ds_id, $q_host_cond) . "
		AND rrd_name = 'traffic_out'");

	// A data source without a traffic_in value has no in + out total and is left out
	$values = array_filter(array_column(is_array($rows) ? $rows : [], 'xvalue'), fn ($value) => $value !== null);

	if (!cacti_sizeof($values)) {
		return 0;
	}

	return array_sum(array_map('floatval', $values)) / cacti_count($values);
}

/**
 * Returns the average 'xvalue' of the rows of a Busiest average query, or 0
 * when the query failed or returned no rows.
 *
 * @param array|false $rows The query result.
 *
 * @return float The average.
 */
function busiest_rows_average($rows): float {
	if (!cacti_sizeof($rows)) {
		return 0;
	}

	return array_sum(array_map('floatval', array_column($rows, 'xvalue'))) / cacti_count($rows);
}

/**
 * Returns the average of the data sources the Busiest interface error
 * panel lists.
 *
 * @param int    $ds_id       The interface error data template id.
 * @param string $q_host_cond The user's device condition.
 *
 * @return float The average, 0 when there are no data sources.
 */
function busiest_error_average(int $ds_id, string $q_host_cond): float {
	return (float) db_fetch_cell('SELECT AVG(average)' . busiest_average_from($ds_id, $q_host_cond) . '
		AND dsh.average IS NOT NULL');
}

// ------------------------------------ busiest_traffic  -----------------------------------------------------
/**
 * Data-update function for the 'busiest_traffic' panel: lists the
 * interfaces within the user's device scope with the highest inbound/
 * outbound traffic. Called from intropage_gather_stats()/get_panel()
 * via the panel definition's 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to resolve device scope and save the
 *                       result.
 *
 * @return void The 'please enable DS stats' notice or the panel data is
 *              saved via save_panel_result(); the function returns no value.
 */
function busiest_traffic($panel, $user_id): void {
	global $config;

	$lines = get_panel_lines_count($panel['height'], $user_id);

	$panel['alarm'] = 'grey';

	$console_access = get_console_access($user_id);

	$intropage_mb = read_user_setting('intropage_mb', read_config_option('intropage_mb'), false, $_SESSION['sess_user_id']);

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['data'] = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';

		if ($console_access) {
			$panel['data'] .= '<a class="pic" href="' . $config['url_path'] . 'settings.php?tab=data">' . __('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['data'] .= __('Ask admin to enable DS stats', 'intropage') . '</a>';
		}

		save_panel_result($panel, $user_id);

		return;
	}

	$scope           = intropage_device_scope($user_id);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	$ds = db_fetch_row("SELECT id,name
		FROM data_template
		WHERE hash='6632e1e0b58a565c135d7ff90440c335'");

	if (($allowed_devices !== false || $simple_perms) && is_array($ds) && cacti_sizeof($ds)) {
		$columns = " name_cache AS name, dsh.local_data_id AS ldid,
			average + (SELECT average FROM data_source_stats_hourly WHERE local_data_id = ldid AND rrd_name='traffic_in' ) AS xvalue,
			peak + (SELECT peak FROM data_source_stats_hourly WHERE local_data_id = ldid AND rrd_name='traffic_in') AS xpeak ";

		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$query = " FROM data_template_data AS dtd
			LEFT JOIN data_source_stats_hourly AS dsh
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN data_local AS dl
			ON dl.id = dtd.local_data_id
			LEFT JOIN host as h on h.id = dl.host_id
			WHERE h.disabled != 'on'
			$q_host_cond
			AND dtd.data_template_id = " . (int) $ds['id'] . "
			AND rrd_name = 'traffic_out'
			ORDER BY xvalue DESC
			LIMIT " . (int) $lines;

		$result = db_fetch_assoc("SELECT $columns $query");

		$avg = busiest_traffic_average((int) $ds['id'], $q_host_cond);

		if (cacti_sizeof($result)) {
			$panel['data'] = '<table class="cactiTable inpa_fixed">' .
				'<tr class="tableHeader">' .
					'<th class="left inpa_first">' . html_escape($ds['name']) . '</th>' .
					'<th class="right">' . __('Average', 'intropage') . '</th>' .
					'<th class="right">' . __('Peak', 'intropage') . '</th>' .
				'</tr>';

			$i = 0;

			foreach ($result as $row) {
				$graph_id = db_fetch_cell_prepared('SELECT DISTINCT(gti.local_graph_id)
					FROM graph_templates_item AS gti
					LEFT JOIN data_template_rrd AS dtr
					ON gti.task_item_id = dtr.id
					WHERE dtr.local_data_id = ?
					LIMIT 1',
					[$row['ldid']]);

				$panel['data'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '">';
				$panel['data'] .= '<td class="left inpa_loglines" title="' . html_escape($row['name']) . '"><i class="fas fa-chart-area bus_graph" bus_id="' . $graph_id . '"></i>' . html_escape($row['name']) . '</td>';

				if ($intropage_mb == 'b') {
					$row['xvalue'] *= 8;
					$row['xpeak'] *= 8;
					$units = 'b';
				} else {
					$units = 'B';
				}

				$panel['data'] .= "<td class='right'>" . human_readable($row['xvalue'], false,1) . $units . '</td>';
				$panel['data'] .= "<td class='right'>" . human_readable($row['xpeak'], false,1) . $units . '</td></tr>';

				$i++;
			}

			if ($intropage_mb == 'b') {
				$avg *= 8;
			}

			$panel['data'] .= '<tr class="odd"><td>' . __('Average of all allowed DS', 'intropage') . '</td><td class="right" colspan="2">' . human_readable($avg, false,1) . ($units ?? '') . '</td></tr>';
			$panel['data'] .= '</table>';
		} else {
			$panel['data'] = __('Waiting for data or you don\'t have permission for any device with this template.', 'intropage');
		}
	} else {
		$panel['data'] = __('You don\'t have permissions to any hosts or there isn\'t any host with this template', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

// ------------------------------------ busiest_traffic_error  -----------------------------------------------------
/**
 * Data-update function for the 'busiest_interface_error' panel: lists
 * the interfaces within the user's device scope with the highest
 * error/discard counts. Called from
 * intropage_gather_stats()/get_panel() via the panel definition's
 * 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to resolve device scope and save the
 *                       result.
 *
 * @return void The 'please enable DS stats' notice or the panel data is
 *              saved via save_panel_result(); the function returns no value.
 */
function busiest_interface_error($panel, $user_id): void {
	global $config;

	$lines = get_panel_lines_count($panel['height'], $user_id);

	$panel['alarm'] = 'grey';

	$console_access = get_console_access($user_id);

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['data'] = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';

		if ($console_access) {
			$panel['data'] .= '<a class="pic" href="' . $config['url_path'] . 'settings.php?tab=data">' . __('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['data'] .= __('Ask admin to enable DS stats', 'intropage') . '</a>';
		}

		save_panel_result($panel, $user_id);

		return;
	}

	$scope           = intropage_device_scope($user_id);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	$ds = db_fetch_row("SELECT id, name
		FROM data_template
		WHERE hash='36335cd98633963a575b70639cd2fdad'");

	if (($allowed_devices !== false || $simple_perms) && is_array($ds) && cacti_sizeof($ds)) {
		$columns = " dtd.local_data_id AS ldid, CONCAT(dtd.name_cache,' - ', dsh.rrd_name) AS name, dsh.average AS xvalue, dsh.peak AS xpeak ";

		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$query = " FROM data_template_data AS dtd
			LEFT JOIN data_source_stats_hourly AS dsh
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN data_local AS dl
			ON dl.id = dtd.local_data_id
			LEFT JOIN host as h on h.id = dl.host_id
			WHERE h.disabled != 'on'
			$q_host_cond
			AND dtd.data_template_id = " . (int) $ds['id'] . '
			AND dsh.average IS NOT NULL
			ORDER BY dsh.average DESC
			LIMIT ' . (int) $lines;

		$result = db_fetch_assoc("SELECT $columns $query");

		$avg = busiest_error_average((int) $ds['id'], $q_host_cond);

		if (cacti_sizeof($result)) {
			$panel['data'] = '<table class="cactiTable inpa_fixed">' .
				'<tr class="tableHeader">' .
					'<th class="left inpa_first">' . html_escape($ds['name']) . '</th>' .
					'<th class="right">' . __('Average', 'intropage') . '</th>' .
					'<th class="right">' . __('Peak', 'intropage') . '</th>' .
				'</tr>';

			$i = 0;

			foreach ($result as $row) {
				$graph_id = db_fetch_cell_prepared('SELECT DISTINCT(gti.local_graph_id)
					FROM graph_templates_item AS gti
					LEFT JOIN data_template_rrd AS dtr
					ON gti.task_item_id = dtr.id
					WHERE dtr.local_data_id = ?
					LIMIT 1',
					[$row['ldid']]);

				$color = 'green';

				if ($row['xvalue'] > 20) {
					$color = 'red';
				} elseif ($row['xvalue'] > 0) {
					$color = 'yellow';
				}

				$panel['data'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '">';
				$panel['data'] .= '<td class="left inpa_loglines" title="' . html_escape($row['name']) . '"><i class="fas fa-chart-area bus_graph" bus_id="' . $graph_id . '"></i>' . html_escape($row['name']) . '</td>';

				$panel['data'] .= '<td class="right">' . human_readable($row['xvalue']) . ' <span class="inpa_sq color_' . $color . '"></span></td>';
				$panel['data'] .= '<td class="right">' . human_readable($row['xpeak']) . '</td></tr>';

				$i++;
			}

			$panel['data'] .= '<tr class="odd"><td>' . __('Average of all allowed DS', 'intropage') . '</td><td class="right" colspan="2">' . human_readable($avg) . ' Err/Discard</td></tr>';
			$panel['data'] .= '</table>';
		} else {
			$panel['data'] = __('Waiting for data or you don\'t have permission for any device with this template.', 'intropage');
		}
	} else {
		$panel['data'] = __('You don\'t have permissions to any hosts or there isn\'t any host with this template', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

/**
 * Converts the last five minutes of interface traffic samples into
 * utilization percentages. The samples arrive highest value first, so the
 * first sample of each data source and direction is its peak; the
 * interface speed is looked up once per data source.
 *
 * @param array $rows Samples with local_data_id, rrd_name, value and the
 *                    data_local fields api_data_source_get_interface_speed()
 *                    reads, ordered by value descending.
 *
 * @return array<string, float> Percentages keyed by 'local_data_id-rrd_name'.
 */
function busiest_interface_percentages(array $rows): array {
	$perc   = [];
	$speeds = [];

	foreach ($rows as $row) {
		$key = $row['local_data_id'] . '-' . $row['rrd_name'];

		if (isset($perc[$key])) {
			continue;
		}

		if (!isset($speeds[$row['local_data_id']])) {
			$speed = api_data_source_get_interface_speed($row);
			$speeds[$row['local_data_id']] = is_numeric($speed) ? $speed / 8 : 0;
		}

		if ($speeds[$row['local_data_id']] <= 0) {
			continue;
		}

		$perc[$key] = round(100 * $row['value'] / $speeds[$row['local_data_id']], 2);
	}

	return $perc;
}

// ------------------------------------ busiest_traffic_utilization -----------------------------------------------------
/**
 * Data-update function for the 'busiest_interface_utilization' panel:
 * lists the ports within the user's device scope with the highest
 * interface utilization. Called from
 * intropage_gather_stats()/get_panel() via the panel definition's
 * 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to resolve device scope and save the
 *                       result.
 *
 * @return void The 'please enable DS stats' notice or the panel data is
 *              saved via save_panel_result(); the function returns no value.
 */
function busiest_interface_util($panel, $user_id): void {
	global $config;

	$lines = get_panel_lines_count($panel['height'], $user_id);

	include_once($config['base_path'] . '/lib/api_data_source.php');

	$panel['alarm'] = 'grey';

	$console_access = get_console_access($user_id);

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['data'] = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';

		if ($console_access) {
			$panel['data'] .= '<a class="pic" href="' . $config['url_path'] . 'settings.php?tab=data">' . __('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['data'] .= __('Ask admin to enable DS stats', 'intropage') . '</a>';
		}

		save_panel_result($panel, $user_id);

		return;
	}

	$scope           = intropage_device_scope($user_id);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	$ds = db_fetch_row("SELECT id,name
		FROM data_template
		WHERE hash='6632e1e0b58a565c135d7ff90440c335'");

	if (($allowed_devices !== false || $simple_perms) && is_array($ds) && cacti_sizeof($ds)) {
		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$result = db_fetch_assoc("SELECT dsh.local_data_id, rrd_name, value,
			dl.host_id AS `host_id`, dl.snmp_query_id AS `snmp_query_id`, dl.snmp_index AS `snmp_index`
			FROM data_source_stats_hourly_cache AS dsh
			LEFT JOIN data_local AS dl
			ON dl.id = dsh.local_data_id
			LEFT JOIN data_template_data AS dtd
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN host as h on h.id = dl.host_id
			WHERE h.disabled != 'on'
			$q_host_cond
			AND dtd.data_template_id = " . (int) $ds['id'] . '
			AND value > 0
			AND time > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
			ORDER BY value DESC');

		$perc = busiest_interface_percentages(is_array($result) ? $result : []);

		if (cacti_sizeof($perc)) {
			arsort($perc, SORT_NUMERIC);

			$panel['data'] = '<table class="cactiTable inpa_fixed">' .
				'<tr class="tableHeader">' .
					'<th class="left inpa_first">' . html_escape($ds['name']) . '</th>' .
					'<th class="right">' . __('Direction', 'intropage') . '</th>' .
					'<th class="right">%</th>' .
				'</tr>';

			$i = 0;

			foreach ($perc as $key=>$value) {
				[$real_key,$direction] = explode('-', $key);

				$gdata = db_fetch_row_prepared('SELECT DISTINCT(gti.local_graph_id) AS graph_id, name_cache
					FROM graph_templates_item AS gti
					LEFT JOIN data_template_rrd AS dtr
					ON gti.task_item_id = dtr.id
					LEFT JOIN data_template_data AS dtd
					ON dtr.local_data_id = dtd.local_data_id
					WHERE dtd.local_data_id = ?
					LIMIT 1',
					[$real_key]);

				$color = 'green';

				if ($value > 90) {
					$color = 'red';
				} elseif ($value > 60) {
					$color = 'yellow';
				}

				$panel['data'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '">';
				$panel['data'] .= '<td class="left inpa_loglines" title="' . html_escape($gdata['name_cache'] ?? '') . '"><i class="fas fa-chart-area bus_graph" bus_id="' . html_escape($gdata['graph_id'] ?? '') . '"></i>';
				$panel['data'] .= html_escape($gdata['name_cache'] ?? '') . '</td>';
				$panel['data'] .= '<td>' . ($direction == 'traffic_in' ? 'In' : 'Out') . '</td>';
				$panel['data'] .= '<td class="right">' . $value . '<span class="inpa_sq color_' . $color . '"></span></td></tr>';

				$i++;

				if ($i >= $lines) {
					break;
				}
			}

			$panel['data'] .= '<tr><td colspan="2">' . __('Time interval last 5 minutes', 'intropage') . '</td></tr>';
			$panel['data'] .= '</table>';
		} else {
			$panel['data'] = __('Waiting for data or you don\'t have permission for any device with this template.', 'intropage');
		}
	} else {
		$panel['data'] = __('You don\'t have permissions to any hosts or there isn\'t any host with this template', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

// ------------------------------------ busiest_cpu_detail  -----------------------------------------------------
/**
 * Detail-view renderer for the 'busiest_cpu' panel, showing an
 * expanded list of devices by CPU utilization. Called via the panel
 * definition's 'details_func' when the user opens the panel's detail
 * view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */
function busiest_cpu_detail(): array {
	global $config;

	$panel = [
		'name'   => __('Busiest 30 Host MIB CPU utilization (last hour)', 'intropage'),
		'alarm'  => 'grey',
		'detail' => '',
	];

	$console_access = get_console_access($_SESSION['sess_user_id']);

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['detail'] = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';

		if ($console_access) {
			$panel['detail'] .= '<a class="pic" href="' . $config['url_path'] . 'settings.php?tab=data">' . __('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['detail'] .= __('Ask admin to enable DS stats', 'intropage') . '</a>';
		}

		return ($panel);
	}

	$scope           = intropage_device_scope($_SESSION['sess_user_id']);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	$ds = db_fetch_row("SELECT id, name
		FROM data_template
		WHERE hash='f6e7d21c19434666bbdac00ccef9932f'");

	if (($allowed_devices !== false || $simple_perms) && is_array($ds) && cacti_sizeof($ds)) {
		$columns = " dtd.local_data_id AS ldid, CONCAT(dtd.name_cache,' - ', dsh.rrd_name) AS name, dsh.average AS xvalue, dsh.peak AS xpeak ";

		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$query = " FROM data_template_data AS dtd
			LEFT JOIN data_source_stats_hourly AS dsh
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN data_local AS dl
			ON dl.id = dtd.local_data_id
			LEFT JOIN host as h on h.id = dl.host_id
			WHERE h.disabled != 'on'
			$q_host_cond
			AND dsh.average IS NOT NULL
			AND dtd.data_template_id = " . (int) $ds['id'] . '
			ORDER BY dsh.average DESC
			LIMIT 30';

		$avg    = db_fetch_cell('SELECT AVG(average)' . $query);
		$result = db_fetch_assoc("SELECT $columns $query");

		if (cacti_sizeof($result)) {
			$panel['detail'] = '<table class="cactiTable">' .
				'<tr class="tableHeader">' .
					'<th class="left">' . html_escape($ds['name']) . '</th>' .
					'<th class="right">' . __('Average', 'intropage') . '</th>' .
					'<th class="right">' . __('Peak', 'intropage') . '</th>' .
				'</tr>';

			$i = 0;

			foreach ($result as $row) {
				if ($console_access) {
					$graph_id = db_fetch_cell_prepared('SELECT DISTINCT(gti.local_graph_id)
						FROM graph_templates_item AS gti
						LEFT JOIN data_template_rrd AS dtr
						ON gti.task_item_id = dtr.id
						WHERE dtr.local_data_id = ?
						LIMIT 1',
						[$row['ldid']]);

					$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left"><a class="linkEditMain bus_graph" bus_id="' . $graph_id . '" href="' . html_escape($config['url_path'] . 'graphs.php?action=graph_edit&id=' . $graph_id) . '">' . html_escape($row['name']) . '</a></td>';
				} else {
					$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left">' . html_escape($row['name']) . '</td>';
				}

				$color = 'green';

				if ($row['xvalue'] > 70) {
					$color = 'red';
				} elseif ($row['xvalue'] > 50) {
					$color = 'yellow';
				}

				$panel['detail'] .= "<td class='right'>" . round($row['xvalue'], 2) . ' % <span class="inpa_sq color_' . $color . '"></span></td>';
				$panel['detail'] .= "<td class='right'>" . round($row['xpeak'], 2) . ' %</td></tr>';

				$i++;
			}

			$panel['detail'] .= '<tr class="odd"><td>' . __('Average of all allowed DS', 'intropage') . '</td><td class="right" colspan="2">' . round($avg, 2) . ' %</td></tr>';
			$panel['detail'] .= '</table><br/>';
			$panel['detail'] .= __('Install TopX plugin for more DS statistics', 'intropage');
		} else {
			$panel['detail'] = __('Waiting for data or you don\'t have permission for any device with this template.', 'intropage');
		}
	} else {
		$panel['detail'] = __('You don\'t have permissions to any hosts or there isn\'t any host with this template', 'intropage');
	}

	return $panel;
}

// ------------------------------------ busiest_load_detail  -----------------------------------------------------
/**
 * Detail-view renderer for the 'busiest_load' panel, showing an
 * expanded list of devices by system load. Called via the panel
 * definition's 'details_func' when the user opens the panel's detail
 * view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */
function busiest_load_detail(): array {
	global $config;

	$panel = [
		'name'   => __('Busiest 30 ucd/net Load (last hour)', 'intropage'),
		'alarm'  => 'grey',
		'detail' => '',
	];

	$console_access = get_console_access($_SESSION['sess_user_id']);

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['detail'] = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';

		if ($console_access) {
			$panel['detail'] .= '<a class="pic" href="' . $config['url_path'] . 'settings.php?tab=data">' . __('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['detail'] .= __('Ask admin to enable DS stats', 'intropage') . '</a>';
		}

		return ($panel);
	}

	$scope           = intropage_device_scope($_SESSION['sess_user_id']);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	$ds = db_fetch_row("SELECT id,name
		FROM data_template
		WHERE hash='9b82d44eb563027659683765f92c9757'");

	if (($allowed_devices !== false || $simple_perms) && is_array($ds) && cacti_sizeof($ds)) {
		$columns = " dtd.local_data_id AS ldid, concat(dtd.name_cache,' - ', dsh.rrd_name) AS name, dsh.average AS xvalue, dsh.peak AS xpeak ";

		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$query = " FROM data_template_data AS dtd
			LEFT JOIN data_source_stats_hourly AS dsh
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN data_local AS dl
			ON dl.id = dtd.local_data_id
			LEFT JOIN host as h on h.id = dl.host_id
			WHERE h.disabled != 'on'
			$q_host_cond
			AND dsh.average IS NOT NULL
			AND dtd.data_template_id = " . (int) $ds['id'] . '
			ORDER BY dsh.average DESC
			LIMIT 30';

		$avg    = db_fetch_cell('SELECT AVG(average)' . $query);
		$result = db_fetch_assoc("SELECT $columns $query");

		if (cacti_sizeof($result)) {
			$panel['detail'] = '<table class="cactiTable">' .
				'<tr class="tableHeader">' .
					'<th class="left">' . html_escape($ds['name']) . '</th>' .
					'<th class="right">' . __('Average', 'intropage') . '</th>' .
					'<th class="right">' . __('Peak', 'intropage') . '</th>' .
				'</tr>';

			$i = 0;

			foreach ($result as $row) {
				if ($console_access) {
					$graph_id = db_fetch_cell_prepared('SELECT DISTINCT(gti.local_graph_id)
						FROM graph_templates_item AS gti
						LEFT JOIN data_template_rrd AS dtr
						ON gti.task_item_id = dtr.id
						WHERE dtr.local_data_id = ?
						LIMIT 1',
						[$row['ldid']]);

					$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left"><a class="linkEditMain" href="' . html_escape($config['url_path'] . 'graphs.php?action=graph_edit&id=' . $graph_id) . '">' . html_escape($row['name']) . '</a></td>';
				} else {
					$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left">' . html_escape($row['name']) . '</td>';
				}

				$color = 'green';

				if ($row['xvalue'] > 1) {
					$color = 'red';
				} elseif ($row['xvalue'] > 0.5) {
					$color = 'yellow';
				}

				$panel['detail'] .= '<td class="right">' . round($row['xvalue'], 2) . ' <span class="inpa_sq color_' . $color . '"></td>';
				$panel['detail'] .= '<td class="right">' . round($row['xpeak'], 2) . '</td></tr>';

				$i++;
			}

			$panel['detail'] .= '<tr class="odd"><td>' . __('Average of all allowed DS', 'intropage') . '</td><td class="right" colspan="2">' . round($avg, 2) . '</td></tr>';
			$panel['detail'] .= '</table><br/>';
			$panel['detail'] .= __('Install TopX plugin for more DS statistics', 'intropage');
		} else {
			$panel['detail'] = __('Waiting for data or you don\'t have permission for any device with this template.', 'intropage');
		}
	} else {
		$panel['detail'] = __('You don\'t have permissions to any hosts or there isn\'t any host with this template', 'intropage');
	}

	return $panel;
}

// ------------------------------------ busiest hdd detail  -----------------------------------------------------
/**
 * Detail-view renderer for the 'busiest_hdd' panel, showing an
 * expanded list of devices by hard drive space used. Called via the
 * panel definition's 'details_func' when the user opens the panel's
 * detail view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */
function busiest_hdd_detail(): array {
	global $config;

	$panel = [
		'name'   => __('Busiest 30 Host MIB Hard Drive space (last hour)', 'intropage'),
		'alarm'  => 'grey',
		'detail' => '',
	];

	$console_access = get_console_access($_SESSION['sess_user_id']);

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['detail'] = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';

		if ($console_access) {
			$panel['detail'] .= '<a class="pic" href="' . $config['url_path'] . 'settings.php?tab=data">' . __('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['detail'] .= __('Ask admin to enable DS stats', 'intropage') . '</a>';
		}

		return ($panel);
	}

	$scope           = intropage_device_scope($_SESSION['sess_user_id']);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	$ds = db_fetch_row("SELECT id,name
		FROM data_template
		WHERE hash='d814fa3b79bd0f8933b6e0834d3f16d0'");

	if (($allowed_devices !== false || $simple_perms) && is_array($ds) && cacti_sizeof($ds)) {
		$columns = " name_cache AS name, dsh.local_data_id AS ldid,
			100*average/(SELECT average FROM data_source_stats_hourly WHERE local_data_id = ldid AND rrd_name='hdd_total' ) AS xvalue,
			100*peak/(SELECT peak FROM data_source_stats_hourly WHERE local_data_id = ldid AND rrd_name='hdd_total') AS xpeak ";

		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$query = " FROM data_template_data AS dtd
			LEFT JOIN data_source_stats_hourly AS dsh
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN data_local AS dl
			ON dl.id = dtd.local_data_id
			LEFT JOIN host as h on h.id = dl.host_id
			WHERE h.disabled != 'on'
			$q_host_cond
			AND dsh.rrd_name = 'hdd_used'
			AND dtd.data_template_id = " . (int) $ds['id'] . '
			ORDER BY xvalue DESC
			LIMIT 30';

		$result = db_fetch_assoc("SELECT $columns $query");

		// avg
		$columns = " dtd.local_data_id AS ldid,100*average/(SELECT average FROM data_source_stats_hourly WHERE local_data_id = ldid AND rrd_name='hdd_total' ) AS xvalue ";

		$query = " FROM data_template_data AS dtd
			LEFT JOIN data_source_stats_hourly AS dsh
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN data_local AS dl
			ON dl.id=dtd.local_data_id
			WHERE dsh.rrd_name = 'hdd_used'
			$q_host_cond
			AND dtd.data_template_id = " . (int) $ds['id'];

		$avg = busiest_rows_average(db_fetch_assoc('SELECT ' . $columns . ' ' . $query));

		if (cacti_sizeof($result)) {
			$panel['detail'] = '<table class="cactiTable">' .
				'<tr class="tableHeader">' .
					'<th class="left">' . html_escape($ds['name']) . '</th>' .
					'<th class="right">' . __('Average', 'intropage') . '</th>' .
					'<th class="right">' . __('Peak', 'intropage') . '</th>' .
				'</tr>';

			$i = 0;

			foreach ($result as $row) {
				if ($console_access) {
					$graph_id = db_fetch_cell_prepared('SELECT DISTINCT(gti.local_graph_id)
						FROM graph_templates_item AS gti
						LEFT JOIN data_template_rrd AS dtr
						ON gti.task_item_id = dtr.id
						WHERE dtr.local_data_id = ?
						LIMIT 1',
						[$row['ldid']]);

					$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left"><a style="white-space: overflow" class="linkEditMain" href="' . html_escape($config['url_path'] . 'graphs.php?action=graph_edit&id=' . $graph_id) . '">' . html_escape($row['name']) . '</a></td>';
				} else {
					$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left">' . html_escape($row['name']) . '</td>';
				}

				$color = 'green';

				if ($row['xvalue'] > 90) {
					$color = 'red';
				} elseif ($row['xvalue'] > 70) {
					$color = 'yellow';
				}

				$panel['detail'] .= '<td class="right">' . round($row['xvalue'], 2) . ' % <span class="inpa_sq color_' . $color . '"></td>';
				$panel['detail'] .= '<td class="right">' . round($row['xpeak'], 2) . ' %</td></tr>';

				$i++;
			}

			$panel['detail'] .= '<tr class="odd"><td>' . __('Average of all allowed DS', 'intropage') . '</td><td class="right" colspan="2">' . round($avg, 2) . ' %</td></tr>';
			$panel['detail'] .= '</table><br/>';
			$panel['detail'] .= __('Install TopX plugin for more DS statistics', 'intropage');
		} else {
			$panel['detail'] = __('Waiting for data or you don\'t have permission for any device with this template.', 'intropage');
		}
	} else {
		$panel['detail'] = __('You don\'t have permissions to any hosts or there isn\'t any host with this template', 'intropage');
	}

	return $panel;
}

// ------------------------------------ busiest uptime detail -----------------------------------------------------
/**
 * Detail-view renderer for the 'busiest_uptime' panel, showing an
 * expanded list of devices by uptime. Called via the panel
 * definition's 'details_func' when the user opens the panel's detail
 * view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */
function busiest_uptime_detail(): array {
	global $config;

	$panel = [
		'name'   => __('Busiest uptime', 'intropage'),
		'alarm'  => 'grey',
		'detail' => '',
	];

	$console_access = get_console_access($_SESSION['sess_user_id']);

	$scope           = intropage_device_scope($_SESSION['sess_user_id']);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	if ($allowed_devices !== false || $simple_perms) {
		$columns = ' id, description, snmp_sysUpTimeInstance';

		if (!$simple_perms) {
			$q_host_cond = 'AND id ' . $host_cond;
		}

		$query = " FROM host
			WHERE disabled != 'on'
			$q_host_cond
			AND snmp_version >= 1
			ORDER BY snmp_sysUpTimeInstance DESC
			LIMIT 30";

		$avg    = db_fetch_cell('SELECT AVG(snmp_sysUpTimeInstance)' . $query);
		$result = db_fetch_assoc("SELECT $columns $query");

		if (cacti_sizeof($result)) {
			$panel['detail'] = '<table class="cactiTable">' .
				'<tr class="tableHeader">' .
					'<th class="left">' . __('Host', 'intropage') . '</th>' .
					'<th class="right">' . __('Uptime', 'intropage') . '</th>' .
				'</tr>';

			$i = 0;

			foreach ($result as $row) {
				if ($console_access) {
					$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left"><a class="linkEditMain" href="' . html_escape($config['url_path'] . 'host.php?action=edit&id=' . $row['id']) . '">' . html_escape($row['description']) . '</a></td>';
				} else {
					$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left">' . html_escape($row['description']) . '</td>';
				}

				$panel['detail'] .= "<td class='right'>" . get_daysfromtime($row['snmp_sysUpTimeInstance'] / 100) . '</td></tr>';

				$i++;
			}

			$panel['detail'] .= '<tr class="odd"><td>' . __('Average of all allowed hosts', 'intropage') . '</td><td class="right">' . get_daysfromtime($avg / 100) . '</td></tr>';
			$panel['detail'] .= '</table>';
		} else {
			$panel['detail'] = __('Waiting for data or you don\'t have permission for any device', 'intropage');
		}
	} else {
		$panel['detail'] = __('You don\'t have permissions to any hosts', 'intropage');
	}

	return ($panel);
}

// ------------------------------------ busiest_traffic_detail  -----------------------------------------------------
/**
 * Detail-view renderer for the 'busiest_traffic' panel, showing an
 * expanded list of interfaces by in/out traffic. Called via the panel
 * definition's 'details_func' when the user opens the panel's detail
 * view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */
function busiest_traffic_detail(): array {
	global $config;

	$panel = [
		'name'   => __('Busiest traffic (in+out)', 'intropage'),
		'alarm'  => 'grey',
		'detail' => '',
	];

	$console_access = get_console_access($_SESSION['sess_user_id']);

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['detail'] = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';

		if ($console_access) {
			$panel['detail'] .= '<a class="pic" href="' . $config['url_path'] . 'settings.php?tab=data">' . __('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['detail'] .= __('Ask admin to enable DS stats', 'intropage') . '</a>';
		}

		return ($panel);
	}

	$intropage_mb = read_user_setting('intropage_mb', read_config_option('intropage_mb'), false, $_SESSION['sess_user_id']);

	$scope           = intropage_device_scope($_SESSION['sess_user_id']);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	$ds = db_fetch_row("SELECT id, name
		FROM data_template
		WHERE hash='6632e1e0b58a565c135d7ff90440c335'");

	if (($allowed_devices !== false || $simple_perms) && is_array($ds) && cacti_sizeof($ds)) {
		$columns = " name_cache AS name, dsh.local_data_id AS ldid,
			average + (SELECT average FROM data_source_stats_hourly WHERE local_data_id = ldid AND rrd_name='traffic_in' ) AS xvalue,
			peak + (SELECT peak FROM data_source_stats_hourly WHERE local_data_id = ldid AND rrd_name='traffic_in') AS xpeak ";

		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$query = " FROM data_template_data AS dtd
			LEFT JOIN data_source_stats_hourly AS dsh
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN data_local AS dl
			ON dl.id = dtd.local_data_id
			LEFT JOIN host as h on h.id = dl.host_id
			WHERE h.disabled != 'on'
			$q_host_cond
			AND dtd.data_template_id = " . (int) $ds['id'] . "
			AND rrd_name = 'traffic_out'
			ORDER BY xvalue DESC
			LIMIT 30";

		$result = db_fetch_assoc("SELECT $columns $query");

		$avg = busiest_traffic_average((int) $ds['id'], $q_host_cond);

		if (cacti_sizeof($result)) {
			$panel['detail'] = '<table class="cactiTable">' .
				'<tr class="tableHeader">' .
					'<th class="left">' . html_escape($ds['name']) . '</th>' .
					'<th class="right">' . __('Average', 'intropage') . '</th>' .
					'<th class="right">' . __('Peak', 'intropage') . '</th>' .
				'</tr>';

			$i = 0;

			foreach ($result as $row) {
				if ($console_access) {
					$graph_id = db_fetch_cell_prepared('SELECT DISTINCT(gti.local_graph_id)
						FROM graph_templates_item AS gti
						LEFT JOIN data_template_rrd AS dtr
						ON gti.task_item_id = dtr.id
						WHERE dtr.local_data_id = ?
						LIMIT 1',
						[$row['ldid']]);

					$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left"><a class="linkEditMain" href="' . html_escape($config['url_path'] . 'graphs.php?action=graph_edit&id=' . $graph_id) . '">' . html_escape($row['name']) . '</a></td>';
				} else {
					$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left">' . html_escape($row['name']) . '</td>';
				}

				if ($intropage_mb == 'b') {
					$row['xvalue'] *= 8;
					$row['xpeak'] *= 8;
					$units = 'b';
				} else {
					$units = 'B';
				}

				$panel['detail'] .= "<td class='right'>" . human_readable($row['xvalue'], false) . $units . '</td>';
				$panel['detail'] .= "<td class='right'>" . human_readable($row['xpeak'], false) . $units . '</td></tr>';

				$i++;
			}

			if ($intropage_mb == 'b') {
				$avg *= 8;
			}

			$panel['detail'] .= '<tr class="odd"><td>' . __('Average of all allowed DS', 'intropage') . '</td><td class="right" colspan="2">' . human_readable($avg, false) . ($units ?? '') . '</td></tr>';
			$panel['detail'] .= '</table>';
		} else {
			$panel['detail'] = __('Waiting for data or you don\'t have permission for any device with this template.', 'intropage');
		}
	} else {
		$panel['detail'] = __('You don\'t have permissions to any hosts or there isn\'t any host with this template', 'intropage');
	}

	return ($panel);
}

// ------------------------------------ busiest_traffic_error_detail  -----------------------------------------------------
/**
 * Detail-view renderer for the 'busiest_interface_error' panel, showing
 * an expanded list of interfaces by error/discard count. Called via
 * the panel definition's 'details_func' when the user opens the
 * panel's detail view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */
function busiest_interface_error_detail(): array {
	global $config;

	$panel = [
		'name'   => __('Busiest Interface error', 'intropage'),
		'alarm'  => 'grey',
		'detail' => '',
	];

	$console_access = get_console_access($_SESSION['sess_user_id']);

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['detail'] = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';

		if ($console_access) {
			$panel['detail'] .= '<a class="pic" href="' . $config['url_path'] . 'settings.php?tab=data">' . __('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['detail'] .= __('Ask admin to enable DS stats', 'intropage') . '</a>';
		}

		return ($panel);
	}

	$scope           = intropage_device_scope($_SESSION['sess_user_id']);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	$ds = db_fetch_row("SELECT id, name
		FROM data_template
		WHERE hash='36335cd98633963a575b70639cd2fdad'");

	if (($allowed_devices !== false || $simple_perms) && is_array($ds) && cacti_sizeof($ds)) {
		$columns = " dtd.local_data_id AS ldid, concat(dtd.name_cache,' - ', dsh.rrd_name) AS name, dsh.average AS xvalue, dsh.peak AS xpeak ";

		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$query = " FROM data_template_data AS dtd
			LEFT JOIN data_source_stats_hourly AS dsh
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN data_local AS dl
			ON dl.id=dtd.local_data_id
			LEFT JOIN host as h on h.id = dl.host_id
			WHERE h.disabled != 'on'
			$q_host_cond
			AND dtd.data_template_id = " . (int) $ds['id'] . '
			AND dsh.average IS NOT NULL
			ORDER BY dsh.average DESC
			LIMIT 30';

		$result = db_fetch_assoc("SELECT $columns $query");

		$avg = busiest_error_average((int) $ds['id'], $q_host_cond);

		if (cacti_sizeof($result)) {
			$panel['detail'] = '<table class="cactiTable">' .
				'<tr class="tableHeader">' .
					'<th class="left">' . html_escape($ds['name']) . '</th>' .
					'<th class="right">' . __('Average', 'intropage') . '</th>' .
					'<th class="right">' . __('Peak', 'intropage') . '</th>' .
				'</tr>';

			$i = 0;

			foreach ($result as $row) {
				if ($console_access) {
					$graph_id = db_fetch_cell_prepared('SELECT DISTINCT(gti.local_graph_id)
						FROM graph_templates_item AS gti
						LEFT JOIN data_template_rrd AS dtr
						ON gti.task_item_id = dtr.id
						WHERE dtr.local_data_id = ?
						LIMIT 1',
						[$row['ldid']]);

					$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left"><a class="linkEditMain" href="' . html_escape($config['url_path'] . 'graphs.php?action=graph_edit&id=' . $graph_id) . '">' . html_escape($row['name']) . '</a></td>';
				} else {
					$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left">' . html_escape($row['name']) . '</td>';
				}

				$color = 'green';

				if ($row['xvalue'] > 20) {
					$color = 'red';
				} elseif ($row['xvalue'] > 0) {
					$color = 'yellow';
				}

				$panel['detail'] .= '<td class="right">' . human_readable($row['xvalue']) . ' Err/Discard <span class="inpa_sq color_' . $color . '"></td>';
				$panel['detail'] .= '<td class="right">' . human_readable($row['xpeak']) . ' Err/Discard</td></tr>';

				$i++;
			}

			$panel['detail'] .= '<tr class="odd"><td>' . __('Average of all allowed DS', 'intropage') . '</td><td class="right" colspan="2">' . human_readable($avg) . ' Err/Discard</td></tr>';
			$panel['detail'] .= '</table>';
		} else {
			$panel['detail'] = __('Waiting for data or you don\'t have permission for any device with this template.', 'intropage');
		}
	} else {
		$panel['detail'] = __('You don\'t have permissions to any hosts or there isn\'t any host with this template', 'intropage');
	}

	return ($panel);
}

// ------------------------------------ busiest_traffic_utilization_detail-----------------------------------------------
/**
 * Detail-view renderer for the 'busiest_interface_utilization' panel,
 * showing an expanded list of ports by interface utilization. Called
 * via the panel definition's 'details_func' when the user opens the
 * panel's detail view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */
function busiest_interface_util_detail(): array {
	global $config;

	$panel = [
		'name'   => __('Busiest interface utilization', 'intropage'),
		'alarm'  => 'grey',
		'detail' => '',
	];

	include_once($config['base_path'] . '/lib/api_data_source.php');

	$console_access = get_console_access($_SESSION['sess_user_id']);

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['detail'] = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';

		if ($console_access) {
			$panel['detail'] .= '<a class="pic" href="' . $config['url_path'] . 'settings.php?tab=data">' . __('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['detail'] .= __('Ask admin to enable DS stats', 'intropage') . '</a>';
		}

		return ($panel);
	}

	$scope           = intropage_device_scope($_SESSION['sess_user_id']);
	$simple_perms    = $scope['simple'];
	$allowed_devices = $scope['allowed'];
	$q_host_cond     = '';

	if (!$simple_perms) {
		$host_cond = 'IN (' . $allowed_devices . ')';
	}

	$ds = db_fetch_row("SELECT id,name
		FROM data_template
		WHERE hash='6632e1e0b58a565c135d7ff90440c335'");

	if (($allowed_devices !== false || $simple_perms) && is_array($ds) && cacti_sizeof($ds)) {
		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$result = db_fetch_assoc("SELECT dsh.local_data_id, rrd_name, value,
			dl.host_id AS `host_id`, dl.snmp_query_id AS `snmp_query_id`, dl.snmp_index AS `snmp_index`
			FROM data_source_stats_hourly_cache AS dsh
			LEFT JOIN data_local AS dl
			ON dl.id = dsh.local_data_id
			LEFT JOIN data_template_data AS dtd
			ON dtd.local_data_id = dsh.local_data_id
			LEFT JOIN host as h on h.id = dl.host_id
			WHERE h.disabled != 'on'
			$q_host_cond
			AND dtd.data_template_id = " . (int) $ds['id'] . '
			AND value > 0
			AND time > date_sub(now(), INTERVAL 5 MINUTE)
			ORDER BY value DESC');

		$perc = busiest_interface_percentages(is_array($result) ? $result : []);

		if (cacti_sizeof($perc)) {
			arsort($perc, SORT_NUMERIC);

			$panel['detail'] = '<table class="cactiTable">' .
				'<tr class="tableHeader">' .
					'<th class="left">' . html_escape($ds['name']) . '</th>' .
					'<th class="right">' . __('Direction', 'intropage') . '</th>' .
					'<th class="right">%</th>' .
				'</tr>';

			$i = 0;

			foreach ($perc as $key => $value) {
				[$real_key,$direction] = explode('-', $key);

				$gdata = db_fetch_row_prepared('SELECT DISTINCT(gti.local_graph_id) AS graph_id, name_cache
					FROM graph_templates_item AS gti
					LEFT JOIN data_template_rrd AS dtr
					ON gti.task_item_id = dtr.id
					LEFT JOIN data_template_data AS dtd
					ON dtr.local_data_id = dtd.local_data_id
					WHERE dtd.local_data_id = ?
					LIMIT 1',
					[$real_key]);

				$color = 'green';

				if ($value > 90) {
					$color = 'red';
				} elseif ($value > 60) {
					$color = 'yellow';
				}

				$panel['detail'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '"><td class="left"><i class="fas fa-chart-area bus_graph" bus_id="' . ($gdata['graph_id'] ?? '') . '"></i>';
				$panel['detail'] .= html_escape($gdata['name_cache'] ?? '') . '</td>';
				$panel['detail'] .= '<td>' . ($direction == 'traffic_in' ? 'In' : 'Out') . '</td>';
				$panel['detail'] .= '<td class="right">' . $value . '<span class="inpa_sq color_' . $color . '"></td>';

				$i++;

				if ($i > 30) {
					break;
				}
			}

			$panel['detail'] .= '<tr><td colspan="2">' . __('Time interval last 5 minutes', 'intropage') . '</td></tr>';
			$panel['detail'] .= '</table>';
		} else {
			$panel['detail'] = __('Waiting for data or you don\'t have permission for any device with this template.', 'intropage');
		}
	} else {
		$panel['detail'] = __('You don\'t have permissions to any hosts or there isn\'t any host with this template', 'intropage');
	}

	return ($panel);
}
