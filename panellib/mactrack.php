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
 * Registers the 'mactrack' panel category and its 'MacTrack Plugin'
 * (device status summary) and 'MacTrack Sites' (per-site statistics)
 * panels with the panel library. Called from initialize_panel_library()
 * while building the full set of available dashboard panels.
 *
 * @return array The panel definitions provided by this file, keyed by
 *               panel id.
 *
 * @global array $registry Populated here with this file's 'mactrack'
 *                         category metadata.
 */
function register_mactrack(): array {
	global $registry;

	$registry['mactrack'] = [
		'name'        => __('MacTrack Panels', 'intropage'),
		'description' => __('Panels that provide information about Cacti\'s MacTrack plugins.', 'intropage')
	];

	$panels = [
		'mactrack' => [
			'name'         => __('MacTrack Plugin', 'intropage'),
			'description'  => __('Various MacTrack collection and site statistics.', 'intropage'),
			'class'        => 'mactrack',
			'level'        => PANEL_USER,
			'refresh'      => 900,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 28,
			'alarm'        => 'green',
			'requires'     => 'mactrack',
			'update_func'  => 'mactrack',
			'details_func' => false,
			'trends_func'  => false
		],
		'mactrack_sites' => [
			'name'         => __('MacTrack Sites', 'intropage'),
			'description'  => __('Various MacTrack Site statistics.', 'intropage'),
			'class'        => 'mactrack',
			'level'        => PANEL_USER,
			'refresh'      => 900,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'quarter-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'priority'     => 27,
			'alarm'        => 'grey',
			'requires'     => 'mactrack',
			'update_func'  => 'mactrack_sites',
			'details_func' => 'mactrack_sites_detail',
			'trends_func'  => false
		],
	];

	return $panels;
}

// ------------------------------------ mactrack -----------------------------------------------------
/**
 * Data-update function for the 'mactrack' panel: summarizes MacTrack
 * device status counts (up/down/error/unknown/disabled) as a pie chart,
 * setting the panel's alarm color based on problem device counts, or
 * reports that the MacTrack plugin isn't installed/the user lacks
 * permission. Called from intropage_gather_stats()/get_panel() via the
 * panel definition's 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to check permissions and save the
 *                       result.
 *
 * @return void
 *
 * @global array $config Reserved/declared for parity with other panel
 *                       functions in this file; not used directly
 *                       here.
 */
