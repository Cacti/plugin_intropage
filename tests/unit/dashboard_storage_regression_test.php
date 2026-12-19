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

require_once __DIR__ . '/../../setup.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/database.php';
require_once __DIR__ . '/../../includes/settings.php';
require_once __DIR__ . '/../../panellib/command.php';

beforeEach(function () {
	$_SESSION['sess_user_id']   = 807;
	$GLOBALS['__test_db_calls'] = [];
	$GLOBALS['__test_saves']    = [];
	$GLOBALS['__test_request']  = [];
	$GLOBALS['__test_columns']['plugin_intropage_user_auth.permissions'] = true;

	$GLOBALS['__test_query'] = static function ($kind, $sql, $params) {
		if (str_contains($sql, 'FROM plugin_intropage_user_auth')) {
			return json_encode(array_fill_keys(command_preset_panels(), 'on'));
		}

		if (str_contains($sql, 'FROM plugin_intropage_panel_definition')) {
			$id    = $params[0] ?? 'command_site_map';
			$panel = register_command()[$id] + ['panel_id' => $id];

			return $kind === 'assoc' ? [$panel] : $panel;
		}

		if (str_contains($sql, 'FROM plugin_intropage_panel_data') && $params === ['command_collectors']) {
			return 91;
		}

		return $kind === 'cell' ? '' : [];
	};
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__test_columns']['plugin_intropage_user_auth.permissions']);
});

it('stores the preset height on a new command panel', function ($id) {
	intropage_create_panel_data($id);

	expect($GLOBALS['__test_saves'][0]['row']['height'] ?? 'normal')->toBe('double');
})->with(['command_site_map', 'command_degraded']);

it('reuses the existing system collector row when adding it to another dashboard', function () {
	expect(intropage_create_panel_data('command_collectors'))->toBe(91)
		->and($GLOBALS['__test_saves'])->toBe([]);
});

it('writes a valid SQL timestamp when creating panel data', function ($path) {
	if ($path === 'preset') {
		intropage_create_panel_data('command_site_map');
	} elseif ($path === 'permissions') {
		intropage_save_user_permissions(807);
	} else {
		$panel = get_panel('command_site_map', 807);

		expect($panel['last'])->toBeInt();
	}

	expect($GLOBALS['__test_saves'])->toHaveCount(1);

	$row = $GLOBALS['__test_saves'][0]['row'];

	// The column defaults to CURRENT_TIMESTAMP if the insert omits it.
	if (array_key_exists('last_update', $row)) {
		$stamp = (string) $row['last_update'];

		expect($stamp)->toMatch('/^[1-9]\d{3}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/')
			->and(strtotime($stamp))->toBeGreaterThan(0);
	}
})->with(['preset', 'permissions', 'lookup']);

it('does not declare a literal default on a permissions blob', function () {
	unset($GLOBALS['__test_query']);
	$GLOBALS['__test_created_tables'] = [];

	intropage_initialize_database();

	foreach (['plugin_intropage_user_auth', 'plugin_intropage_user_group_auth'] as $table) {
		$columns = array_column($GLOBALS['__test_created_tables'][$table]['columns'], null, 'name');

		expect($columns['permissions']['default'] ?? null)->toBeNull();
	}

	expect(plugin_test_read_source('includes/database.php'))->not->toMatch('/permissions\s+BLOB\s+default\s+["\']/i');
});

if (!function_exists('get_username')) {
	function get_username($id) {
		return 'owner' . $id;
	}
}

it('allocates the first dashboard and continues after the largest id for that user', function ($action) {
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE plugin_intropage_dashboard (user_id INTEGER, dashboard_id INTEGER)');
	$db->exec('INSERT INTO plugin_intropage_dashboard VALUES (8, 3), (8, 7)');
	$GLOBALS['__test_request'] = ['intropage_action' => $action];
	$GLOBALS['__test_query'] = static function ($kind, $sql, $params) use ($db) {
		if (str_contains($sql, 'MAX(dashboard_id)')) {
			$query = $db->prepare($sql);
			expect($params)->toBe([807]);
			$query->execute($params);
			expect($query->fetchColumn())->toBe(1);
			$query->execute([8]);
			expect($query->fetchColumn())->toBe(8);

			// Stop at the database boundary before the handler redirects and exits.
			throw new RuntimeException('dashboard id checked');
		}

		if ($kind === 'row') {
			return ['name' => 'Example', 'user_id' => 8];
		}

		return str_contains($sql, 'SELECT shared') ? 1 : 0;
	};

	expect(fn () => intropage_actions())->toThrow(RuntimeException::class, 'dashboard id checked');
})->with(['addpage_1', 'useshared_3_8']);

