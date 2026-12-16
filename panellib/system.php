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
 * Registers the 'system' panel category and its 'Information',
 * 'Administrative Alerts', 'Boost Statistics', 'Boost History', '24
 * Hour Extremes', and 'CPU Utilization' panels with the panel library.
 * Called from initialize_panel_library() while building the full set
 * of available dashboard panels.
 *
 * @return array The panel definitions provided by this file, keyed by
 *               panel id.
 *
 * @global array $registry Populated here with this file's 'system'
 *                         category metadata.
 */
function register_system(): array {
	global $registry;

	$registry['system'] = [
		'name'        => __('System Panels', 'intropage'),
		'description' => __('Panels that provide information about Cacti system performance.', 'intropage')
	];

	$panels = [
		'info' => [
			'name'         => __('Information', 'intropage'),
			'description'  => __('Various system information about the Cacti system itself.', 'intropage'),
			'class'        => 'system',
			'level'        => PANEL_SYSTEM,
			'refresh'      => 86400,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 5,
			'alarm'        => 'grey',
			'requires'     => false,
			'update_func'  => 'info',
			'details_func' => false,
			'trends_func'  => false
		],
		'admin_alert' => [
			'name'         => __('Administrative Alerts', 'intropage'),
			'description'  => __('Extra admin notify panel for all users', 'intropage'),
			'class'        => 'system',
			'level'        => PANEL_SYSTEM,
			'refresh'      => 3600,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 99,
			'alarm'        => 'red',
			'requires'     => false,
			'update_func'  => 'admin_alert',
			'details_func' => false,
			'trends_func'  => false
		],
		'boost' => [
			'name'         => __('Boost Statistics', 'intropage'),
			'description'  => __('Information about Cacti\'s performance boost process.', 'intropage'),
			'class'        => 'system',
			'level'        => PANEL_SYSTEM,
			'refresh'      => 900,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 47,
			'alarm'        => 'green',
			'requires'     => false,
			'update_func'  => 'boost',
			'details_func' => false,
			'trends_func'  => false
		],
		'boost_history' => [
			'name'         => __('Boost History', 'intropage'),
			'description'  => __('Information about boost process history.', 'intropage'),
			'class'        => 'system',
			'level'        => PANEL_SYSTEM,
			'refresh'      => 300,
			'trefresh'     => read_config_option('poller_interval'),
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 48,
			'alarm'        => 'grey',
			'requires'     => false,
			'update_func'  => 'boost_history',
			'details_func' => false,
			'trends_func'  => 'boost_history_trend'
		],
		'extrem' => [
			'name'         => __('24 Hour Extremes', 'intropage'),
			'description'  => __('Table with 24 hours of Polling Extremes (longest poller run, down hosts)', 'intropage'),
			'class'        => 'system',
			'level'        => PANEL_USER,
			'refresh'      => 900,
			'trefresh'     => read_config_option('poller_interval'),
			'force'        => true,
			'width'        => 'half-panel',
			'height'       => 'normal',
			'height_fixed' => false,
			'priority'     => 78,
			'alarm'        => 'grey',
			'requires'     => 'thold',
			'update_func'  => 'extrem',
			'details_func' => 'extrem_detail',
			'trends_func'  => 'extrem_trend'
		],
		'cpuload' => [
			'name'         => __('CPU Utilization', 'intropage'),
			'description'  => __('CPU utilization Graph (only Linux).', 'intropage'),
			'class'        => 'system',
			'level'        => PANEL_SYSTEM,
			'refresh'      => 900,
			'trefresh'     => read_config_option('poller_interval'),
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 59,
			'alarm'        => 'grey',
			'requires'     => false,
			'update_func'  => 'cpuload',
			'details_func' => false,
			'trends_func'  => 'cpuload_trend'
		]
	];

	return $panels;
}

/**
 * Trend-collection function for the 'cpuload' panel: records a
 * snapshot of the server's current CPU load average (Linux only) into
 * plugin_intropage_trends. Called from intropage_gather_stats() via
 * the panel definition's 'trends_func'.
 *
 * @return void
 */
function cpuload_trend(): void {
	if (!stristr(PHP_OS, 'win')) {
		$load = sys_getloadavg();

		if ($load !== false) {
			$load[0] = round($load[0], 2);

			db_execute_prepared("REPLACE INTO plugin_intropage_trends
				(name, value, user_id)
				VALUES ('cpuload', ?, 0)",
				[$load[0]]);
		}
	}
}

