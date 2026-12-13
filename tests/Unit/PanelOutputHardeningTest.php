<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Panel output is limited to what the viewer may see and shown as text:
 * the MacTrack Sites detail checks the plugin and its realms, the Analyze
 * detail lists only the devices its duplicate counts were taken over, and
 * the NTP/DNS and Info panels escape configured and system values.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/mactrack.php';
require_once __DIR__ . '/../../panellib/analyze.php';
require_once __DIR__ . '/../../panellib/misc.php';
require_once __DIR__ . '/../../panellib/system.php';

if (!function_exists('cacti_gethostinfo')) {
	function cacti_gethostinfo($hostname, $type = DNS_ALL) {
		$GLOBALS['__test_hostinfo_names'][] = $hostname;

		return $GLOBALS['__test_hostinfo'] ?? false;
	}
}

if (!defined('CACTI_VERSION')) {
	define('CACTI_VERSION', $GLOBALS['config']['cacti_version'] ?? '1.2.30');
}

if (!function_exists('date_time_format')) {
	function date_time_format() {
		return 'Y-m-d H:i:s';
	}
}

if (!function_exists('config_value_exists')) {
	function config_value_exists($name) {
		return false;
	}
}

if (!function_exists('display_tooltip')) {
	function display_tooltip($text) {
		return '';
	}
}

if (!function_exists('cacti_escapeshellcmd')) {
	function cacti_escapeshellcmd($string) {
		return escapeshellcmd($string);
	}
}

/**
 * Returns the data save_panel_result() stored for the panel.
 *
 * @return string The stored panel data.
 */
function hardening_saved_data(): string {
	$saves = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => $call['fn'] === 'db_execute_prepared'
		&& str_contains($call['sql'], 'UPDATE plugin_intropage_panel_data')));

	return (string) ($saves[0]['params'][0] ?? '');
}

beforeEach(function () {
	$GLOBALS['__test_db_calls'] = [];
	$GLOBALS['__test_config']   = [];
});

afterEach(function () {
	unset(
		$GLOBALS['__test_enabled_plugins'],
		$GLOBALS['__test_realms'],
		$GLOBALS['__test_query'],
		$GLOBALS['__test_simple_perms'],
		$GLOBALS['__test_allowed_devices'],
		$GLOBALS['__test_hostinfo'],
		$GLOBALS['__test_hostinfo_names'],
		$GLOBALS['__test_fetch_row']
	);

	$GLOBALS['__test_config'] = [];
});

