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
 * Registers the 'analyze' panel category and its 'Analyze Logins',
 * 'Analyze Logs', 'Database Checks', 'Analyze Cacti Objects', and
 * 'Analyze DS stats' panels with the panel library. Called from
 * initialize_panel_library() while building the full set of available
 * dashboard panels.
 *
 * @return array The panel definitions provided by this file, keyed by
 *               panel id.
 *
 * @global array $registry Populated here with this file's 'analyze'
 *                         category metadata.
 */
function register_analyze(): array {
	global $registry;

	$registry['analyze'] = [
		'name'        => __('Analysis Panels', 'intropage'),
		'description' => __('Panels that analyze the current behavior of Cacti and it\'s plugins.', 'intropage')
	];

	$panels = [
		'analyse_login' => [
			'name'         => __('Analyze Logins', 'intropage'),
			'description'  => __('Analyze the last several Cacti logins for trends and errors.', 'intropage'),
			'class'        => 'analyze',
			'level'        => PANEL_SYSTEM,
			'refresh'      => 300,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 51,
			'alarm'        => 'green',
			'requires'     => false,
			'update_func'  => 'analyse_login',
			'details_func' => 'analyse_login_detail',
			'trends_func'  => false
		],
		'analyse_log' => [
			'name'         => __('Analyze Logs', 'intropage'),
			'description'  => __('Look for common errors in Cacti\'s log file that should be a cause for concern.', 'intropage'),
			'class'        => 'analyze',
			'level'        => PANEL_SYSTEM,
			'refresh'      => 300,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'half-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 50,
			'alarm'        => 'green',
			'requires'     => false,
			'update_func'  => 'analyse_log',
			'details_func' => 'analyse_log_detail',
			'trends_func'  => false
		],
		'analyse_db' => [
			'name'         => __('Database Checks', 'intropage'),
			'description'  => __('Analyze MySQL/MariaDB database for common errors.  Note that this process may take a long time on very large systems.', 'intropage'),
			'class'        => 'analyze',
			'level'        => PANEL_SYSTEM,
			'refresh'      => 86400,
			'trefresh'     => false,
			'force'        => false,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 7,
			'alarm'        => 'green',
			'requires'     => false,
			'update_func'  => 'analyse_db',
			'details_func' => false,
			'trends_func'  => false
		],
		'analyse_tree_host_graph' => [
			'name'         => __('Analyze Cacti Objects', 'intropage'),
			'description'  => __('Analyze Trees, Graphs, Hosts, ...', 'intropage'),
			'class'        => 'analyze',
			'level'        => PANEL_USER,
			'refresh'      => 1800,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'double',
			'height_fixed' => true,
			'priority'     => 33,
			'alarm'        => 'green',
			'requires'     => false,
			'update_func'  => 'analyse_tree_host_graph',
			'details_func' => 'analyse_tree_host_graph_detail',
			'trends_func'  => false
		],
		'analyse_ds_stat' => [
			'name'         => __('Analyze DS stats', 'intropage'),
			'description'  => __('Analyze data source stats', 'intropage'),
			'class'        => 'analyze',
			'level'        => PANEL_SYSTEM,
			'refresh'      => 300,
			'trefresh'     => true,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 44,
			'alarm'        => 'green',
			'requires'     => false,
			'update_func'  => 'analyse_ds_stats',
			'details_func' => false,
			'trends_func'  => 'ds_stats_trend'
		],
		'analyse_sites' => [
			'name'         => __('Sites', 'intropage'),
			'description'  => __('Analyze Sites', 'intropage'),
			'class'        => 'analyze',
			'level'        => PANEL_SYSTEM,
			'refresh'      => 300,
			'trefresh'     => true,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 56,
			'alarm'        => 'green',
			'requires'     => false,
			'update_func'  => 'analyse_sites',
			'details_func' => 'analyse_sites_detail',
			'trends_func'  => ''
		],
	];

	return $panels;
}

// ------------------------------------ analyse_login -----------------------------------------------------
/**
 * Data-update function for the 'analyse_login' panel: analyzes the
 * most recent Cacti login attempts for failure trends/errors. Called
 * from intropage_gather_stats()/get_panel() via the panel definition's
 * 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to save the result.
 *
 * @return void
 */