// ------------------------------------ cpuload -----------------------------------------------------
/**
 * Data-update function for the 'cpuload' panel: renders a time-series
 * graph of the server's CPU load average over the panel's configured
 * timespan (Linux only). Called from
 * intropage_gather_stats()/get_panel() via the panel definition's
 * 'update_func'.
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
function cpuload($panel, $user_id, $timespan = 0): void {
	global $config;

	$panel['alarm'] = 'green';

	/** @var array{line: array<string, mixed>} $graph */
	$graph =  [
		'line' => [
			'title'  => __('CPU Load: ', 'intropage'),
			'label1' => [],
			'data1'  => [],
		],
	];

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

	if (stristr(PHP_OS, 'win')) {
		$panel['data'] = __('This function is not implemented on Windows platforms', 'intropage');
		unset($graph);
	} else {
		$seconds = floor($timespan / 60);

		$rows = db_fetch_assoc_prepared("SELECT cur_timestamp AS `date`, AVG(value) AS average, MAX(value) AS max
			FROM plugin_intropage_trends
			WHERE cur_timestamp > date_sub(NOW(), INTERVAL ? SECOND)
			AND name = 'cpuload'
			GROUP BY UNIX_TIMESTAMP(cur_timestamp) DIV $seconds
			ORDER BY cur_timestamp ASC",
			[$timespan]);

		if (cacti_sizeof($rows)) {
			$graph['line']['title1'] = __('Avg CPU', 'intropage');
			$graph['line']['title2'] = __('Max CPU', 'intropage');
			$graph['line']['title3'] = __('24h AVG', 'intropage');

			$graph['line']['unit1']['title'] = '%';

			$avg = db_fetch_cell("SELECT avg(value)
				FROM plugin_intropage_trends
				WHERE cur_timestamp > date_sub(NOW(), INTERVAL 24 HOUR)
				AND name = 'cpuload'");

			$avg = round($avg, 2);

			foreach ($rows as $row) {
				$graph['line']['label1'][] = $row['date'];
				$graph['line']['data1'][]  = round($row['average'], 2);
				$graph['line']['data2'][]  = round($row['max'], 2);
				$graph['line']['data3'][]  = $avg;
			}

			$panel['data'] = intropage_prepare_graph($graph, $user_id);
		} else {
			unset($graph);

			$panel['data'] = __('Waiting for data', 'intropage');
		}
	}

	save_panel_result($panel, $user_id);
}

// ------------------------- info-------------------------
/**
 * Data-update function for the 'info' panel: displays static system
 * information about the Cacti installation (e.g. version, PHP/database
 * versions, OS). Called from intropage_gather_stats()/get_panel() via
 * the panel definition's 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to save the result.
 *
 * @return void
 */
function info($panel, $user_id): void {
	global $config, $poller_options;

	$xdata = '';

	$panel['alarm'] = 'green';

	$panel['data'] .= '<table class="cactiTable inpa_fixed">';

	$panel['data'] .= '<tr><td>' . __('Cacti Version: ', 'intropage') . CACTI_VERSION . '</td></tr>';

	if ($poller_options[read_config_option('poller_type')] == 'spine' && file_exists(read_config_option('path_spine')) && (function_exists('is_executable')) && (is_executable(read_config_option('path_spine')))) {
		$spine_version = 'SPINE';

		exec(cacti_escapeshellcmd(read_config_option('path_spine')) . ' --version', $out_array);

		if (cacti_sizeof($out_array)) {
			$spine_version = $out_array[0];
		}

		$panel['data'] .= '<tr><td>' . __('Poller Type:', 'intropage') . ' <a class="linkEditMain" href="' . html_escape($config['url_path'] . 'settings.php?tab=poller') . '">' . __('Spine', 'intropage') . '</a></td></tr>';

		$panel['data'] .= '<tr><td>' . __('Spine version: ', 'intropage') . html_escape($spine_version) . '<br/></td></tr>';

		if (strpos($spine_version, CACTI_VERSION) === false) {
			$panel['data'] .= '<tr><td>' . __('You are using incorrect spine version!', 'intropage') . '<span class="inpa_sq color_red"></span></td></tr>';
			$panel['alarm'] = 'red';
		}
	} else {
		$panel['data'] .= '<tr><td>' . __('Poller Type: ', 'intropage') . ' <a class="linkEditMain" href="' . html_escape($config['url_path'] . 'settings.php?tab=poller') . '">' . $poller_options[read_config_option('poller_type')] . '</a><br/></td></tr>';
	}

	if (function_exists('php_uname')) {
		$xdata = php_uname();
	} else {
		$xdata .= PHP_OS;
	}

	$xdata = html_escape($xdata);

	$panel['data'] .= '<tr><td class="inpa_loglines" title="' . $xdata . '"><br/>' . __('Running on: ', 'intropage') . $xdata . '</td></tr>';

	$panel['data'] .= '</table>';

	save_panel_result($panel, $user_id);
}