describe('mactrack_sites_detail', function () {
	beforeEach(function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			$GLOBALS['__test_db_calls'][] = ['fn' => $kind, 'sql' => $sql, 'params' => $params];

			return $kind === 'assoc' ? [['site_name' => '<b>HQ</b>', 'total_devices' => 3, 'total_ips' => 4, 'total_user_ports' => 5,
				'total_oper_ports' => 6, 'total_macs' => 7, 'total_device_errors' => 1]] : [];
		};
	});

	it('reports MacTrack as missing without reading its tables', function () {
		$panel = mactrack_sites_detail();

		expect($panel['alarm'])->toBe('grey')
			->and($panel['detail'])->toBe('MacTrack Plugin not Installed/Running')
			->and($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('shows no sites to a user without a MacTrack realm', function () {
		$GLOBALS['__test_enabled_plugins'] = ['mactrack' => true];

		$panel = mactrack_sites_detail();

		expect($panel['alarm'])->toBe('grey')
			->and($panel['detail'])->toBe('You don\'t have plugin permission')
			->and($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('lists the sites to a user holding either MacTrack realm', function (string $realm) {
		$GLOBALS['__test_enabled_plugins'] = ['mactrack' => true];
		$GLOBALS['__test_realms']          = [$realm => true];

		$panel = mactrack_sites_detail();

		expect($panel['alarm'])->toBe('red')
			->and($panel['detail'])->toContain('<th class="right">Device Errors</th>')
			->and($panel['detail'])->toContain('&lt;b&gt;HQ&lt;/b&gt;');
	})->with(['mactrack_view_sites.php', 'mactrack_devices.php']);

	it('says so when MacTrack has no sites', function () {
		$GLOBALS['__test_enabled_plugins'] = ['mactrack' => true];
		$GLOBALS['__test_realms']          = ['mactrack_view_sites.php' => true];
		$GLOBALS['__test_query']           = fn ($kind, $sql, $params) => [];

		$panel = mactrack_sites_detail();

		expect($panel['alarm'])->toBe('green')
			->and($panel['detail'])->toBe('No mactrack sites found');
	});
});

describe('analyse_tree_host_graph_detail duplicate lists', function () {
	beforeEach(function () {
		$_SESSION['sess_user_id'] = 5;

		$GLOBALS['__test_fetch_row'] = ['processes' => 2, 'threads' => 2];
		$GLOBALS['__test_lists']     = [];

		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (str_contains($sql, 'GROUP BY hostname,snmp_port')) {
				return [['NoDups' => 2, 'hostname' => 'h1', 'snmp_port' => 161]];
			}

			if (str_contains($sql, 'GROUP BY description') && str_contains($sql, 'NoDups')) {
				return [['NoDups' => 2, 'description' => 'd1']];
			}

			if (str_contains($sql, 'SELECT id, description, hostname')) {
				$GLOBALS['__test_lists'][] = ['sql' => $sql, 'params' => $params];

				return [['id' => 7, 'description' => 'd1', 'hostname' => 'h1']];
			}

			return $kind === 'assoc' ? [] : ($kind === 'row' ? $GLOBALS['__test_fetch_row'] : 0);
		};
	});

	afterEach(function () {
		unset($GLOBALS['__test_lists'], $_SESSION['sess_user_id']);
	});

	it('lists only the allowed, enabled devices of a duplicate', function () {
		$GLOBALS['__test_simple_perms']    = false;
		$GLOBALS['__test_allowed_devices'] = [['id' => 3], ['id' => 7]];

		$panel = analyse_tree_host_graph_detail();

		expect($GLOBALS['__test_lists'])->toHaveCount(2)
			->and($GLOBALS['__test_lists'][0]['params'])->toBe(['h1', 161])
			->and($GLOBALS['__test_lists'][1]['params'])->toBe(['d1']);

		foreach ($GLOBALS['__test_lists'] as $list) {
			expect($list['sql'])->toContain("AND disabled != 'on'")
				->and($list['sql'])->toMatch('/AND id\s+IN \(3,7\)/');
		}

		// Each listed device links to its own edit page
		expect(substr_count($panel['detail'], 'host.php?action=edit&amp;id=7"'))->toBe(2);
	});

	it('lists every enabled device of a duplicate for a simple-permission user', function () {
		$GLOBALS['__test_simple_perms'] = true;

		analyse_tree_host_graph_detail();

		foreach ($GLOBALS['__test_lists'] as $list) {
			expect($list['sql'])->toContain("AND disabled != 'on'")
				->and($list['sql'])->not->toContain(' IN (');
		}
	});
});

describe('ntp_dns', function () {
	it('shows invalid settings as text', function () {
		$label = '<b>' . str_repeat('a', 64) . '</b>';

		$GLOBALS['__test_config'] = [
			'intropage_ntp_server' => $label,
			'intropage_dns_host'   => '<i>dns</i>',
		];

		ntp_dns(['id' => 1, 'data' => ''], 1);

		$data = hardening_saved_data();

		expect($data)->toContain('Wrong NTP server configured - &lt;b&gt;' . str_repeat('a', 64) . '&lt;/b&gt;')
			->and($data)->toContain('DNS hostname (&lt;i&gt;dns&lt;/i&gt;) resolving failed.')
			->and($data)->not->toContain('<b>')
			->and($data)->not->toContain('<i>')
			->and($GLOBALS['__test_hostinfo_names'])->toBe(['<i>dns</i>']);
	});

	it('queries the configured servers as given and shows them escaped', function () {
		// The reserved .invalid domain never resolves, so no NTP query is sent
		$GLOBALS['__test_config'] = [
			'intropage_ntp_server' => '<b>ntp</b>.invalid',
			'intropage_dns_host'   => 'cacti.example',
		];
		$GLOBALS['__test_hostinfo'] = [['ip' => '192.0.2.1']];

		ntp_dns(['id' => 1, 'data' => ''], 1);

		$data = hardening_saved_data();

		expect($data)->toContain('Server: &lt;b&gt;ntp&lt;/b&gt;.invalid')
			->and($data)->toContain('Timestamp: error</td>')
			->and($data)->toContain('DNS hostname (cacti.example) resolving ok.')
			->and($GLOBALS['__test_hostinfo_names'])->toBe(['cacti.example']);
	});
});

describe('info', function () {
	beforeEach(function () {
		$GLOBALS['poller_options'] = [1 => 'cmd.php', 2 => 'spine'];

		$this->spine = sys_get_temp_dir() . '/intropage-spine-' . bin2hex(random_bytes(6));

		file_put_contents($this->spine, "#!/bin/sh\necho 'SPINE 0.0.0 <b>build</b>'\n");
		chmod($this->spine, 0700);
	});

	afterEach(function () {
		@unlink($this->spine);

		unset($GLOBALS['poller_options']);
	});

	it('runs the configured spine binary and shows system values as text', function () {
		$GLOBALS['__test_config'] = ['poller_type' => 2, 'path_spine' => $this->spine];

		info(['id' => 1, 'data' => ''], 1);

		$data   = hardening_saved_data();
		$system = html_escape(function_exists('php_uname') ? php_uname() : PHP_OS);

		expect($data)->toContain('Spine version: SPINE 0.0.0 &lt;b&gt;build&lt;/b&gt;')
			->and($data)->toContain('title="' . $system . '"')
			->and($data)->toContain('Running on: ' . $system . '</td>');
	})->skip(PHP_OS_FAMILY === 'Windows', 'needs a shell script as the spine binary');
});