function analyse_login($panel, $user_id): void {
	global $config;

	$lines            = intropage_get_lines($user_id);
	$important_period = intropage_get_important_period($user_id);

	$flog = db_fetch_cell('SELECT COUNT(*)
		FROM user_log
		WHERE result = 0');

	$panel['alarm'] = 'grey';

	if ($flog > 0) {
		$panel['alarm'] = 'red';
	}

	$panel['data']  = '<table class="cactiTable">';

	$rows = db_fetch_assoc('SELECT user_log.username, user_auth.full_name,
		user_log.time, user_log.result, user_log.ip, UNIX_TIMESTAMP(user_log.time) as secs
		FROM user_auth
		INNER JOIN user_log
		ON user_auth.username = user_log.username
		ORDER BY user_log.time desc
		LIMIT ' . ($lines - 3));

	if (cacti_sizeof($rows)) {
		$panel['data'] .=
			'<tr class="tableHeader">' .
				'<th class="left">' . __('Date', 'intropage') . '</td>' .
				'<th class="left">' . __('Username', 'intropage') . '</td>' .
				'<th class="left">' . __('IP Address', 'intropage') . '</td>' .
				'<th class="left">' . __('Status', 'intropage') . '</td>' .
			'</tr>';

		$i = 0;

		foreach ($rows as $row) {
			$color = 'grey';

			if ($row['result'] == 0) {
				$status = __('Failed', 'intropage');

				if ($row['secs'] > (time() - ($important_period))) {
					$color = 'red';
				}
			} elseif ($row['result'] == 1) {
				$status = __('Success - Login', 'intropage');

				if ($row['secs'] > (time() - ($important_period))) {
					$color = 'green';
				}
			} else {
				$status = __('Success - Token', 'intropage');

				if ($row['secs'] > (time() - ($important_period))) {
					$color = 'green';
				}
			}

			if ($panel['alarm'] == 'grey' && $color == 'green') {
				$panel['alarm'] = 'green';
			}

			$panel['data'] .= sprintf('<tr class="%s">' .
				'<td class="left">%s</td>' .
				'<td class="left">%s</td>' .
				'<td class="left">%s</td>' .
				'<td><span class="inpa_sq color_' . $color . '"></span>%s</td>' .
			'</tr>', $i % 2 == 0 ? 'even' : 'odd', substr($row['time'], 5), html_escape($row['username']), html_escape($row['ip']), $status);

			$i++;
		}
	}

	$panel['data'] .= '</table><br/>';
	$panel['data'] .= '<table class="cactiTable inpa_fixed">';
	$panel['data'] .= '<tr><td>' . __('Total Failed Logins: %s', number_format_i18n($flog), 'intropage') . '</td></tr>';

	$data = db_fetch_assoc('SELECT DISTINCT username
		FROM user_log
		WHERE time > adddate(now(), INTERVAL -1 HOUR)');

	if (cacti_sizeof($data)) {
		$text = implode(', ', array_map('html_escape', array_column($data, 'username')));
	} else {
		$text = __('None', 'intropage');
	}

	$panel['data'] .= '<tr><td class="inpa_first inpa_loglines" title="' . $text . '">' . __('Active Users in Last Hour: ', 'intropage');

	$panel['data'] .= $text . '</td></tr></table>';

	save_panel_result($panel, $user_id);
}

// ------------------------------------ analyse_log -----------------------------------------------------
/**
 * Data-update function for the 'analyse_log' panel: scans Cacti's log
 * file for common error patterns that warrant attention, summarizing
 * the findings. Called from intropage_gather_stats()/get_panel() via
 * the panel definition's 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to save the result.
 *
 * @return void
 */
function analyse_log($panel, $user_id): void {
	global $config;

	$lines = get_panel_lines_count($panel['height'], $user_id);

	if (isset($_SESSION['sess_user_id'])) {
		$important_period = intropage_get_important_period((int) $_SESSION['sess_user_id']);
	} else {
		$important_period = intropage_get_important_period((int) read_config_option('admin_user'));
	}

	$panel['data']  = '';
	$panel['alarm'] = 'green';

	$log = [
		'file'      => read_config_option('path_cactilog'),
		'nbr_lines' => read_config_option('intropage_analyse_log_rows'),
	];

	$log['size']  = @filesize($log['file']);
	$log['lines'] = tail_log($log['file'], $log['nbr_lines']);

	if (!$log['size'] || empty($log['lines'])) {
		$panel['alarm'] = 'red';
		$panel['data']  = __('Log file not accessible or empty', 'intropage');
	} else {
		$error  = 0;
		$ecount = 0;
		$warn   = 0;

		foreach ($log['lines'] as $line) {
			if (preg_match('/(WARN|ERROR|FATAL)/', $line, $matches)) {
				if (strcmp($matches[1], 'WARN') === 0) {
					$warn++;
					$ecount++;
				} elseif (strcmp($matches[1], 'ERROR') === 0 || strcmp($matches[1], 'FATAL') === 0) {
					$error++;
					$ecount++;
				}
			}
		}

		$panel['data'] .= '<table class="cactiTable inpa_fixed">';

		$panel['data'] .= '<tr><td colspan="3">' . __('Analyze last %s log lines:', read_config_option('intropage_analyse_log_rows'), 'intropage') . '</td></tr>';

		$panel['data'] .= '<tr><td class="bold">' . __('Errors: ', 'intropage') . $error .
			'<a class="linkEditMain" href="' . html_escape($config['url_path'] . 'clog.php?message_type=3&tail_lines=' . $log['nbr_lines']) . '">' .
				'<i class="fa fa-external-link"></i>' .
			'</a></td>';

		$panel['data'] .= '<td class="bold">' . __('Warnings: ', 'intropage') . $warn .
			'<a class="linkEditMain" href="' . html_escape($config['url_path'] . 'clog.php?message_type=2&tail_lines=' . $log['nbr_lines']) . '">' .
				'<i class="fa fa-external-link"></i>' .
			'</a></td>';

		if ($log['size'] >= 2147483648) {
			$panel['alarm']  = 'red';
			$log_size_text   = __('Log Size: Larger than 2GB', 'intropage');
			$log_size_note   = '';
		} elseif ($log['size'] < 255999999) {
			$log_size_text   = human_filesize($log['size']);
			$log_size_note   = __('Log Size: OK', 'intropage');
		} else {
			$panel['alarm']  = 'yellow';
			$log_size_text   = human_filesize($log['size']);
			$log_size_note   = __('Log Size: Quite Large', 'intropage');
		}

		$panel['data'] .= '<td class="bold">' . __('Log Size: ', 'intropage') . $log_size_text;

		if (!empty($log_size_note)) {
			$panel['data'] .= ' (' . $log_size_note . ')</td></tr>';
		}

		$panel['data'] .= '<tr><td class="inpa_loglines" colspan=3><br/>';
		$panel['data'] .= __('Last log lines:', read_config_option('intropage_analyse_log_rows'), 'intropage') . '<br/>';
		$panel['data'] .= '</td></tr>';

		$log['lines'] = array_reverse(tail_log($log['file'], $lines - 3) ?: []);

		$datechar = [
			GDC_HYPHEN => '-',
			GDC_SLASH  => '/',
			GDC_DOT    => '.'
		];

		$date_fmt        = read_config_option('default_date_format');
		$dateCharSetting = (int) read_config_option('default_datechar');

		if (!isset($datechar[$dateCharSetting])) {
			$dateCharSetting = GDC_SLASH;
		}

		$datecharacter = $datechar[$dateCharSetting];

		switch ($date_fmt) {
			case GD_MO_D_Y:
				$format = 'm' . $datecharacter . 'd' . $datecharacter . 'Y H:i:s';

				break;
			case GD_MN_D_Y:
				$format = 'M' . $datecharacter . 'd' . $datecharacter . 'Y H:i:s';

				break;
			case GD_D_MO_Y:
				$format = 'd' . $datecharacter . 'm' . $datecharacter . 'Y H:i:s';

				break;
			case GD_D_MN_Y:
				$format = 'd' . $datecharacter . 'M' . $datecharacter . 'Y H:i:s';

				break;
			case GD_Y_MO_D:
				$format = 'Y' . $datecharacter . 'm' . $datecharacter . 'd H:i:s';

				break;
			case GD_Y_MN_D:
				$format = 'Y' . $datecharacter . 'M' . $datecharacter . 'd H:i:s';

				break;
			default:
				$format = 'Y' . $datecharacter . 'm' . $datecharacter . 'd H:i:s';

				break;
		}

		foreach ($log['lines'] as $line) {
			$color = 'grey';

			if (strlen($line) > 3) {
				$date = explode(' - ', $line);

				$d_p       = date_parse_from_format($format, $date[0]);
				$timestamp = mktime((int) $d_p['hour'], (int) $d_p['minute'], (int) $d_p['second'], (int) $d_p['month'], (int) $d_p['day'], (int) $d_p['year']);

				if ($timestamp > (time() - ($important_period))) {
					if (preg_match('/( ERROR|FATAL)/', $line)) {
						$color = 'red';
					} elseif (preg_match('/( WARNING)/', $line)) {
						$color = 'yellow';
					} else {
						$color = 'green';
					}
				}

				$panel['data'] .= '<tr><td class="inpa_loglines" colspan="3" title="' . html_escape($line) . '"><span class="inpa_sq color_' . $color . '"></span>';

				$panel['data'] .= html_escape($line);
				$panel['data'] .= '</td></tr>';
			}
		}

		$panel['data'] .= '</table>';

		if ($error > 0) {
			$panel['alarm'] = 'red';
		} elseif ($warn > 0) {
			$panel['alarm'] = 'yellow';
		}
	}

	save_panel_result($panel, $user_id);
}

// -------------------------------------analyse db-------------------------------------------
/**
 * Data-update function for the 'analyse_db' panel: runs a set of
 * MySQL/MariaDB database health checks (e.g. table integrity,
 * orphaned rows) and summarizes any problems found; may take a long
 * time on very large systems. Called from
 * intropage_gather_stats()/get_panel() via the panel definition's
 * 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to save the result.
 *
 * @return void
 */
function analyse_db($panel, $user_id): void {
	global $config, $database_default;

	$damaged   = 0;
	$memtables = 0;

	$panel['alarm'] = 'green';
	$panel['data']  = '<table class="cactiTable">';

	db_execute_prepared('UPDATE plugin_intropage_panel_data
		SET last_update = NOW()
		WHERE panel_id = ?
		AND user_id = 0',
		[$panel['panel_id']]);

	$size = db_fetch_cell_prepared('SELECT SUM(DATA_LENGTH+INDEX_LENGTH)
		FROM information_schema.TABLES WHERE TABLE_SCHEMA=?',
		[$database_default]);

	$tables = db_fetch_assoc('SHOW TABLES') ?: [];

	if ($size > 1073741824) {
		$panel['alarm'] = 'grey';
		$panel['data']  = '<tr><td>' . __('Skipping DB tables checks. Database too large', 'intropage') . '</td></tr>';
	} else {
		$db_check_level = read_config_option('intropage_analyse_db_level');

		// The setting is a drop_array, but it reaches SQL as text; keep the
		// allowed list authoritative here too. See include/variables.php.
		if (!in_array($db_check_level, ['QUICK', 'FAST', 'CHANGED', 'MEDIUM', 'EXTENDED'], true)) {
			$db_check_level = 'CHANGED';
		}

		foreach ($tables as $key => $val) {
			$row = db_fetch_row('check table ' . current($val) . ' ' . $db_check_level);

			if (!is_array($row)) {
				continue;
			}

			if (preg_match('/^note$/i', $row['Msg_type']) && preg_match('/doesn\'t support/i', $row['Msg_text'])) {
				$memtables++;
			} elseif (!preg_match('/OK/i', $row['Msg_text']) && !preg_match('/Table is already up to date/i', $row['Msg_text'])) {
				$damaged++;
				$panel['data'] .= '<tr><td>' . __('Table %s status %s', $row['Table'], $row['Msg_text'], 'intropage') . '</td></tr>';
			}
		}

		if ($damaged > 0) {
			$panel['alarm'] = 'red';
			$panel['data'] .= '<tr>
					<td><span class="txt_big">' . __('DB: Problems', 'intropage') . '</span></td>
				</tr>
				<tr><td><hr></td></tr>
				<tr>
					<td></td>
				</tr>' . $panel['data'];
		} else {
			$panel['data'] .= '<table class="cactiTable">
				<tr>
					<td><span class="txt_big">' . __('DB: OK', 'intropage') . '</span></td>
				</tr>
				<tr>
					<td></td>
				</tr>' . $panel['data'];
		}
	}

	// used/max connections
	$con_max  = db_fetch_row("SHOW VARIABLES LIKE 'max_connections'");
	$con_used = db_fetch_row("SHOW GLOBAL STATUS LIKE 'max_used_connections'");

	if (!is_array($con_max)) {
		$con_max = [];
	}

	if (!is_array($con_used)) {
		$con_used = [];
	}

	foreach ($con_max as $key => $value) {
		$con_max = $value;
	}

	foreach ($con_used as $key => $value) {
		$con_used = $value;
	}

	if ($con_used >= $con_max) {
		$panel['alarm'] = 'red';
	}

	$panel['data'] .= '<tr><td>' . __('Max connection reached: %s / %s', $con_used, $con_max, 'intropage') . '<span class="inpa_sq color_' . $panel['alarm'] . '"></span>';
	$panel['data'] .= display_tooltip(__('You can increase Max connection via command line tools or permanently in config file', 'intropage'));
	$panel['data'] .= '</td></tr>';

	// connection errors
	$cerrors = 0;
	$color   = read_config_option('intropage_alert_db_abort');

	$con_err = db_fetch_assoc("SHOW GLOBAL STATUS LIKE '%Connection_errors%'") ?: [];

	foreach ($con_err as $key => $val) {
		$cerrors = $cerrors + $val['Value'];
	}

	if ($cerrors > 0) {
		if ($color == 'red') {
			$panel['alarm'] = 'red';
		} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
			$panel['alarm'] = 'yellow';
		}

		$panel['data'] .= __('Connection errors: %s - try to restart SQL service, check SQL log, ...', $cerrors, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span><br/>';
	}

	// aborted problems
	$aerrors = 0;
	$con_err = db_fetch_assoc("SHOW GLOBAL STATUS LIKE '%Aborted_c%'") ?: [];

	foreach ($con_err as $key => $val) {
		$aerrors = $aerrors + $val['Value'];
	}

	if ($aerrors > 0) {
		if ($color == 'red') {
			$panel['alarm'] = 'red';
		} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
			$panel['alarm'] = 'yellow';
		}

		$panel['data'] .= '<tr><td>' . __('Aborted clients/connects: %s', $aerrors, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span>';
		$panel['data'] .= display_tooltip(__('Aborted clients/connects - Run \'SET GLOBAL log_warnings = 1;\' or \' log_error_verbosity = 1;\' (depends on your MySQL/MariaDB version) from the mysql CLI and set in server.cnf to silence.', 'intropage'));
		$panel['data'] .= '</td></tr>';
	}

	$panel['data'] .= '<tr><td>' . __('Connection errors: %s', $cerrors, 'intropage') . '</td></tr>';
	$panel['data'] .= '<tr><td>' . __('Damaged tables: %s', $damaged, 'intropage');

	if ($damaged > 0) {
		$panel['data'] .= display_tooltip(__('You should run check and repair table commands', 'intropage'));
	}

	$panel['data'] .= '</td></tr>' .
		'<tr><td>' . __('Memory tables: %s', $memtables, 'intropage') . '</td></tr>' .
		'<tr><td>' . __('All tables: %s', cacti_count($tables), 'intropage') . '</td></tr>';

	save_panel_result($panel, $user_id);
}

// --------------------------------analyse_tree_host_graph
/**
 * Data-update function for the 'analyse_tree_host_graph' panel:
 * analyzes Cacti's trees, hosts, and graphs for common configuration
 * problems (e.g. orphaned graphs, empty trees), summarizing the
 * findings. Called from intropage_gather_stats()/get_panel() via the
 * panel definition's 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to save the result.
 *
 * @return void
 */
function analyse_tree_host_graph($panel, $user_id): void {
	global $config;

	$panel['alarm'] = 'green';

	$console_access = get_console_access($user_id);

	$total_errors = 0;
	$data         = [];

	['simple' => $simple_perms, 'allowed' => $allowed_devices] = intropage_device_scope($user_id);
	$q_host_cond = '';

	if (!$simple_perms) {
		$host_cond = ' IN (' . $allowed_devices . ')';
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND host.id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT COUNT(*) AS NoDups, id, hostname
			FROM host
			WHERE disabled != 'on'
			$q_host_cond
			GROUP BY hostname,snmp_port
			HAVING NoDups > 1");
		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		$color = read_config_option('intropage_alert_same_ip');

		if (cacti_sizeof($data)) {
			$total_errors += (int) $sql_count;

			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('Devices with the same IP and port: %s', $sql_count, 'intropage') . '</td></tr>';
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND host.id ' . $host_cond;
		}

		// need only devices with any snmp data
		$count = db_fetch_cell("SELECT COUNT(DISTINCT host.id)
			FROM host
			INNER JOIN host_snmp_query
			ON host.id = host_snmp_query.host_id
			WHERE disabled != 'on'
			$q_host_cond
			AND availability_method IN (1,2,4,5,6)
			AND deleted != 'on'
			AND snmp_version != 0
			AND bulk_walk_size < 1");

		$color = read_config_option('intropage_bulk_walk_size');

		$total_errors += $count;

		if ($count > 0) {
			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('Not optimized Bulk Walk Size devices: %s', $count, 'intropage');
			$panel['data'] .= display_tooltip(__('Please have a look to device parameter "Bulk Walk Maximum Repetitions". You can improve your poller performance', 'intropage')) . '</td></tr>';
		}
	}

	// last run of reindex, rrdchecker, ...
	$last_runs =  [
		'reindex_last_run_time'    => __('Reindex last run', 'intropage'),
		'rrdcheck_last_run_time'   => __('RRD Checker last run', 'intropage'),
		'rrdcleaner_last_run_time' => __('RRD Cleaner last run', 'intropage')
	];

	$date_fmt = date_time_format();

	foreach ($last_runs as $key => $value) {
		$color = 'green';

		if (config_value_exists($key)) {
			$last = read_config_option($key);

			if ($last < (time() - 86400 * 7)) {
				$color = 'yellow';
				$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('%s: %s', $value, date($date_fmt, $last), 'intropage');
				$panel['data'] .= display_tooltip(__('It is recommended to run this tool at least occasionally', 'intropage')) . '</td></tr>';
				unset($last);
			}
		} else {
			$color = 'red';
			$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('%s: not run yet', $value, 'intropage');
			$panel['data'] .= display_tooltip(__('It is recommended to run this tool at least occasionally', 'intropage')) . '</td></tr>';
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT
		dtr.local_graph_id, dtd.local_data_id, dtd.name_cache, dtd.active, dtd.rrd_step,
		dt.name AS data_template_name, dl.host_id, dtd.data_source_profile_id
		FROM data_local AS dl
		INNER JOIN data_template_data AS dtd ON dl.id = dtd.local_data_id
		INNER JOIN data_template AS dt ON dt.id = dl.data_template_id
		LEFT JOIN host AS h ON h.id = dl.host_id
		INNER JOIN (
		SELECT DISTINCT dtr.local_data_id, task_item_id, local_graph_id FROM graph_templates_item AS gti
		INNER JOIN graph_local AS gl ON gl.id = gti.local_graph_id
		LEFT JOIN data_template_rrd AS dtr ON dtr.id = gti.task_item_id
		LEFT JOIN host AS h ON h.id = gl.host_id
		WHERE graph_type_id IN (4,5,6,7,8,20) AND
		task_item_id IS NULL AND cdef_id NOT IN (
		SELECT c.id FROM cdef AS c
		INNER JOIN cdef_items AS ci ON c.id = ci.cdef_id
		WHERE (ci.type = 4 OR (ci.type = 6 AND value LIKE '%DATA_SOURCE%'))
		)) AS dtr ON dl.id = dtr.local_data_id
		WHERE ((dl.snmp_index = '' AND dl.snmp_query_id > 0) OR dtr.local_graph_id IS NULL)
		$q_host_cond
		ORDER BY `name_cache` ASC");
	} else {
		$data = [];
	}

	$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

	if (cacti_sizeof($data)) {
		$total_errors += (int) $sql_count;

		$color = read_config_option('intropage_alert_orphaned_ds');

		if ($color == 'red') {
			$panel['alarm'] = 'red';
		} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
			$panel['alarm'] = 'yellow';
		}

		$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('Orphaned Data Sources: %s', $sql_count, 'intropage') . '</td></tr>';
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$data = db_fetch_assoc('SELECT dtd.local_data_id,dtd.name_cache
			FROM data_local AS dl
			INNER JOIN data_template_data AS dtd
			ON dl.id=dtd.local_data_id
			INNER JOIN data_template AS dt ON dt.id=dl.data_template_id
			INNER JOIN host AS h ON h.id = dl.host_id
			WHERE (dl.snmp_index = "" AND dl.snmp_query_id > 0) ' .
			$q_host_cond);
	} else {
		$data = [];
	}

	$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

	if (cacti_sizeof($data)) {
		$color = read_config_option('intropage_alert_bad_indexes');

		if ($color == 'red') {
			$panel['alarm'] = 'red';
		} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
			$panel['alarm'] = 'yellow';
		}

		$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('Datasource - bad indexes: %s', $sql_count, 'intropage') . '</td></tr>';

		$total_errors += (int) $sql_count;
	}

	// thold plugin - logonly alert and warning thold
	// I don't use thold get_allowed_thold because of join plugin_thold_threshold_contact

	if (api_plugin_is_enabled('thold')) {
		if ($allowed_devices !== false || $simple_perms) {
			if (!$simple_perms) {
				$q_host_cond = 'AND gl.host_id ' . $host_cond;
			}

			$data = db_fetch_assoc("SELECT td.id AS td_id, concat(h.description,'-',tt.name) AS td_name,
				uap0.user_id AS user0, uap1.user_id AS user1, uap2.user_id AS user2
				FROM thold_data AS td
				INNER JOIN graph_local AS gl ON gl.id=td.local_graph_id
				LEFT JOIN graph_templates AS gt ON gt.id=gl.graph_template_id
				LEFT JOIN host AS h ON h.id=gl.host_id
				LEFT JOIN thold_template AS tt ON tt.id=td.thold_template_id
				LEFT JOIN data_template_data AS dtd ON dtd.local_data_id=td.local_data_id
				LEFT JOIN data_template_rrd AS dtr ON dtr.id=td.data_template_rrd_id
				LEFT JOIN user_auth_perms AS uap0 ON (gl.id=uap0.item_id AND uap0.type=1)
				LEFT JOIN user_auth_perms AS uap1 ON (gl.host_id=uap1.item_id AND uap1.type=3)
				LEFT JOIN user_auth_perms AS uap2 ON (gl.graph_template_id=uap2.item_id AND uap2.type=4)
				LEFT JOIN plugin_thold_threshold_contact as con ON (td.id = con.thold_id)
				WHERE
					td.thold_enabled = 'on' AND
					(td.notify_warning is NULL or td.notify_warning=0) AND
					(td.notify_alert is NULL or td.notify_alert =0) AND
					(td.notify_extra ='' or td.notify_extra is NULL) AND
					(td.notify_warning_extra='' or td.notify_warning_extra is NULL)
					AND con.contact_id IS NULL
					$q_host_cond
					HAVING (user0 IS NULL OR (user1 IS NULL OR user2 IS NULL))");
		} else {
			$data = [];
		}

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		if (cacti_sizeof($data)) {
			$color = read_config_option('intropage_alert_thold_logonly');

			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('Thold logonly alert/warning: %s', $sql_count, 'intropage') . '</td></tr>';

			$total_errors += (int) $sql_count;
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND host.id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT COUNT(*) AS NoDups, description
			FROM host
			WHERE disabled != 'on'
			$q_host_cond
			GROUP BY description
			HAVING NoDups > 1");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		if (cacti_sizeof($data)) {
			$total_errors += (int) $sql_count;

			$color = read_config_option('intropage_alert_same_description');

			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('Devices with the same description: %s', $sql_count, 'intropage') . '</td></tr>';
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'WHERE host_id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT host.id, host.description, COUNT(*) AS `count`
			FROM host
			INNER JOIN graph_tree_items
			ON (host.id = graph_tree_items.host_id)
			$q_host_cond
			GROUP BY description
			HAVING `count` > 1");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		if (cacti_sizeof($data)) {
			$color = read_config_option('intropage_alert_more_trees');

			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('Devices in more than one tree: %s', $sql_count, 'intropage') . '</td></tr>';
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT id, description
			FROM host
			WHERE disabled != 'on'
			$q_host_cond
			AND id NOT IN (
				SELECT DISTINCT host_id
				FROM graph_local
			)
			AND snmp_version != 0");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		if (cacti_sizeof($data)) {
			$color = read_config_option('intropage_alert_without_graph');

			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('Devices without graphs: %s', $sql_count, 'intropage') . '</td></tr>';
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT id, description
			FROM host
			WHERE disabled != 'on'
			$q_host_cond
			AND id NOT IN (
				SELECT DISTINCT host_id
				FROM graph_tree_items
			)");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		if (cacti_sizeof($data)) {
			$color = read_config_option('intropage_alert_without_tree');

			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('Devices without tree: %s', $sql_count, 'intropage') . '</td></tr>';
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT id, description
			FROM host
			WHERE disabled != 'on'
			$q_host_cond
			AND (snmp_community ='public' OR snmp_community='private')
			AND snmp_version IN (1,2)
			ORDER BY description");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		if (cacti_sizeof($data)) {
			$color = read_config_option('intropage_alert_default_community');

			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('Devices with default public/private community: %s', $sql_count, 'intropage') . '</td></tr>';
		}
	}

	$data = db_fetch_assoc('SELECT
		gt.id, gt.name, COUNT(DISTINCT graphs.local_graph_id) AS graphs,
		graphs.items AS graph_items, templates.items AS template_items
		FROM graph_templates AS gt
		INNER JOIN (SELECT
			graph_template_id, COUNT(*) AS items
			FROM graph_templates_item
			WHERE
			local_graph_id = 0
			GROUP BY graph_template_id
		) AS templates
		ON gt.id=templates.graph_template_id
		LEFT JOIN (SELECT
			graph_template_id, local_graph_id, COUNT(*) AS items
			FROM graph_templates_item AS gti
			WHERE local_graph_id > 0
			GROUP BY graph_template_id, local_graph_id
		) AS graphs
		ON gt.id = graphs.graph_template_id
		GROUP BY gt.id
		HAVING templates.items != graphs.items');

	$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

	if (cacti_sizeof($data)) {
		$panel['alarm'] = 'red';

		$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_red"></span>' . __('Graph items/template items issue: %s', $sql_count, 'intropage') . '</td></tr>';
	}

	if (api_plugin_is_enabled('monitor')) {
		if ($allowed_devices !== false || $simple_perms) {
			if (!$simple_perms) {
				$q_host_cond = 'AND id ' . $host_cond;
			}

			$data = db_fetch_assoc("SELECT id, description, hostname
				FROM host
				WHERE monitor != 'on'
				$q_host_cond");

			$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

			if (cacti_sizeof($data)) {
				$color = read_config_option('intropage_alert_without_monitoring');

				if ($color == 'red') {
					$panel['alarm'] = 'red';
				} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
					$panel['alarm'] = 'yellow';
				}

				$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('Plugin Monitor - Unmonitored hosts: %s', $sql_count, 'intropage') . '</td></tr>';
			}
		}
	}

	$cpu_cores = 0;

	if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
		$output = shell_exec('powershell -Command "Get-WmiObject Win32_Processor | Select-Object NumberOfLogicalProcessors"');

		if (!is_null($output) && $output !== false) {
			preg_match_all('/\d+/', $output, $matches);
			$cpu_cores = array_sum($matches[0]);
		}
	} elseif (substr_count(strtolower(PHP_OS), 'darwin')) {
		$cpu_cores = shell_exec('sysctl -n hw.ncpu');
	} else {
		if (file_exists('/usr/bin/nproc')) {
			$cpu_cores = shell_exec('/usr/bin/nproc');
		} elseif (file_exists('/bin/nproc')) {
			$cpu_cores = shell_exec('/bin/nproc');
		} else {
			$output = shell_exec('nproc');

			if (!is_null($output) && $output !== false) {
				$cpu_cores = $output;
			}
		}
	}
	$cpu_cores = trim((string) $cpu_cores);

	$sett  = db_fetch_row('SELECT processes, threads FROM poller WHERE id = 1');

	if (!is_array($sett)) {
		$sett = ['processes' => 0, 'threads' => 0];
	}
	$color = 'green';
	$text  = __('OK', 'intropage');

	if ($cpu_cores == 0) {
		if ($sett['processes'] == 1 || $sett['threads'] == 1) {
			$color = 'yellow';
			$text  = 'Cannot determine number of CPU cores. You have set only 1 process or thread for poller. You may have performance problems.';
		}
	} elseif ($cpu_cores == 1 && ($sett['processes'] == 1 || $sett['threads'] == 1)) {
		$color = 'yellow';
		$text  = 'You have set only 1 process or thread for poller. You may have performance problems. Try to increase poller processes or threads.';
		$total_errors++;
	} elseif ($cpu_cores > 1) {
		if ($sett['processes'] == 1 || $sett['threads'] == 1) {
			$color = 'red';
			$text  = 'You have set only 1 process or thread for poller. You may have performance problems. Try to increase poller processes or threads.';
			$total_errors++;
		} elseif ($sett['processes'] / $cpu_cores < 0.4 || $sett['threads'] / $cpu_cores < 0.4) {
			$color = 'yellow';
			$text  = 'You are using less than half of CPU cores. For better performance, consider increasing poller processes or threads.';
		}
	}

	$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_' . $color . '"></span>' . __('Server CPU (cores / processes / threads): %s / %s / %s', $cpu_cores, $sett['processes'], $sett['threads'], 'intropage');
	$panel['data'] .= display_tooltip($text) . '</td></tr>';

	$notify      = db_fetch_cell("SELECT COUNT(*) FROM settings WHERE name = 'notify_admin' AND value='on'");
	$admin_email = db_fetch_cell("SELECT email_address FROM user_auth WHERE username = 'admin' LIMIT 1");
	$text        = 'Administrator can be notified by email about problems. It is therefore necessary to set the admin account email address and at the same time enable notifications in Settings - Mail/Reporting/DNS';

	if (!$notify || $admin_email == '') {
		$panel['data'] .= '<tr><td class="block"><span class="inpa_sq color_red"></span>' . __('Notify admin is disabled and admin email is not set', 'intropage');
		$panel['data'] .= display_tooltip($text) . '</td></tr>';
		$total_errors++;
		$panel['alarm'] = 'red';
	}

	if ($total_errors > 0) {
		$panel['data'] = '<table class="cactiTable">
			<tr><td><span class="txt_med">' . __('Found %s problems', $total_errors, 'intropage') . '</span></td></tr>
			' . $panel['data'] . '
		</table>';
	} else {
		$panel['data'] = '<table class="cactiTable">
			<tr><td><span class="txt_med">' . __('Everything OK', 'intropage') . '</span></td></tr>
			' . $panel['data'] . '
		</table>';
	}

	save_panel_result($panel, $user_id);
}

// ------------------------------------ analyse_ds_stats -----------------------------------------------------
/**
 * Data-update function for the 'analyse_ds_stat' panel: renders a
 * summary/graph of data source statistics (e.g. null/all counts) over
 * the panel's configured timespan. Called from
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
function analyse_ds_stats($panel, $user_id, $timespan = 0): void {
	global $config;

	$panel['alarm'] = 'green';

	/** @var array{line: array<string, mixed>} $graph */
	$graph =  [
		'line' => [
			'title'  => __('DS stats: ', 'intropage'),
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

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['data']  = __('Panel needs DS stats enabled.', 'intropage') . '<br/>';
		$panel['alarm'] = 'grey';
		unset($graph);
	} else {
		$rows = db_fetch_assoc_prepared("SELECT cur_timestamp AS `date`, value
			FROM plugin_intropage_trends
			WHERE cur_timestamp > date_sub(NOW(), INTERVAL ? SECOND)
			AND name = 'dsstats_all'
			ORDER BY cur_timestamp ASC",
			[$timespan]);

		if (cacti_sizeof($rows)) {
			$graph['line']['title1']         = __('DS all records ', 'intropage');
			$graph['line']['unit1']['title'] = 'All';

			foreach ($rows as $row) {
				$graph['line']['label1'][] = $row['date'];
				$graph['line']['data1'][]  = $row['value'];
			}

			$rows = db_fetch_assoc_prepared("SELECT cur_timestamp AS `date`, value
				FROM plugin_intropage_trends
				WHERE cur_timestamp > date_sub(NOW(), INTERVAL ? SECOND)
				AND name = 'dsstats_null'
				ORDER BY cur_timestamp ASC",
				[$timespan]);

			if (cacti_sizeof($rows)) {
				$graph['line']['title2']         = __('DS null records ', 'intropage');
				$graph['line']['unit2']['title'] = 'Null';

				foreach ($rows as $row) {
					$graph['line']['label2'][] = $row['date'];
					$graph['line']['data2'][]  = $row['value'];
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
	}

	save_panel_result($panel, $user_id);
}

// ------------------------------------ analyse_sites -----------------------------------------------------
/**
 * Data-update function for the 'analyse_sites' panel: analyzes the
 * biggest sites for host down and threshold issues. Called
 * from intropage_gather_stats()/get_panel() via the panel definition's
 * 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to save the result.
 *
 * @return void
 */
function analyse_sites($panel, $user_id): void
{
	global $config;

	$lines            = intropage_get_lines($user_id);
	$important_period = read_user_setting('intropage_important_period', read_config_option('intropage_important_period'), false, $user_id);
	$panel['alarm'] = 'grey';

	if ($important_period == -1) {
		$important_period = time();
	}

	$sites = db_fetch_assoc('SELECT site_id, count(id) as devices
		FROM host GROUP BY site_id ORDER BY devices DESC LIMIT ' . $lines);

	if (cacti_sizeof($sites) > 0) {

		$maint_count = 0;
		$panel['data']  = '<table class="cactiTable">';
		$panel['data'] .=
			'<tr class="tableHeader">' .
				'<th class="left">' . __('Site', 'intropage') . '</th>' .
				'<th class="left">' . __('Total', 'intropage') . '</th>' .
				'<th class="left">' . __('Up', 'intropage') . '</th>' .
				'<th class="left">' . __('Down', 'intropage') . '</th>';

		if (api_plugin_is_enabled('thold')) {
			$panel['data'] .= '<th class="left">' . __('Thold', 'intropage') . '</th>';
		}

		if (api_plugin_is_enabled('maint')) {
			$panel['data'] .= '<th class="left">' . __('Maintenance', 'intropage') . '</th>';
		}

		$panel['data'] .= '</tr>';

		foreach ($sites as $site) {
			$row = db_fetch_row('SELECT name,
				SUM(status = 3 or status = 2) AS up,
				SUM(status = 1) AS down,
				count(host.id) as total
				FROM host
				LEFT JOIN sites
				ON host.site_id = sites.id
				WHERE site_id = ' . $site['site_id']);

			if ($site['site_id'] == 0) {
				$row['name'] = __('Without site', 'intropage');
			}

			$panel['data'] .= sprintf(
				'<tr><td>%s</td><td>%d</td><td>%d</td><td>%d</td>',
				$row['name'],
				$row['total'],
				$row['up'],
				$row['down']
			);

			if (api_plugin_is_enabled('thold')) {

				$tholds = db_fetch_cell_prepared(
					"SELECT
					COUNT(DISTINCT CASE
					WHEN td.thold_alert != 0 OR td.bl_alert > 0
					THEN td.id
					END) AS breached_or_triggered
					FROM thold_data td
					INNER JOIN graph_local gl
					ON gl.id = td.local_graph_id
					INNER JOIN host h
					ON h.id = gl.host_id
					WHERE h.status = 3
					AND td.thold_enabled = 'on'
					AND td.thold_per_enabled = 'on'
					AND h.site_id = ?",
					[$site['site_id']]
				);

				$panel['data'] .= sprintf('<td>%d</td>', $tholds);
			}

			if (api_plugin_is_enabled('maint')) {

				$sched_actual = [];

				$sched = db_fetch_assoc("SELECT *
					FROM plugin_maint_schedules
					WHERE enabled = 'on'");

				foreach ($sched as $sc) {

					$t = time();

					switch ($sc['mtype']) {
						case 1:
							if ($t > $sc['stime'] && $t < $sc['etime']) {
								$sched_actual[] = $sc['id'];
							}

							break;
						case 2: // Recurring
							if ($sc['etime'] < $t) {
								if ($sc['minterval'] <= 0 || $sc['minterval'] % 86400 !== 0) {
									break;
								}

								$starttimelocal = (new DateTime('@' . strval($sc['stime'])))->setTimezone(new DateTimeZone(date_default_timezone_get()));
								$endtimelocal   = (new DateTime('@' . strval($sc['etime'])))->setTimezone(new DateTimeZone(date_default_timezone_get()));
								$nowtime        = new DateTime();
								// add interval days
								$addday = new DateInterval('P' . strval($sc['minterval'] / 86400) . 'D');

								while ($endtimelocal < $nowtime) {
									$starttimelocal = $starttimelocal->add($addday);
									$endtimelocal   = $endtimelocal->add($addday);
								}

								$sc['stime'] = $starttimelocal->getTimestamp();
								$sc['etime'] = $endtimelocal->getTimestamp();
							}

							if ($t > $sc['stime'] && $t < $sc['etime']) {
								$sched_actual[] = $sc['id'];
							}

							break;
					}
				}

				foreach ($sched_actual as $sch) {

					$maint_count = db_fetch_cell_prepared(
						'SELECT COUNT(*)
							FROM plugin_maint_hosts AS pmh
							LEFT JOIN host AS h ON h.id=pmh.host
							WHERE pmh.schedule = ?
							AND h.site_id = ?',
						[$sch, $site['site_id']]
					);
				}

				$panel['data'] .= sprintf('<td>%d</td>', $maint_count);

			}
		}
		$panel['data'] .= '</table>';
	} else {
		$panel['data'] .= __('No devices found', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

/**
 * Trend-collection function for the 'analyse_ds_stat' panel: records a
 * snapshot of data source statistics (e.g. all/null counts) into
 * plugin_intropage_trends. Called from intropage_gather_stats() via
 * the panel definition's 'trends_func'.
 *
 * @return void
 */
function ds_stats_trend(): void {
	$count = db_fetch_cell('SELECT COUNT(*) FROM data_source_stats_hourly_last');

	db_execute_prepared('REPLACE INTO plugin_intropage_trends
		(name, value, user_id)
		VALUES (?, ?, 0)',
		['dsstats_all', $count]);

	$count = db_fetch_cell('SELECT COUNT(*) FROM data_source_stats_hourly_last WHERE value IS NULL');

	db_execute_prepared('REPLACE INTO plugin_intropage_trends
		(name, value, user_id)
		VALUES (?, ?, 0)',
		['dsstats_null', $count]);
}

// ------------------------------------ analyse_log -----------------------------------------------------
/**
 * Detail-view renderer for the 'analyse_log' panel, showing an
 * expanded list of the detected log error matches. Called via the
 * panel definition's 'details_func' when the user opens the panel's
 * detail view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */
function analyse_log_detail(): array {
	global $config, $log;

	if (isset($_SESSION['sess_user_id'])) {
		$important_period = intropage_get_important_period((int) $_SESSION['sess_user_id']);
	} else {
		$important_period = intropage_get_important_period((int) read_config_option('admin_user'));
	}

	$panel = [
		'name'   => __('Analyze Cacti Log Details [ Warnings/Errors ]', 'intropage'),
		'alarm'  => 'green',
		'detail' => '',
	];

	$log = [
		'file'      => read_config_option('path_cactilog'),
		'nbr_lines' => read_config_option('intropage_analyse_log_rows'),
	];

	$log['size']  = @filesize($log['file']);
	$log['lines'] = tail_log($log['file'], $log['nbr_lines'] * 2);

	$panel['detail'] .= '<table class="cactiTable">';

	if (!$log['size'] || empty($log['lines'])) {
		$panel['alarm'] = 'red';
		$panel['detail'] .= '<tr><td>' . __('Log file not accessible or empty', 'intropage') . '</td></tr>';
	} else {
		$error  = 0;
		$ecount = 0;
		$warn   = 0;

		foreach ($log['lines'] as $line) {
			if (preg_match('/(WARN|ERROR|FATAL)/', $line, $matches)) {
				if (strcmp($matches[1], 'WARN') === 0) {
					$warn++;
					$ecount++;
				} elseif (strcmp($matches[1], 'ERROR') === 0 || strcmp($matches[1], 'FATAL') === 0) {
					$error++;
					$ecount++;
				}
			}
		}

		$panel['detail'] .= '<tr><td>' .
			'<a class="linkEditMain txt_med" href="' . html_escape($config['url_path'] . 'clog.php?message_type=3&tail_lines=' . $log['nbr_lines']) . '">' .
				__('Errors', 'intropage') . ': ' . $error . '<i class="fas fa-link"></i>' .
			'</a></td></tr>';

		$panel['detail'] .= '<tr><td>' .
			'<a class="linkEditMain txt_med" href="' . html_escape($config['url_path'] . 'clog.php?message_type=2&tail_lines=' . $log['nbr_lines']) . '">' .
				__('Warnings', 'intropage') . ': ' . $warn . '<i class="fas fa-link"></i>' .
			'</a></td></tr>';

		if ($log['size'] >= 2147483648) {
			$panel['alarm']  = 'red';
			$log_size_text   = __('WARNING: File is Larger than 2GB', 'intropage');
			$log_size_note   = '';
		} elseif ($log['size'] < 255999999) {
			$log_size_text   = human_filesize($log['size']);
			$log_size_note   = __('Log Size: OK', 'intropage');
		} else {
			$panel['alarm']  = 'yellow';
			$log_size_text   = human_filesize($log['size']);
			$log_size_note   = __('Log Size: Quite Large', 'intropage');
		}

		$panel['detail'] .= '<tr><td class="txt_med">' . __('Log Size', 'intropage') . ': ' . $log_size_text . '</td></tr>';

		if (!empty($log_size_note)) {
			$panel['detail'] .= '<tr><td class="txt_med">' . $log_size_note . '<hr></td></tr>';
		}

		$datechar = [
			GDC_HYPHEN => '-',
			GDC_SLASH  => '/',
			GDC_DOT    => '.'
		];

		$date_fmt        = read_config_option('default_date_format');
		$dateCharSetting = (int) read_config_option('default_datechar');

		if (!isset($datechar[$dateCharSetting])) {
			$dateCharSetting = GDC_SLASH;
		}

		$datecharacter = $datechar[$dateCharSetting];

		switch ($date_fmt) {
			case GD_MO_D_Y:
				$format = 'm' . $datecharacter . 'd' . $datecharacter . 'Y H:i:s';

				break;
			case GD_MN_D_Y:
				$format = 'M' . $datecharacter . 'd' . $datecharacter . 'Y H:i:s';

				break;
			case GD_D_MO_Y:
				$format = 'd' . $datecharacter . 'm' . $datecharacter . 'Y H:i:s';

				break;
			case GD_D_MN_Y:
				$format = 'd' . $datecharacter . 'M' . $datecharacter . 'Y H:i:s';

				break;
			case GD_Y_MO_D:
				$format = 'Y' . $datecharacter . 'm' . $datecharacter . 'd H:i:s';

				break;
			case GD_Y_MN_D:
				$format = 'Y' . $datecharacter . 'M' . $datecharacter . 'd H:i:s';

				break;
			default:
				$format = 'Y' . $datecharacter . 'm' . $datecharacter . 'd H:i:s';

				break;
		}

		$count = 0;

		foreach ($log['lines'] as $line) {
			if ($count > 99) {
				break;
			}

			$color = 'grey';

			if (strlen($line) > 3) {
				$date = explode(' - ', $line);

				$d_p       = date_parse_from_format($format, $date[0]);
				$timestamp = mktime((int) $d_p['hour'], (int) $d_p['minute'], (int) $d_p['second'], (int) $d_p['month'], (int) $d_p['day'], (int) $d_p['year']);

				if ($timestamp > (time() - ($important_period))) {
					if (preg_match('/( ERROR)/', $line)) {
						$color = 'red';
					} elseif (preg_match('/( WARNING)/', $line)) {
						$color = 'yellow';
					} else {
						$color = 'green';
					}
				}

				$panel['detail'] .= '<tr><td class="inpa_loglines"><span class="inpa_sq color_' . $color . '"></span>' . html_escape($line) . '</td></tr>';
			}

			$count++;
		}

		if ($error > 0) {
			$panel['alarm'] = 'red';
		} elseif ($warn > 0) {
			$panel['alarm'] = 'yellow';
		}
	}

	return $panel;
}

// ------------------------------------ analyse_login -----------------------------------------------------
/**
 * Detail-view renderer for the 'analyse_login' panel, showing an
 * expanded list of recent login attempts and their analysis. Called
 * via the panel definition's 'details_func' when the user opens the
 * panel's detail view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */
function analyse_login_detail(): array {
	global $config;

	if (isset($_SESSION['sess_user_id'])) {
		$important_period = intropage_get_important_period((int) $_SESSION['sess_user_id']);
	} else {
		$important_period = intropage_get_important_period((int) read_config_option('admin_user'));
	}

	$lines = 20;

	$panel = [
		'name'   => __('Analyze Logins Detail', 'intropage'),
		'alarm'  => 'green',
		'detail' => '',
	];

	$data = db_fetch_assoc('SELECT user_log.username, user_auth.full_name, user_log.time,
		user_log.result, user_log.ip, UNIX_TIMESTAMP(user_log.time) AS secs
		FROM user_auth
		INNER JOIN user_log
		ON user_auth.username = user_log.username
		ORDER BY user_log.time desc
		LIMIT ' . $lines);

	if (cacti_sizeof($data)) {
		$panel['detail'] .= '<table class="cactiTable">' .
			'<tr class="tableHeader">' .
				'<th>' . __('Date', 'intropage') . '</th>' .
				'<th>' . __('IP Address', 'intropage') . '</th>' .
				'<th>' . __('User', 'intropage') . '</th>' .
				'<th>' . __('Result', 'intropage') . '</th>' .
			'</tr>';

		foreach ($data as $row) {
			$color = 'grey';

			if ($row['result'] == 0) {
				$status = __('Failed', 'intropage');

				if ($row['secs'] > (time() - ($important_period))) {
					$color = 'red';
				}
			} elseif ($row['result'] == 1) {
				$status = __('Success - Login', 'intropage');

				if ($row['secs'] > (time() - ($important_period))) {
					$color = 'green';
				}
			} else {
				$status = __('Success - Token', 'intropage');

				if ($row['secs'] > (time() - ($important_period))) {
					$color = 'green';
				}
			}

			$panel['detail'] .= sprintf('<tr>' .
				'<td class="left">%s </td>' .
				'<td class="left">%s </td>' .
				'<td class="left">%s </td>' .
				'<td class="left"><span class="inpa_sq color_' . $color . '"></span>%s</td>' .
			'</tr>', $row['time'], html_escape($row['ip']), html_escape($row['username']), $status);
		}

		$panel['detail'] .= '</table>';
	}

	// active users in last hour:
	$panel['detail'] .= '<h4>' . __('Active Users in Last 2 Hours:', 'intropage') . '</h4>';

	$users = db_fetch_assoc('SELECT DISTINCT username
		FROM user_log
		WHERE time > adddate(now(), INTERVAL -2 HOUR)');

	if (cacti_sizeof($users)) {
		foreach ($users as $row) {
			$panel['detail'] .= html_escape($row['username']) . '<br/>';
		}
	} else {
		$panel['detail'] .= __('No Active Users', 'intropage') . '<br/>';
	}

	$login_access = is_realm_allowed(19);

	if ($panel['detail'] && $login_access) {
		$panel['detail'] .= '<br/><a class="linkEditMain" href="' . html_escape($config['url_path'] . 'utilities.php?action=view_user_log') . '">' . __('View Full User Log', 'intropage') . '</a>';
	}

	return $panel;
}

/**
 * Render edit links for the enabled devices matching a duplicate-device test.
 *
 * Only the devices the duplicate count was taken over are listed, so the
 * device permission condition of the count is applied again here.
 *
 * @param string $where         Fixed SQL condition on the host table, with ? placeholders
 * @param array  $params        Values for the placeholders
 * @param string $q_host_cond   Device permission condition of the caller, or an empty string
 * @param bool   $with_hostname Append the hostname after the description
 *
 * @return string HTML links, escaped for output
 */
function analyse_same_hosts(string $where, array $params, string $q_host_cond, bool $with_hostname): string {
	global $config;

	$hosts = db_fetch_assoc_prepared("SELECT id, description, hostname
		FROM host
		WHERE $where
		AND disabled != 'on'
		$q_host_cond", $params) ?: [];

	$html = '';

	foreach ($hosts as $host) {
		$html .= sprintf('<a class="linkEditMain" href="%shost.php?action=edit&amp;id=%d">%s%s (ID: %d)</a><br/>',
			html_escape($config['url_path']), $host['id'], html_escape($host['description']),
			$with_hostname ? ' ' . html_escape($host['hostname']) : '', $host['id']);
	}

	return $html;
}

function analyse_tree_host_graph_detail(): array {
	global $config, $console_access;

	if (isset($_SESSION['sess_user_id'])) {
		['simple' => $simple_perms, 'allowed' => $allowed_devices] = intropage_device_scope($_SESSION['sess_user_id']);
		$q_host_cond = '';

		if (!$simple_perms) {
			$host_cond = ' IN (' . $allowed_devices . ')';
		}
	} else {
		$admin_user = read_config_option('admin_user');
		['simple' => $simple_perms, 'allowed' => $allowed_devices] = intropage_device_scope($admin_user);
		$q_host_cond = '';

		if (!$simple_perms) {
			$host_cond = ' IN (' . $allowed_devices . ')';
		}
	}

	$panel = [
		'name'   => __('Analyze Tree, Graphs, Hosts', 'intropage'),
		'alarm'  => 'green',
		'detail' => '',
	];

	$total_errors = 0;

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT COUNT(*) AS NoDups, hostname, snmp_port
			FROM host
			WHERE disabled != 'on'
			$q_host_cond
			GROUP BY hostname,snmp_port
			HAVING NoDups > 1");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		$color = read_config_option('intropage_alert_same_ip');

		$panel['detail'] .= '<h4>' . __('Devices with the same IP and port - %s', $sql_count, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span></h4>';

		if (cacti_sizeof($data)) {
			$total_errors += (int) $sql_count;

			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			foreach ($data as $row) {
				$panel['detail'] .= analyse_same_hosts('hostname = ? AND snmp_port = ?', [$row['hostname'], (int) $row['snmp_port']], $q_host_cond, true);
			}
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND host.id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT host.id as `id`, description, bulk_walk_size
			FROM host
			WHERE disabled != 'on'
			$q_host_cond
			AND availability_method > 0
			AND snmp_version != 0
			AND bulk_walk_size < 1");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		$color = read_config_option('intropage_bulk_walk_size');

		$panel['detail'] .= '<h4>' . __('Not optimized Bulk Walk Size devices - %s', $sql_count, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span>';

		if ($sql_count > 0) {
			$panel['detail'] .= display_tooltip(__('Please have a look to device parameter "Bulk Walk Maximum Repetitions". You can improve your poller performance', 'intropage')) . '<br/>';
		}

		$panel['detail'] .= '</h4>';

		if (cacti_sizeof($data)) {
			$total_errors += (int) $sql_count;

			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			foreach ($data as $row) {
				$panel['detail'] .= sprintf('<a class="linkEditMain" href="%shost.php?action=edit&amp;id=%d">%s (ID: %d, Bulk walk size: %d)</a><br/>', html_escape($config['url_path']), $row['id'], html_escape($row['description']), $row['id'], $row['bulk_walk_size']);
			}
		}
	}

	// last run of reindex, rrdchecker, ...
	$last_runs =  [
		'reindex_last_run_time'    => __('Reindex last run', 'intropage'),
		'rrdcheck_last_run_time'   => __('RRD Checker last run', 'intropage'),
		'rrdcleaner_last_run_time' => __('RRD Cleaner last run', 'intropage')
	];

	$date_fmt = date_time_format();
	$tmp_data = '';
	$color    = 'green';

	foreach ($last_runs as $key => $value) {
		if (config_value_exists($key)) {
			$last = read_config_option($key);

			if ($last < (time() - 86400 * 7)) {
				if ($color == 'green') {
					$color = 'yellow';
				}
				$tmp_data .= __('%s: %s', $value, date($date_fmt, $last), 'intropage') . '<span class="inpa_sq color_' . $color . '"></span>';
				$tmp_data .= display_tooltip(__('It is recommended to run this tool at least occasionally', 'intropage')) . '<br/>';
				unset($last);
			}
		} else {
			$color = 'red';
			$tmp_data .= __('%s: not run yet', $value, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span>';
			$tmp_data .= display_tooltip(__('It is recommended to run this tool at least occasionally', 'intropage')) . '<br/>';
		}
	}

	$panel['detail'] .= '<h4>' . __('Data maintenance', 'intropage') . '<span class="inpa_sq color_' . $color . '"></span></h4>';
	$panel['detail'] .= $tmp_data;

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND dl.host_id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT
			dtr.local_graph_id, dtd.local_data_id, dtd.name_cache, dtd.active, dtd.rrd_step,
			dt.name AS data_template_name, dl.host_id, dtd.data_source_profile_id
			FROM data_local AS dl
			INNER JOIN data_template_data AS dtd ON dl.id = dtd.local_data_id
			INNER JOIN data_template AS dt ON dt.id = dl.data_template_id
			LEFT JOIN host AS h ON h.id = dl.host_id
			INNER JOIN (
			SELECT DISTINCT dtr.local_data_id, task_item_id, local_graph_id FROM graph_templates_item AS gti
			INNER JOIN graph_local AS gl ON gl.id = gti.local_graph_id
			LEFT JOIN data_template_rrd AS dtr ON dtr.id = gti.task_item_id
			LEFT JOIN host AS h ON h.id = gl.host_id
			WHERE graph_type_id IN (4,5,6,7,8,20) AND
			task_item_id IS NULL AND cdef_id NOT IN (
			SELECT c.id FROM cdef AS c
			INNER JOIN cdef_items AS ci ON c.id = ci.cdef_id
			WHERE (ci.type = 4 OR (ci.type = 6 AND value LIKE '%DATA_SOURCE%'))
			)) AS dtr ON dl.id = dtr.local_data_id
			WHERE ((dl.snmp_index = '' AND dl.snmp_query_id > 0) OR dtr.local_graph_id IS NULL)
			$q_host_cond
			ORDER BY `name_cache` ASC");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		$color = read_config_option('intropage_alert_orphaned_ds');

		$panel['detail'] .= '<h4>' . __('Orphaned Data Sources - %s', $sql_count, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span></h4>';

		if (cacti_sizeof($data)) {
			$total_errors += (int) $sql_count;

			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			foreach ($data as $row) {
				$panel['detail'] .= '<a class="linkEditMain" href="' . html_escape($config['url_path'] . 'data_sources.php?action=ds_edit&id=' . $row['local_data_id']) . '">' .
				html_escape($row['name_cache']) . '</a><br/>';
			}
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND h.id ' . $host_cond;
		}

		// DS - bad indexes
		$data = db_fetch_assoc("SELECT dtd.local_data_id,dtd.name_cache
			FROM data_local AS dl
			INNER JOIN data_template_data AS dtd
			ON dl.id=dtd.local_data_id
			INNER JOIN data_template AS dt
			ON dt.id=dl.data_template_id
			INNER  JOIN host AS h
			ON h.id = dl.host_id
			WHERE dl.snmp_index = ''
			$q_host_cond
			AND dl.snmp_query_id > 0");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		$color = read_config_option('intropage_alert_bad_indexes');

		$panel['detail'] .= '<h4>' . __('Datasources with bad indexes - %s', $sql_count, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span></h4>';

		if (cacti_sizeof($data)) {
			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			foreach ($data as $row) {
				$panel['detail'] .= '<a class="linkEditMain" href="' . html_escape($config['url_path'] . 'data_sources.php?action=ds_edit&id=' . $row['local_data_id']) . '">' .
				html_escape($row['name_cache']) . '</a><br/>';
			}

			$total_errors += (int) $sql_count;
		}
	}

	// thold plugin - logonly alert and warning thold

	if (api_plugin_is_enabled('thold')) {
		if ($allowed_devices !== false || $simple_perms) {
			if (!$simple_perms) {
				$q_host_cond = 'AND h.id ' . $host_cond;
			}

			$data = db_fetch_assoc("SELECT td.id AS td_id, concat(h.description,'-',tt.name) AS td_name,
				uap0.user_id AS user0, uap1.user_id AS user1, uap2.user_id AS user2
				FROM thold_data AS td
				INNER JOIN graph_local AS gl ON gl.id=td.local_graph_id
				LEFT JOIN graph_templates AS gt ON gt.id=gl.graph_template_id
				LEFT JOIN host AS h ON h.id=gl.host_id
				LEFT JOIN thold_template AS tt ON tt.id=td.thold_template_id
				LEFT JOIN data_template_data AS dtd ON dtd.local_data_id=td.local_data_id
				LEFT JOIN data_template_rrd AS dtr ON dtr.id=td.data_template_rrd_id
				LEFT JOIN user_auth_perms AS uap0 ON (gl.id=uap0.item_id AND uap0.type=1)
				LEFT JOIN user_auth_perms AS uap1 ON (gl.host_id=uap1.item_id AND uap1.type=3)
				LEFT JOIN user_auth_perms AS uap2 ON (gl.graph_template_id=uap2.item_id AND uap2.type=4)
				LEFT JOIN plugin_thold_threshold_contact as con ON (td.id = con.thold_id)
				WHERE
					td.thold_enabled = 'on'
					$q_host_cond
					AND (td.notify_warning is NULL or td.notify_warning=0)
					AND (td.notify_alert is NULL or td.notify_alert =0)
					AND (td.notify_extra ='' or td.notify_extra is NULL)
					AND (td.notify_warning_extra='' or td.notify_warning_extra is NULL)
					AND con.contact_id IS NULL
				HAVING (user0 IS NULL OR (user1 IS NULL OR user2 IS NULL))");

			$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

			$color = read_config_option('intropage_alert_thold_logonly');

			$panel['detail'] .= '<h4>' . __('Thold logonly alert/warning - %s', $sql_count, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span></h4>';

			if (cacti_sizeof($data)) {
				if ($color == 'red') {
					$panel['alarm'] = 'red';
				} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
					$panel['alarm'] = 'yellow';
				}

				foreach ($data as $row) {
					$panel['detail'] .= '<a class="linkEditMain" href="' . html_escape($config['url_path'] . 'plugins/thold/thold.php?action=edit&id=' . $row['td_id']) . '">' .
					html_escape($row['td_name']) . '</a><br/>';
				}

				$total_errors += (int) $sql_count;
			}
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT COUNT(*) AS NoDups, description
			FROM host
			WHERE disabled != 'on'
			$q_host_cond
			GROUP BY description
			HAVING NoDups > 1");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		$color = read_config_option('intropage_alert_same_description');

		$panel['detail'] .= '<h4>' . __('Devices with the same description - %s', $sql_count, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span></h4>';

		if (cacti_sizeof($data)) {
			$total_errors += (int) $sql_count;

			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			foreach ($data as $row) {
				$panel['detail'] .= analyse_same_hosts('description = ?', [$row['description']], $q_host_cond, false);
			}
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'WHERE host.id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT host.id, host.description, COUNT(*) AS `count`
			FROM host
			INNER JOIN graph_tree_items
			ON host.id = graph_tree_items.host_id
			$q_host_cond
			GROUP BY description
			HAVING `count` > 1");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		$color = read_config_option('intropage_alert_more_trees');

		$panel['detail'] .= '<h4>' . __('Devices in more than one tree - %s', $sql_count, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span></h4>';

		if (cacti_sizeof($data)) {
			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			foreach ($data as $row) {
				$sql_hosts = db_fetch_assoc_prepared('SELECT graph_tree.id as gtid, host.description,
					graph_tree_items.title, graph_tree_items.parent, graph_tree.name
					FROM host
					INNER JOIN graph_tree_items
					ON (host.id = graph_tree_items.host_id)
					INNER JOIN graph_tree
					ON (graph_tree_items.graph_tree_id = graph_tree.id)
					WHERE host.id = ?',
					[$row['id']]);

				if (cacti_sizeof($sql_hosts)) {
					foreach ($sql_hosts as $host) {
						$parent = $host['parent'];
						$tree   = html_escape($host['name']) . ' / ';

						while ($parent != 0) {
							$sql_parent = db_fetch_row_prepared('SELECT parent, title FROM graph_tree_items WHERE id = ?', [(int) $parent]);

							if (!is_array($sql_parent)) {
								break;
							}

							$parent = $sql_parent['parent'];
							$tree .= html_escape($sql_parent['title']) . ' / ';
						}

						$panel['detail'] .= sprintf('<a class="linkEditMain" href="%stree.php?action=edit&id=%d">Node: %s | Tree: %s</a><br/>', html_escape($config['url_path']), $host['gtid'], html_escape($host['description']), $tree);
					}
				}
			}
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND host.id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT id, description
			FROM host
			WHERE disabled != 'on'
			$q_host_cond
			AND id NOT IN (
				SELECT DISTINCT host_id
				FROM graph_local
			)
			AND snmp_version != 0");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		$color = read_config_option('intropage_alert_without_graph');

		$panel['detail'] .= '<h4>' . __('Devices without Graphs - %s', $sql_count, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span></h4>';

		if (cacti_sizeof($data)) {
			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			foreach ($data as $row) {
				$panel['detail'] .= sprintf('<a class="linkEditMain" href="%shost.php?action=edit&amp;id=%d">%s (ID: %d)</a><br/>', html_escape($config['url_path']), $row['id'], html_escape($row['description']), $row['id']);
			}
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND host.id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT id, description
			FROM host
			WHERE disabled != 'on'
			$q_host_cond
			AND id NOT IN (
				SELECT DISTINCT host_id
				FROM graph_tree_items
			)");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		$color = read_config_option('intropage_alert_without_tree');

		$panel['detail'] .= '<h4>' . __('Devices without tree - %s', $sql_count, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span></h4>';

		if (cacti_sizeof($data)) {
			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			foreach ($data as $row) {
				$panel['detail'] .= sprintf('<a class="linkEditMain" href="%shost.php?action=edit&amp;id=%d">%s (ID: %d)</a><br/>', html_escape($config['url_path']), $row['id'], html_escape($row['description']), $row['id']);
			}
		}
	}

	if ($allowed_devices !== false || $simple_perms) {
		if (!$simple_perms) {
			$q_host_cond = 'AND host.id ' . $host_cond;
		}

		$data = db_fetch_assoc("SELECT id, description
			FROM host
			WHERE disabled != 'on'
			$q_host_cond
			AND (snmp_community ='public' OR snmp_community='private')
			AND snmp_version IN (1,2)
			ORDER BY description");

		$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

		$color = read_config_option('intropage_alert_default_community');

		$panel['detail'] .= '<h4>' . __('Devices with default public/private community - %s', $sql_count, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span></h4>';

		if (cacti_sizeof($data)) {
			if ($color == 'red') {
				$panel['alarm'] = 'red';
			} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
				$panel['alarm'] = 'yellow';
			}

			foreach ($data as $row) {
				$panel['detail'] .= sprintf('<a class="linkEditMain" href="%shost.php?action=edit&amp;id=%d">%s (ID: %d)</a><br/>', html_escape($config['url_path']), $row['id'], html_escape($row['description']), $row['id']);
			}
		}
	}

	$data = db_fetch_assoc('SELECT
		gt.id, gt.name, COUNT(DISTINCT graphs.local_graph_id) AS graphs,
		graphs.items AS graph_items, templates.items AS template_items
		FROM graph_templates AS gt
		INNER JOIN (SELECT
			graph_template_id, COUNT(*) AS items
			FROM graph_templates_item
			WHERE
			local_graph_id = 0
			GROUP BY graph_template_id
		) AS templates
		ON gt.id=templates.graph_template_id
		LEFT JOIN (SELECT
			graph_template_id, local_graph_id, COUNT(*) AS items
			FROM graph_templates_item AS gti
			WHERE local_graph_id > 0
			GROUP BY graph_template_id, local_graph_id
		) AS graphs
		ON gt.id = graphs.graph_template_id
		GROUP BY gt.id
		HAVING templates.items != graphs.items');

	$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

	$panel['detail'] .= '<h4>' . __('Graph items/template items issue - %s', $sql_count, 'intropage') . '<span class="inpa_sq color_red"></span></h4>';

	if (cacti_sizeof($data)) {
		$panel['alarm'] = 'red';

		$panel['detail'] .= '<table class="w60">';
		$panel['detail'] .= '<tr><th>' . __('Graph template', 'intropage') . '</th>';
		$panel['detail'] .= '<th class="right">' . __('Graphs', 'intropage') . '</th>';
		$panel['detail'] .= '<th class="right">' . __('Graph items', 'intropage') . '</th>';
		$panel['detail'] .= '<th class="right">' . __('Template items', 'intropage') . '</th></tr>';

		foreach ($data as $row) {
			$panel['detail'] .= '<tr><td>';

			if ($console_access) {
				$panel['detail'] .= '<a class="linkEditMain" href="' . html_escape($config['url_path']) .
					'graph_templates.php?action=template_edit&id=' . $row['id'] . '">' . html_escape($row['name']) . '</a></td>';
			} else {
				$panel['detail'] .= html_escape($row['name']) . '</td>';
			}
			$panel['detail'] .= '<td class="right">' . $row['graphs'] . '</td>';
			$panel['detail'] .= '<td class="right">' . $row['graph_items'] . '</td>';
			$panel['detail'] .= '<td class="right">' . $row['template_items'] . '</td></tr>';
		}

		$panel['detail'] .= '</table>';
	}

	// plugin monitor - host without monitoring
	if (api_plugin_is_enabled('monitor')) {
		if ($allowed_devices !== false || $simple_perms) {
			if (!$simple_perms) {
				$q_host_cond = 'AND host.id ' . $host_cond;
			}

			$data = db_fetch_assoc("SELECT id, description, hostname
				FROM host
				WHERE monitor != 'on'
				$q_host_cond
				");

			$sql_count  = ($data === false) ? __('N/A', 'intropage') : cacti_count($data);

			$color = read_config_option('intropage_alert_without_monitoring');

			$panel['detail'] .= '<h4>' . __('Plugin Monitor - Unmonitored hosts - %s', $sql_count, 'intropage') . '<span class="inpa_sq color_' . $color . '"></span></h4>';

			if (cacti_sizeof($data)) {
				if ($color == 'red') {
					$panel['alarm'] = 'red';
				} elseif ($panel['alarm'] == 'green' && $color == 'yellow') {
					$panel['alarm'] = 'yellow';
				}

				foreach ($data as $row) {
					$panel['detail'] .= sprintf('<a class="linkEditMain" href="%shost.php?action=edit&amp;id=%d">%s %s (ID: %d)</a><br/>', html_escape($config['url_path']), $row['id'], html_escape($row['description']), html_escape($row['hostname']), $row['id']);
				}
			}
		}
	}

	$cpu_cores = 0;

	if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
		$output = shell_exec('powershell -Command "Get-WmiObject Win32_Processor | Select-Object NumberOfLogicalProcessors"');

		if (!is_null($output) && $output !== false) {
			preg_match_all('/\d+/', $output, $matches);
			$cpu_cores = array_sum($matches[0]);
		}
	} elseif (substr_count(strtolower(PHP_OS), 'darwin')) {
		$cpu_cores = shell_exec('sysctl -n hw.ncpu');
	} else {
		if (file_exists('/usr/bin/nproc')) {
			$cpu_cores = shell_exec('/usr/bin/nproc');
		} elseif (file_exists('/bin/nproc')) {
			$cpu_cores = shell_exec('/bin/nproc');
		} else {
			$output = shell_exec('nproc');

			if (!is_null($output) && $output !== false) {
				$cpu_cores = $output;
			}
		}
	}
	$cpu_cores = trim((string) $cpu_cores);

	$sett  = db_fetch_row('SELECT processes, threads FROM poller WHERE id = 1');

	if (!is_array($sett)) {
		$sett = ['processes' => 0, 'threads' => 0];
	}
	$color = 'green';
	$text  = __('OK', 'intropage');

	if ($cpu_cores == 0) {
		if ($sett['processes'] == 1 || $sett['threads'] == 1) {
			$color = 'yellow';
			$text  = 'Cannot determine number of CPU cores. You have set only 1 process or thread for poller. You may have performance problems.';
		}
	} elseif ($cpu_cores == 1 && ($sett['processes'] == 1 || $sett['threads'] == 1)) {
		$color = 'yellow';
		$text  = 'You have set only 1 process or thread for poller. You may have performance problems. Try to increase poller processes or threads.';
		$total_errors++;
	} elseif ($cpu_cores > 1) {
		if ($sett['processes'] == 1 || $sett['threads'] == 1) {
			$color = 'red';
			$text  = 'You have set only 1 process or thread for poller. You may have performance problems. Try to increase poller processes or threads.';
			$total_errors++;
		} elseif ($sett['processes'] / $cpu_cores < 0.4 || $sett['threads'] / $cpu_cores < 0.4) {
			$color = 'yellow';
			$text  = 'You are using less than half of CPU cores. For better performance, consider increasing poller processes or threads. ';
		}
	}

	$panel['detail'] .= '<span class="inpa_sq color_' . $color . '"></span>' . __('Server CPU cores / processes / threads: %s / %s / %s', $cpu_cores, $sett['processes'], $sett['threads'], 'intropage');
	$panel['detail'] .= display_tooltip($text) . '<br/>';

	$notify      = db_fetch_cell("SELECT COUNT(*) FROM settings WHERE name = 'notify_admin' AND value='on'");
	$admin_email = db_fetch_cell("SELECT email_address FROM user_auth WHERE username = 'admin' LIMIT 1");
	$text        = 'Administrator can be notified by email about problems. It is therefore necessary to set the admin account email address and at the same time enable notifications in Settings - Mail/Reporting/DNS';

	if (!$notify && $admin_email == '') {
		$panel['detail'] .= '<span class="inpa_sq color_red"></span>' . __('Notify admin is disabled and admin email is not set', 'intropage');
		$panel['detail'] .= display_tooltip($text) . '<br/>';
		$total_errors++;
		$panel['alarm'] = 'red';
	} elseif ($notify || $admin_email == '') {
		$panel['detail'] .= '<span class="inpa_sq color_yellow"></span>' . __('Notify admin is disabled or admin email is not set', 'intropage');
		$panel['detail'] .= display_tooltip($text) . '<br/>';
		$total_errors++;

		if ($panel['alarm'] == 'green') {
			$panel['alarm'] = 'yellow';
		}
	}

	if ($total_errors > 0) {
		$panel['detail'] = '<span class="txt_big">' . __('Found %s problems', $total_errors, 'intropage') . '</span><br/>' . $panel['detail'];
	} else {
		$panel['detail'] = '<span class="txt_big">' . __('Everything OK', 'intropage') . '</span><br/>' . $panel['detail'];
	}

	return $panel;
}

// ------------------------------------ analyse_sites_detail----------------------------------------------
/**
 * Detail-view renderer for the 'analyse_sites' panel, showing an
 * expanded list of the sites. Called via the
 * panel definition's 'details_func' when the user opens the panel's
 * detail view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 */


function analyse_sites_detail(): array
{
	global $config;

	if (isset($_SESSION['sess_user_id'])) {
		$important_period = read_user_setting('intropage_important_period', read_config_option('intropage_important_period'), false, $_SESSION['sess_user_id']);
	} else {
		$admin_user       = read_config_option('admin_user');
		$important_period = read_user_setting('intropage_important_period', read_config_option('intropage_important_period'), false, $admin_user);
	}

	if ($important_period == -1) {
		$important_period = time();
	}

	$panel = [
		'name'   => __('Analyze Tree, Graphs, Hosts', 'intropage'),
		'alarm'  => 'grey',
		'detail' => '',
	];

	if ($important_period == -1) {
		$important_period = time();
	}

	$sites = db_fetch_assoc('SELECT site_id, count(id) as devices
		FROM host GROUP BY site_id ORDER BY devices DESC');

	if (cacti_sizeof($sites) > 0) {

		$maint_count = 0;
		$panel['detail']  = '<table class="cactiTable">';
		$panel['detail'] .=
			'<tr class="tableHeader">' .
				'<th class="left">' . __('Site', 'intropage') . '</th>' .
				'<th class="left">' . __('Total', 'intropage') . '</th>' .
				'<th class="left">' . __('Up', 'intropage') . '</th>' .
				'<th class="left">' . __('Down', 'intropage') . '</th>';

		if (api_plugin_is_enabled('thold')) {
			$panel['detail'] .= '<th class="left">' . __('Thold', 'intropage') . '</th>';
		}

		if (api_plugin_is_enabled('maint')) {
			$panel['detail'] .= '<th class="left">' . __('Maintenance', 'intropage') . '</th>';
		}

		$panel['detail'] .= '</tr>';

		foreach ($sites as $site) {
			$row = db_fetch_row('SELECT name,
				SUM(status = 3 or status = 2) AS up,
				SUM(status = 1) AS down,
				count(host.id) as total
				FROM host
				LEFT JOIN sites
				ON host.site_id = sites.id
				WHERE site_id = ' . $site['site_id']);

			if ($site['site_id'] == 0) {
				$row['name'] = __('Without site', 'intropage');
			}

			$panel['detail'] .= sprintf(
				'<tr><td>%s</td><td>%d</td><td>%d</td><td>%d</td>',
				$row['name'],
				$row['total'],
				$row['up'],
				$row['down']
			);

			if (api_plugin_is_enabled('thold')) {

				$tholds = db_fetch_cell_prepared(
					"SELECT
					COUNT(DISTINCT CASE
					WHEN td.thold_alert != 0 OR td.bl_alert > 0
					THEN td.id
					END) AS breached_or_triggered
					FROM thold_data td
					INNER JOIN graph_local gl
					ON gl.id = td.local_graph_id
					INNER JOIN host h
					ON h.id = gl.host_id
					WHERE h.status = 3
					AND td.thold_enabled = 'on'
					AND td.thold_per_enabled = 'on'
					AND h.site_id = ?",
					[$site['site_id']]
				);

				$panel['detail'] .= sprintf('<td>%d</td>', $tholds);
			}

			if (api_plugin_is_enabled('maint')) {

				$sched_actual = [];

				$sched = db_fetch_assoc("SELECT *
					FROM plugin_maint_schedules
					WHERE enabled = 'on'");

				foreach ($sched as $sc) {

					$t = time();

					switch ($sc['mtype']) {
						case 1:
							if ($t > $sc['stime'] && $t < $sc['etime']) {
								$sched_actual[] = $sc['id'];
							}

							break;
						case 2: // Recurring
							if ($sc['etime'] < $t) {
								if ($sc['minterval'] <= 0 || $sc['minterval'] % 86400 !== 0) {
									break;
								}

								$starttimelocal = (new DateTime('@' . strval($sc['stime'])))->setTimezone(new DateTimeZone(date_default_timezone_get()));
								$endtimelocal   = (new DateTime('@' . strval($sc['etime'])))->setTimezone(new DateTimeZone(date_default_timezone_get()));
								$nowtime        = new DateTime();
								// add interval days
								$addday = new DateInterval('P' . strval($sc['minterval'] / 86400) . 'D');

								while ($endtimelocal < $nowtime) {
									$starttimelocal = $starttimelocal->add($addday);
									$endtimelocal   = $endtimelocal->add($addday);
								}

								$sc['stime'] = $starttimelocal->getTimestamp();
								$sc['etime'] = $endtimelocal->getTimestamp();
							}

							if ($t > $sc['stime'] && $t < $sc['etime']) {
								$sched_actual[] = $sc['id'];
							}

							break;
					}
				}

				foreach ($sched_actual as $sch) {

					$maint_count = db_fetch_cell_prepared(
						'SELECT COUNT(*)
							FROM plugin_maint_hosts AS pmh
							LEFT JOIN host AS h ON h.id=pmh.host
							WHERE pmh.schedule = ?
							AND h.site_id = ?',
						[$sch, $site['site_id']]
					);
				}

				$panel['detail'] .= sprintf('<td>%d</td>', $maint_count);

			}
		}
		$panel['detail'] .= '</table>';
	} else {
		$panel['detail'] .= __('No devices found', 'intropage');
	}

	return $panel;
}