// ---------------------------admin alert--------------------
/**
 * Data-update function for the 'admin_alert' panel: displays a
 * configured administrative notification message to all users. Called
 * from intropage_gather_stats()/get_panel() via the panel definition's
 * 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to save the result.
 *
 * @return void
 */
function admin_alert($panel, $user_id): void {
	global $config;

	$panel['data'] .= '<div title="' . html_escape(read_config_option('intropage_admin_alert')) . '">' . html_escape(read_config_option('intropage_admin_alert')) . '</div>';

	save_panel_result($panel, $user_id);
}

/**
 * Returns the combined data size in bytes of the Boost output table and its
 * archive tables. The tables come and go while Boost renames them, so the
 * sum is zero rather than empty when none exists at that moment.
 *
 * @return int The total data_length of the Boost tables, in bytes.
 */
function boost_table_size(): int {
	return (int) db_fetch_cell("SELECT IFNULL(SUM(data_length), 0)
		FROM INFORMATION_SCHEMA.TABLES
		WHERE table_schema = SCHEMA()
		AND (table_name LIKE 'poller_output_boost_arch_%' OR table_name = 'poller_output_boost')");
}

/**
 * Trend-collection function for the 'boost_history' panel: records a
 * snapshot of Boost plugin processing statistics (e.g. pending item
 * count) into plugin_intropage_trends. Called from
 * intropage_gather_stats() via the panel definition's 'trends_func'.
 *
 * @return void
 */
function boost_history_trend(): void {
	db_execute_prepared('INSERT INTO plugin_intropage_trends
		(name, value, user_id)
		VALUES ("boost_mem_size", ?, 0)',
		[boost_table_size()]);

	$boost_table_status = db_fetch_assoc("SELECT *
		FROM INFORMATION_SCHEMA.TABLES WHERE table_schema=SCHEMA()
		AND (table_name LIKE 'poller_output_boost_arch_%' OR table_name LIKE 'poller_output_boost')");

	$pending_records = 0;
	$arch_records    = 0;

	if (cacti_sizeof($boost_table_status)) {
		foreach ($boost_table_status as $table) {
			if ($table['TABLE_NAME'] == 'poller_output_boost') {
				$pending_records += $table['TABLE_ROWS'];
			} else {
				$arch_records += $table['TABLE_ROWS'];
			}
		}
	}

	db_execute_prepared('INSERT INTO plugin_intropage_trends
		(name, value, user_id)
		VALUES ("boost_pending", ?, 0)',
		[$pending_records]);
}

/**
 * Data-update function for the 'boost_history' panel: renders a
 * time-series graph of Boost processing history over the panel's
 * configured timespan from the recorded trend snapshots. Called from
 * intropage_gather_stats()/get_panel() via the panel definition's
 * 'update_func'.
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
function boost_history($panel, $user_id, $timespan = 0): void {
	global $config;

	$panel['alarm'] = 'green';

	/** @var array{line: array<string, mixed>} $graph */
	$graph =  [
		'line' => [
			'title'  => __('Boost history: ', 'intropage'),
			'label1' => [],
			'data1'  => [],
			'label2' => [],
			'data2'  => [],
		],
	];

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
		AND name = 'boost_mem_size'
		ORDER BY cur_timestamp ASC",
		[$timespan]);

	if (cacti_sizeof($rows)) {
		$graph['line']['title1']         = __('Mem ', 'intropage');
		$graph['line']['unit1']['title'] = 'Used mem [KB]';

		foreach ($rows as $row) {
			$graph['line']['label1'][] = $row['date'];
			$graph['line']['data1'][]  = (float) $row['value'] / 1024;
		}

		$rows = db_fetch_assoc_prepared("SELECT cur_timestamp AS `date`, value
			FROM plugin_intropage_trends
			WHERE cur_timestamp > date_sub(NOW(), INTERVAL ? SECOND)
			AND name = 'boost_pending'
			ORDER BY cur_timestamp ASC",
			[$timespan]);

		if (cacti_sizeof($rows)) {
			$graph['line']['title2']         = __('Pending records ', 'intropage');
			$graph['line']['unit2']['title'] = 'Records';

			foreach ($rows as $row) {
				$graph['line']['label2'][] = $row['date'];
				$graph['line']['data2'][]  = (float) $row['value'];
			}
		} else {
			unset($graph['line']['label2']);
			unset($graph['line']['data2']);
			unset($graph['line']['title2']);
			unset($graph['line']['unit2']);
		}

		$panel['data'] = intropage_prepare_graph($graph, $user_id);
	} else {
		unset($graph);
		$panel['data'] = __('Waiting for data', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

// --------------------------------boost--------------------------------
/**
 * Data-update function for the 'boost' panel: summarizes the current
 * Boost plugin queue/processing state (e.g. items pending, memory
 * usage). Called from intropage_gather_stats()/get_panel() via the
 * panel definition's 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to save the result.
 *
 * @return void
 */
function boost($panel, $user_id): void {
	global $config, $boost_refresh_interval, $boost_max_runtime;

	$panel['alarm'] = 'green';

	// from lib/boost.php
	$rrd_updates     = read_config_option('boost_rrd_update_enable', true);
	$last_run_time   = read_config_option('boost_last_run_time', true);
	$next_run_time   = read_config_option('boost_next_run_time', true);
	$max_records     = read_config_option('boost_rrd_update_max_records', true);
	$max_runtime     = read_config_option('boost_rrd_update_max_runtime', true);
	$update_int      = read_config_option('boost_rrd_update_interval', true);
	$peak_memory     = read_config_option('boost_peak_memory', true);
	$parallel        = read_config_option('boost_parallel', true);
	$detail_stats    = read_config_option('stats_detail_boost', true);

	// get the boost table status
	$boost_table_status = db_fetch_assoc("SELECT *
		FROM INFORMATION_SCHEMA.TABLES WHERE table_schema=SCHEMA()
		AND (table_name LIKE 'poller_output_boost_arch_%' OR table_name LIKE 'poller_output_boost')");

	$pending_records = 0;
	$arch_records    = 0;
	$data_length     = 0;
	$engine          = '';
	$max_data_length = 0;
	$total_records   = 0;

	if (cacti_sizeof($boost_table_status)) {
		foreach ($boost_table_status as $table) {
			if ($table['TABLE_NAME'] == 'poller_output_boost') {
				$pending_records += $table['TABLE_ROWS'];
			} else {
				$arch_records += $table['TABLE_ROWS'];
			}

			$data_length    += $table['DATA_LENGTH'];
			$data_length    += $table['INDEX_LENGTH'];
			$engine          = $table['ENGINE'];
			$max_data_length = $table['MAX_DATA_LENGTH'];
		}
	}

	$total_records  = $pending_records + $arch_records;
	$avg_row_length = ($total_records ? intval($data_length / $total_records) : 0);

	$boost_status = read_config_option('boost_poller_status', true);

	if ($boost_status != '') {
		$boost_status_array = explode(':', $boost_status);

		if (isset($boost_status_array[1])) {
			$boost_status_date = $boost_status_array[1];
		} else {
			$boost_status_date = null;
		}

		if (substr_count($boost_status_array[0], 'complete')) {
			$boost_status_text = __('Idle', 'intropage');
		} elseif (substr_count($boost_status_array[0], 'running')) {
			$boost_status_text = __('Running', 'intropage');
		} elseif (substr_count($boost_status_array[0], 'overrun')) {
			$boost_status_text = __('Overrun Warning', 'intropage');
			$panel['alarm']    = 'red';
		} elseif (substr_count($boost_status_array[0], 'timeout')) {
			$boost_status_text = __('Timed Out', 'intropage');
			$panel['alarm']    = 'red';
		} else {
			$boost_status_text = __('Other', 'intropage');
		}
	} else {
		$boost_status_text = __('Never Run', 'intropage');
		$boost_status_date = '';
	}

	$panel['data'] = '<table class="cactiTable">';

	$stats_boost = read_config_option('stats_boost', true);

	if ($stats_boost != '') {
		$stats_boost_array = explode(' ', $stats_boost);

		$stats_duration          = explode(':', $stats_boost_array[0]);
		$boost_last_run_duration = $stats_duration[1];

		$stats_rrds         = explode(':', $stats_boost_array[1]);
		$boost_rrds_updated = $stats_rrds[1];
	} else {
		$boost_last_run_duration = '';
		$boost_rrds_updated      = '';
	}

	$panel['data'] .= '<tr><td>' . __('Boost Status is: %s', $rrd_updates == '' ? __('Disabled', 'intropage') : $boost_status_text, 'intropage') . '</td></tr>';

	$panel['data'] .= '<tr><td><hr></td></tr>';

	$panel['data'] .= '<tr><td>' . __('Processes/Frequency: %s / %s', number_format_i18n($parallel, -1), $rrd_updates == '' ? __('N/A', 'intropage') : $boost_refresh_interval[$update_int], 'intropage') . '</td></tr>';

	$panel['data'] .= '<tr><td>' . __('Pending Records Threshold: %s', number_format_i18n($max_records, -1), 'intropage') . '</td></tr>';

	if (is_numeric($next_run_time)) {
		$next_run_time = date('Y-m-d H:i:s', (int) $next_run_time);
	}

	$panel['data'] .= '<tr><td>' . __('Approximate Next Start Time: %s', $next_run_time, 'intropage') . '</td></tr>';

	$panel['data'] .= '<tr><td>' . __('Pending/Archived Records: %s / %s', number_format_i18n($pending_records, -1), number_format_i18n($arch_records, -1), 'intropage') . '</td></tr>';

	// over 95% of the threshold is red, over 90% yellow
	if ($total_records > ($max_records - ($max_records / 20)) && $panel['alarm'] == 'green') {
		$panel['alarm'] = 'red';
	} elseif ($total_records > ($max_records - ($max_records / 10)) && $panel['alarm'] == 'green') {
		$panel['alarm'] = 'yellow';
	}

	$data_length = boost_table_size();

	$panel['data'] .= '<tr><td><hr></td></tr>';

	// tell the user how big the table is
	$panel['data'] .= '<tr><td>' . __('Current Boost Table(s) Size: %s', human_filesize($data_length), 'intropage') . '</td></tr>';

	// tell the user about the average size/record
	$panel['data'] .= '<tr><td>' . __('Avg Bytes/Record: %s', human_filesize($avg_row_length), 'intropage') . '</td></tr>';

	if (is_numeric($boost_last_run_duration)) {
		$lastduration = $boost_last_run_duration . ' s';
	} else {
		$lastduration = __('N/A', 'intropage');
	}

	$panel['data'] .= '<tr><td><hr></td></tr>';

	$panel['data'] .= '<tr><td>' . __('Last run duration/updates: %s / %s', $lastduration, $boost_rrds_updated != '' ? number_format_i18n($boost_rrds_updated, -1) : '-', 'intropage') . '</td></tr>';

	$panel['data'] .= '</table>';

	save_panel_result($panel, $user_id);
}

/**
 * Trend-collection function for the 'extrem' panel: records a snapshot
 * of 24-hour polling extremes (e.g. longest poller run time, down host
 * counts) into plugin_intropage_trends. Called from
 * intropage_gather_stats() via the panel definition's 'trends_func'.
 *
 * @return void
 */
function extrem_trend(): void {
	// update in poller
	$users = get_user_list();

	foreach ($users as $user) {
		if (is_panel_allowed('extrem', $user['id'])) {
			['simple' => $simple_perms, 'allowed' => $allowed_devices, 'cond' => $q_host_cond] = intropage_device_filter($user['id'], 'WHERE id');

			if ($allowed_devices !== false || $simple_perms) {
				$count = db_fetch_cell("SELECT SUM(failed_polls)
					FROM host
					$q_host_cond");

				db_execute_prepared('INSERT INTO plugin_intropage_trends
					(name, value, user_id)
					VALUES (?, ?, ?)',
					['failed_polls', $count, $user['id']]);

				if (db_table_exists('host_errors')) {
					// host_errors keys its rows by host_id
					$error_cond = $simple_perms ? '' : 'WHERE host_id IN (' . $allowed_devices . ')';

					$count = db_fetch_cell("SELECT SUM(errors)
						FROM host_errors
						$error_cond");

					db_execute_prepared('INSERT INTO plugin_intropage_trends
						(name, value, user_id)
						VALUES (?, ?, ?)',
						['host_errors', $count, $user['id']]);
				}
			}
		}
	}
}

// ------------------------------------ extrem -----------------------------------------------------
/**
 * Data-update function for the 'extrem' panel: renders a table of the
 * last 24 hours' polling extremes (longest poller runs, down host
 * events) from the recorded trend snapshots. Called from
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
function extrem($panel, $user_id): void {
	global $config;

	$lines = get_panel_lines_count($panel['height'], $user_id);

	$poller_interval = (int) read_config_option('poller_interval');

	if ($poller_interval <= 0) {
		$poller_interval = 300;
	}

	$panel['alarm'] = 'grey';

	$columns    = [];
	$data       = [];
	$fin_data   = [];

	$console_access = get_console_access($user_id);

	if ($console_access) {
		$columns['poller'] = __('Poller Run', 'intropage');

		$data = db_fetch_assoc("SELECT date_format(time(cur_timestamp),'%H:%i') AS `date`,
			substring(value,instr(value,':')+1) AS xvalue
			FROM plugin_intropage_trends
			WHERE name='poller'
			AND cur_timestamp > date_sub(now(),interval 1 day)
			ORDER BY xvalue desc, cur_timestamp
			LIMIT $lines");

		if (cacti_sizeof($data)) {
			foreach ($data as $key => $row) {
				if (($row['xvalue'] / $poller_interval) > 0.9) {
					$color = 'red';
				} elseif (($row['xvalue'] / $poller_interval) > 0.7) {
					$color = 'yellow';
				} else {
					$color = 'green';
				}

				$fin_data[$key]['poller'] = $row['date'] . ' ' . $row['xvalue'] . 's <span class="inpa_sq color_' . $color . '"></span>';
			}
		}
	}

	// max host down
	$columns['down'] = __('Down Hosts', 'intropage');

	$data = db_fetch_assoc_prepared("SELECT date_format(time(cur_timestamp),'%H:%i') AS `date`, value
		FROM plugin_intropage_trends
		WHERE name='host_down'
		AND user_id = ?
		AND cur_timestamp > date_sub(now(),interval 1 day)
		ORDER BY value desc,cur_timestamp
		LIMIT $lines",
		[$user_id]);

	if (cacti_sizeof($data)) {
		foreach ($data as $key => $row) {
			if ($row['value'] > 0) {
				$color = 'red';
			} else {
				$color = 'green';
			}

			$fin_data[$key]['down'] = $row['date'] . ' ' . $row['value'] . ' <span class="inpa_sq color_' . $color . '"></span>';
		}
	}

	// max thold trig
	if (api_plugin_is_enabled('thold')) {
		$columns['thold'] = __('Triggered', 'intropage');

		$data = db_fetch_assoc_prepared("SELECT date_format(time(cur_timestamp),'%H:%i') AS `date`, value
			FROM plugin_intropage_trends
			WHERE name='thold_trig'
			AND user_id = ?
			AND cur_timestamp > date_sub(now(),interval 1 day)
			ORDER BY value desc,cur_timestamp
			LIMIT $lines",
			[$user_id]);

		if (cacti_sizeof($data)) {
			foreach ($data as $key => $row) {
				if ($row['value'] > 0) {
					$color = 'red';
				} else {
					$color = 'green';
				}

				$fin_data[$key]['thold'] = $row['date'] . ' ' . $row['value'] . ' <span class="inpa_sq color_' . $color . '"></span>';
			}
		}
	}

	// poller output items
	if ($console_access) {
		$columns['pout'] = __('Poller out. itms', 'intropage');

		$data = db_fetch_assoc("SELECT date_format(time(cur_timestamp),'%H:%i') AS `date`, value
			FROM plugin_intropage_trends
			WHERE name='poller_output'
			AND cur_timestamp > date_sub(now(),interval 1 day)
			ORDER BY value desc,cur_timestamp
			LIMIT $lines");

		if (cacti_sizeof($data)) {
			foreach ($data as $key => $row) {
				if ($row['value'] > 0) {
					$color = 'red';
				} else {
					$color = 'green';
				}

				$fin_data[$key]['pout'] = $row['date'] . ' ' . $row['value'] . ' <span class="inpa_sq color_' . $color . '"></span>';
			}
		}
	}

	// failed polls
	if ($console_access) {
		$columns['failed'] = __('Failed', 'intropage');

		$data = db_fetch_assoc_prepared("SELECT date_format(time(cur_timestamp),'%H:%i') AS `date`, value
			FROM plugin_intropage_trends
			WHERE name = 'failed_polls'
			AND user_id = ?
			AND cur_timestamp > date_sub(now(), interval 1 day)
			ORDER BY value desc, cur_timestamp
			LIMIT $lines",
			[$user_id]);

		if (cacti_sizeof($data)) {
			foreach ($data as $key => $row) {
				$fin_data[$key]['failed'] = $row['date'] . ' ' . $row['value'];
			}
		}
	}

	// host poller errros
	if (db_table_exists('host_errors')) {
		if ($console_access) {
			$columns['herrors'] = __('Host errors', 'intropage');

			$data = db_fetch_assoc_prepared("SELECT date_format(time(cur_timestamp),'%H:%i') AS `date`, value
				FROM plugin_intropage_trends
				WHERE name = 'host_errors'
				AND user_id = ?
				AND cur_timestamp > date_sub(now(), interval 1 day)
				ORDER BY value desc, cur_timestamp
				LIMIT $lines",
				[$user_id]);

			if (cacti_sizeof($data)) {
				foreach ($data as $key => $row) {
					if ($row['value'] > 0) {
						$color = 'red';
					} else {
						$color = 'green';
					}

					$fin_data[$key]['herrors'] = $row['date'] . ' ' . $row['value'] . ' <span class="inpa_sq color_' . $color . '"></span>';
				}
			}
		}
	}

	if (cacti_sizeof($fin_data)) {
		// Create table from data
		$panel['data'] = '<table class="cactiTable"><tr class="tableHeader">';

		foreach ($columns as $col) {
			$panel['data'] .= '<th class="right">' . $col . '</th>';
		}

		$panel['data'] .= '</tr>';

		$i = 0;

		foreach ($fin_data as $key => $rdata) {
			$panel['data'] .= '<tr class="' . ($i % 2 == 0 ? 'even' : 'odd') . '">';

			foreach ($columns as $index => $col) {
				$panel['data'] .= '<td class="right">' . (isset($rdata[$index]) ? $rdata[$index] : '-') . '</td>';
			}

			$panel['data'] .= '</tr>';

			$i++;
		}

		$panel['data'] .= '</table>';
	} else {
		$panel['data'] .= __('Waiting for data', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

// ------------------------------------ extrem -----------------------------------------------------
/**
 * Detail-view renderer for the 'extrem' panel, showing an expanded
 * view of the 48-hour polling extremes. Called via the panel
 * definition's 'details_func' when the user opens the panel's detail
 * view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */
function extrem_detail(): array {
	global $config, $console_access;

	$poller_interval = (int) read_config_option('poller_interval');

	if ($poller_interval <= 0) {
		$poller_interval = 300;
	}

	$panel = [
		'name'   => __('48 Hour Extreme Polling', 'intropage'),
		'alarm'  => 'grey',
		'detail' => '',
	];

	$trows   = [];
	$header  = [];
	$i       = 0;
	$j       = -1;

	$panel['detail'] .= '<table class="cactiTable">' .
		'<tr class="tableHeader">';

	// long run poller
	if (is_realm_allowed(8)) {
		$data = db_fetch_assoc("SELECT date_format(cur_timestamp,'%d.%m. %H:%i') AS `date`,
			substring(value,instr(value,':')+1) AS xvalue
			FROM plugin_intropage_trends
			WHERE name='poller'
			AND cur_timestamp > date_sub(now(), interval 2 day)
			ORDER BY xvalue desc, cur_timestamp
			LIMIT 25");

		if (cacti_sizeof($data)) {
			$j        = 0;
			$header[] = __('Long Running Poller', 'intropage');

			$i = 0;

			foreach ($data as $row) {
				if (($row['xvalue'] / $poller_interval) > 0.9) {
					$color = 'red';
				} elseif (($row['xvalue'] / $poller_interval) > 0.7) {
					$color = 'yellow';
				} else {
					$color = 'green';
				}

				$trows[$i][$j] = $row['date'] . ' ' . $row['xvalue'] . 's <span class="inpa_sq color_' . $color . '"></span>';
				$i++;
			}
		}
	}

	// max host down
	$data = db_fetch_assoc_prepared("SELECT date_format(cur_timestamp,'%d.%m. %H:%i') AS `date`, value
		FROM plugin_intropage_trends
		WHERE name='host_down'
		AND user_id =  ?
		AND cur_timestamp > date_sub(now(),interval 2 day)
		ORDER BY value desc,cur_timestamp
		LIMIT 25",
		[$_SESSION['sess_user_id']]);

	if (cacti_sizeof($data)) {
		$j++;

		$header[] = __('Max Device Down', 'intropage');

		$i = 0;

		foreach ($data as $row) {
			if ($row['value'] > 0) {
				$color = 'red';
			} else {
				$color = 'green';
			}

			$trows[$i][$j]  = $row['date'] . ' ' . $row['value'] . ' <span class="inpa_sq color_red"></span>';

			$i++;
		}
	}

	if (api_plugin_is_enabled('thold')) {
		$data = db_fetch_assoc_prepared("SELECT date_format(cur_timestamp,'%d.%m. %H:%i') AS `date`, value
			FROM plugin_intropage_trends
			WHERE name='thold_trig'
			AND user_id = ?
			AND cur_timestamp > date_sub(now(), interval 2 day)
			ORDER BY value desc,cur_timestamp
			LIMIT 25",
			[$_SESSION['sess_user_id']]);

		if (cacti_sizeof($data)) {
			$j++;

			$header[] = __('Max Thold Triggered', 'intropage');

			$i = 0;

			foreach ($data as $row) {
				if ($row['value'] > 0) {
					$color = 'red';
				} else {
					$color = 'green';
				}

				$trows[$i][$j] = $row['date'] . ' ' . $row['value'] . ' <span class="inpa_sq color_' . $color . '"></span>';

				$i++;
			}
		}
	}

	if (is_realm_allowed(8)) {
		// poller output items
		$data = db_fetch_assoc("SELECT date_format(cur_timestamp,'%d.%m. %H:%i') AS `date`, value
			FROM plugin_intropage_trends
			WHERE name='poller_output'
			AND cur_timestamp > date_sub(now(),interval 2 day)
			ORDER BY value desc,cur_timestamp
			LIMIT 25");

		if (cacti_sizeof($data)) {
			$j++;

			$header[] = __('Poller Output Item', 'intropage');

			$i = 0;

			foreach ($data as $row) {
				if ($row['value'] > 0) {
					$color = 'red';
				} else {
					$color = 'green';
				}

				$trows[$i][$j] = $row['date'] . ' ' . $row['value'] . ' <span class="inpa_sq color_' . $color . '"></span>';
				$i++;
			}
		}

		// failed polls
		$data = db_fetch_assoc_prepared("SELECT date_format(cur_timestamp,'%d.%m. %H:%i') AS `date`, value
			FROM plugin_intropage_trends
			WHERE name='failed_polls'
			AND user_id=?
			AND cur_timestamp > date_sub(now(),interval 2 day)
			ORDER BY value desc,cur_timestamp
			LIMIT 25",
			[$_SESSION['sess_user_id']]);

		if (cacti_sizeof($data)) {
			$j++;

			$header[] = __('Failed Polls', 'intropage');

			$i = 0;

			foreach ($data as $row) {
				$trows[$i][$j] = $row['date'] . ' ' . $row['value'];
				$i++;
			}
		}

		// host poller errros
		if (db_table_exists('host_errors')) {
			$data = db_fetch_assoc_prepared("SELECT date_format(time(cur_timestamp),'%H:%i') AS `date`, value
				FROM plugin_intropage_trends
				WHERE name = 'host_errors'
				AND user_id = ?
				AND cur_timestamp > date_sub(now(), interval 1 day)
				ORDER BY value desc, cur_timestamp
				LIMIT 25",
				[$_SESSION['sess_user_id']]);

			if (cacti_sizeof($data)) {
				$j++;

				$header[] = __('Host errors', 'intropage');

				$i = 0;

				foreach ($data as $row) {
					if ($row['value'] > 0) {
						$color = 'red';
					} else {
						$color = 'green';
					}

					$trows[$i][$j] = $row['date'] . ' ' . $row['value'] . ' <span class="inpa_sq color_' . $color . '"></span>';
					$i++;
				}
			}
		}
	}

	foreach ($header as $h) {
		$panel['detail'] .= '<th class="left">' . $h . '</th>';
	}

	$panel['detail'] .= '</tr>';

	// Each column may have a different number of rows; $i only counts the last one
	$row_count = cacti_sizeof($trows);

	for ($k = 0; $k < $row_count; $k++) {
		$panel['detail'] .= '<tr>';

		for ($l = 0; $l <= $j; $l++) {
			$panel['detail'] .= '<td class="left">' . (isset($trows[$k][$l]) ? $trows[$k][$l] : __('N/A', 'intropage')) . '</td>';
		}

		$panel['detail'] .= '</tr>';
	}

	$panel['detail'] .= '</table>';

	return $panel;
}