it('does not select panels without a trend function even when the system row is missing', function () {
	$source = plugin_test_read_source('poller_intropage.php') . plugin_test_read_source('includes/functions.php');
	preg_match("/'(SELECT [^']*pd\\.trends_func[^']*FROM plugin_intropage_panel_definition[^']*last_trend_update[^']*)'/i", $source, $matches);
	expect($matches)->toHaveKey(1);

	$db = new PDO('sqlite::memory:');

	$db->exec('CREATE TABLE plugin_intropage_panel_definition (panel_id TEXT, name TEXT, level INTEGER, refresh INTEGER, trends_func TEXT)');
	$db->exec('CREATE TABLE plugin_intropage_panel_data (id INTEGER, panel_id TEXT, user_id INTEGER, trend_interval INTEGER, refresh_interval INTEGER, last_trend_update INTEGER, last_update INTEGER)');
	$db->exec("INSERT INTO plugin_intropage_panel_definition (panel_id, level, trends_func) VALUES
		('empty', 0, ''), ('missing', 0, 'collect'), ('due', 1, 'collect'), ('recent', 1, 'collect'), ('disabled', 1, '')");
	$db->exec("INSERT INTO plugin_intropage_panel_data (panel_id, user_id, trend_interval, last_trend_update, last_update) VALUES
		('due', 807, 300, 500, 500), ('recent', 807, 300, 900, 900), ('disabled', 807, 300, 500, 500)");

	// The fixture stores seconds directly, with the current time fixed at 1000.
	$sql = str_ireplace(['UNIX_TIMESTAMP()', 'UNIX_TIMESTAMP(last_trend_update)'], ['1000', 'last_trend_update'], $matches[1]);
	$ids = $db->query($sql)->fetchAll(PDO::FETCH_COLUMN);
	sort($ids);

	expect($ids)->toBe(['due', 'missing']);
});

it('creates one completion marker on the first poll and advances it on every poll', function () {
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE dual (dummy INTEGER)');
	$db->exec('INSERT INTO dual VALUES (1)');
	$db->exec('CREATE TABLE plugin_intropage_trends (name TEXT, value TEXT, cur_timestamp INTEGER)');
	$db->exec("INSERT INTO plugin_intropage_trends VALUES ('ar_displayed_807', '1', 1)");

	foreach ([100, 200] as $now) {
		$GLOBALS['__test_db_calls'] = [];
		intropage_poller_finished();

		foreach ($GLOBALS['__test_db_calls'] as $call) {
			$query = $db->prepare(str_ireplace('NOW()', (string) $now, $call['sql']));
			$query->execute($call['params']);
		}

		expect($db->query("SELECT cur_timestamp FROM plugin_intropage_trends WHERE name = 'ar_poller_finish'")->fetchAll(PDO::FETCH_COLUMN))->toBe([$now])
			->and($db->query("SELECT cur_timestamp FROM plugin_intropage_trends WHERE name = 'ar_displayed_807'")->fetchColumn())->toBe(1);
	}
});

it('grants default panels after reading back a newly inserted user permission row', function () {
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE plugin_intropage_user_auth (user_id INTEGER PRIMARY KEY, permissions BLOB NOT NULL)');

	$GLOBALS['__test_query'] = static function ($kind, $sql, $params) use ($db) {
		if ($kind === 'row') {
			// A hard-coded empty response would mask a nonempty permission set in the insert.
			$insert = $GLOBALS['__test_db_calls'][0];
			$db->prepare($insert['sql'])->execute($insert['params']);
			$query = $db->prepare($sql);
			$query->execute($params);

			return $query->fetch(PDO::FETCH_ASSOC);
		}

		return $kind === 'assoc' ? [['panel_id' => 'command_degraded']] : 0;
	};

	intropage_ensure_user_permission(807);

	foreach ($GLOBALS['__test_db_calls'] as $call) {
		if (str_contains($call['sql'], 'SET permissions')) {
			$db->prepare($call['sql'])->execute($call['params']);
		}
	}

	$permissions = $db->query('SELECT permissions FROM plugin_intropage_user_auth WHERE user_id = 807')->fetchColumn();
	expect(json_decode($permissions, true))->toBe(['command_degraded' => 'on', 'favourite_graph' => 'on']);
});