function mactrack($panel, $user_id): void {
	global $config;

	$panel['alarm'] = 'green';

	if (!api_plugin_is_enabled('mactrack')) {
		$panel['alarm'] = 'grey';
		$panel['data']  = __('MacTrack Plugin not Installed/Running', 'intropage');
	} elseif (intropage_user_realm_auth('mactrack_view_sites.php', (int) $user_id) || intropage_user_realm_auth('mactrack_devices.php', (int) $user_id)) {
		// mactrack is running and you have permission
		$m_all  = db_fetch_cell('SELECT COUNT(host_id) FROM mac_track_devices');
		$m_up   = db_fetch_cell("SELECT COUNT(host_id) FROM mac_track_devices WHERE snmp_status='3'");
		$m_down = db_fetch_cell("SELECT COUNT(host_id) FROM mac_track_devices WHERE snmp_status='1'");
		$m_disa = db_fetch_cell("SELECT COUNT(host_id) FROM mac_track_devices WHERE snmp_status='-2'");
		$m_err  = db_fetch_cell("SELECT COUNT(host_id) FROM mac_track_devices WHERE snmp_status='4'");
		$m_unkn = db_fetch_cell("SELECT COUNT(host_id) FROM mac_track_devices WHERE snmp_status='0'");

		if ($m_down > 0 || $m_err > 0 || $m_unkn > 0) {
			$panel['alarm'] = 'red';
		} elseif ($m_disa > 0) {
			$panel['alarm'] = 'yellow';
		}

		$panel['data']  = __('All: %s', $m_all, 'intropage') . ' | ';
		$panel['data'] .= __('Up: %s', $m_up, 'intropage') . ' | ';
		$panel['data'] .= __('Down: %s', $m_down, 'intropage') . ' | ';
		$panel['data'] .= __('Error: %s', $m_err, 'intropage') . ' | ';
		$panel['data'] .= __('Unknown: %s', $m_unkn, 'intropage') . ' | ';
		$panel['data'] .= __('Disabled: %s', $m_disa, 'intropage') . ' | ';

		$graph =  ['pie' => [
			'title' => __('MacTrack', 'intropage'),
			'label' => [
				__('Up', 'intropage'),
				__('Down', 'intropage'),
				__('Error', 'intropage'),
				__('Unknown', 'intropage'),
				__('Disabled', 'intropage'),
			],
			'data' => [$m_up, $m_down, $m_err, $m_unkn, $m_disa]]
		];

		$panel['data'] = intropage_prepare_graph($graph, $user_id);
	} else {
		$panel['data'] =  __('You don\'t have plugin permission', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

// ------------------------------------ mactrack sites -----------------------------------------------------
/**
 * Data-update function for the 'mactrack_sites' panel: renders a table
 * of MacTrack sites with their device/IP/port/MAC/error counts, or
 * reports that the MacTrack plugin isn't installed/the user lacks
 * permission. Called from intropage_gather_stats()/get_panel() via the
 * panel definition's 'update_func'.
 *
 * @param array $panel   The panel's current definition/data row.
 * @param int   $user_id The id of the user the panel is being rendered
 *                       for, used to determine the row limit and save
 *                       the result.
 *
 * @return void
 *
 * @global array $config Reserved/declared for parity with other panel
 *                       functions in this file; not used directly
 *                       here.
 */
function mactrack_sites($panel, $user_id): void {
	global $config;

	$lines = get_panel_lines_count($panel['height'], $user_id);

	$panel['alarm'] = 'green';

	if (!api_plugin_is_enabled('mactrack')) {
		$panel['alarm'] = 'grey';
		$panel['data']  = __('MacTrack Plugin not Installed/Running', 'intropage');
	} elseif (intropage_user_realm_auth('mactrack_view_sites.php', (int) $user_id) || intropage_user_realm_auth('mactrack_devices.php', (int) $user_id)) {
		$panel['data'] = '<table class="cactiTable">' .
			'<tr class="tableHeader">' .
				'<td class="left">' . __('Site', 'intropage') . '</td>' .
				'<td class="right">' . __('Devices', 'intropage') . '</td>' .
				'<td class="right">' . __('IPs', 'intropage') . '</td>' .
				'<td class="right">' . __('Ports', 'intropage') . '</td>' .
				'<td class="right">' . __('Ports up', 'intropage') . '</td>' .
				'<td class="right">' . __('MACs', 'intropage') . '</td>' .
				'<td class="right">' . __('Device Errors', 'intropage') . '</td>' .
			'</tr>';

		$data = db_fetch_assoc('SELECT site_name, total_devices, total_device_errors,
			total_macs, total_ips, total_oper_ports, total_user_ports
			FROM mac_track_sites
			ORDER BY total_devices DESC
			LIMIT ' . $lines);

		if (cacti_sizeof($data)) {
			foreach ($data as $site) {
				$row = '<tr>' .
					'<td class="left">' . html_escape($site['site_name']) . '</td>' .
					'<td class="right">' . $site['total_devices'] . '</td>' .
					'<td class="right">' . $site['total_ips'] . '</td>' .
					'<td class="right">' . $site['total_user_ports'] . '</td>' .
					'<td class="right">' . $site['total_oper_ports'] . '</td>' .
					'<td class="right">' . $site['total_macs'] . '</td>' .
					'<td class="right">' . $site['total_device_errors'] . '<span class="inpa_sq color_red"></span></td>' .
				'</tr>';

				$panel['data'] .= $row;
			}

			$panel['data'] .= '</table>';
		} else {
			$panel['data'] = __('No mactrack sites found', 'intropage');
		}
	} else {
		$panel['data'] =  __('You don\'t have plugin permission', 'intropage');
	}

	save_panel_result($panel, $user_id);
}

// ------------------------------------ mactrack sites -----------------------------------------------------
/**
 * Detail-view renderer for the 'mactrack_sites' panel, showing an
 * expanded view of MacTrack site statistics. Called via the panel
 * definition's 'details_func' when the user opens the panel's detail
 * view.
 *
 * @return array The populated $panel array, including the rendered
 *               'detail' HTML.
 *
 * @global array $config          Reserved/declared for parity with
 *                                other panel functions in this file;
 *                                not used directly here.
 * @global bool  $console_access  Reserved/declared for parity with
 *                                other panel functions in this file;
 *                                not used directly here.
 */
function mactrack_sites_detail(): array {
	global $config, $console_access;

	$panel = [
		'name'   => __('MacTrack Sites', 'intropage'),
		'alarm'  => 'green',
		'detail' => '',
	];

	if (!api_plugin_is_enabled('mactrack')) {
		$panel['alarm']  = 'grey';
		$panel['detail'] = __('MacTrack Plugin not Installed/Running', 'intropage');
	} elseif (!api_plugin_user_realm_auth('mactrack_view_sites.php') && !api_plugin_user_realm_auth('mactrack_devices.php')) {
		$panel['alarm']  = 'grey';
		$panel['detail'] = __('You don\'t have plugin permission', 'intropage');
	} else {
		$panel['detail'] = '<table class="cactiTable">' .
			'<tr class="tableHeader">' .
			'<th class="left">' . __('Site', 'intropage') . '</th>' .
			'<th class="right">' . __('Devices', 'intropage') . '</th>' .
			'<th class="right">' . __('IPs', 'intropage') . '</th>' .
			'<th class="right">' . __('Ports', 'intropage') . '</th>' .
			'<th class="right">' . __('Ports up', 'intropage') . '</th>' .
			'<th class="right">' . __('MACs', 'intropage') . '</th>' .
			'<th class="right">' . __('Device Errors', 'intropage') . '</th>' .
		'</tr>';

		$data = db_fetch_assoc('SELECT *
			FROM mac_track_sites
			ORDER BY total_devices DESC');

		if (cacti_sizeof($data)) {
			foreach ($data as $site) {
				$row = '<tr>' .
					'<td class="left">' . html_escape($site['site_name']) . '</td>' .
					'<td class="right">' . $site['total_devices'] . '</td>' .
					'<td class="right">' . $site['total_ips'] . '</td>' .
					'<td class="right">' . $site['total_user_ports'] . '</td>' .
					'<td class="right">' . $site['total_oper_ports'] . '</td>' .
					'<td class="right">' . $site['total_macs'] . '</td>' .
					'<td class="right">' . $site['total_device_errors'] . '<span class="inpa_sq color_red"></span></td>' .
				'</tr>';

				if ($site['total_device_errors'] > 0) {
					$panel['alarm'] = 'red';
				}

				$panel['detail'] .= $row;
			}

			$panel['detail'] .= '</table>';
		} else {
			$panel['detail'] = __('No mactrack sites found', 'intropage');
		}
	}

	return $panel;
}
