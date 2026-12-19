<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Panel queries may return false. Rendering should tolerate missing data,
 * while permission forms and saves must preserve the stored permissions.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/settings.php';
require_once __DIR__ . '/../../setup.php';
require_once __DIR__ . '/../../panellib/analyze.php';
require_once __DIR__ . '/../../panellib/busiest.php';
require_once __DIR__ . '/../../panellib/graphs.php';
require_once __DIR__ . '/../../panellib/poller.php';

// Test doubles of the Cacti form helpers the permission forms call.
if (!function_exists('form_start')) {
	/**
	 * Test double of Cacti's form_start(): prints nothing.
	 *
	 * @param mixed ...$args Ignored.
	 *
	 * @return void
	 */
	function form_start(...$args) {
	}
}

if (!function_exists('form_save_button')) {
	/**
	 * Test double of Cacti's form_save_button(): prints nothing.
	 *
	 * @param mixed ...$args Ignored.
	 *
	 * @return void
	 */
	function form_save_button(...$args) {
	}
}

if (!function_exists('inject_form_variables')) {
	/**
	 * Test double of Cacti's inject_form_variables(): returns the fields.
	 *
	 * @param array $fields The form fields.
	 * @param mixed ...$args Ignored.
	 *
	 * @return array The fields.
	 */
	function inject_form_variables($fields, ...$args) {
		return $fields;
	}
}

if (!function_exists('draw_edit_form')) {
	/**
	 * Test double of Cacti's draw_edit_form(): records the fields.
	 *
	 * @param array $form The form definition.
	 *
	 * @return void
	 */
	function draw_edit_form($form) {
		$GLOBALS['__test_form_fields'] = $form['fields'];
	}
}

if (!function_exists('display_tooltip')) {
	/**
	 * Test double of Cacti's display_tooltip(): returns nothing.
	 *
	 * @param string $text The tooltip text.
	 *
	 * @return string An empty string.
	 */
	function display_tooltip($text) {
		return '';
	}
}

/**
 * Returns a query handler that fails (returns false) for the queries holding
 * one of the given fragments, answers the others from $answers, and gives no
 * rows otherwise.
 *
 * @param array $failing Fragments of the queries that fail.
 * @param array $answers SQL fragment => result, first match wins.
 *
 * @return callable The handler for $GLOBALS['__test_query'].
 */
function failed_query_handler(array $failing, array $answers = []): callable {
	return function ($kind, $sql, $params) use ($failing, $answers) {
		foreach ($failing as $fragment) {
			if (str_contains($sql, $fragment)) {
				return false;
			}
		}

		foreach ($answers as $fragment => $result) {
			if (str_contains($sql, $fragment)) {
				return is_callable($result) ? $result($params) : $result;
			}
		}

		return $kind === 'assoc' || $kind === 'row' ? [] : '0';
	};
}

/**
 * The recorded writes whose SQL contains $needle.
 *
 * @param string $needle The SQL fragment.
 *
 * @return array The writes.
 */
function failed_query_writes(string $needle): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => $call['fn'] === 'db_execute_prepared' && str_contains($call['sql'], $needle)));
}

beforeEach(function () {
	$GLOBALS['__test_db_calls']   = [];
	$GLOBALS['__test_saves']      = [];
	$GLOBALS['__test_request']    = [];
	$GLOBALS['__test_config']     = [];
	$GLOBALS['__test_columns']    = [];
	$GLOBALS['config']['is_web']  = false;
	$_SESSION['sess_user_id']     = 3;
});

afterEach(function () {
	unset(
		$GLOBALS['__test_query'],
		$GLOBALS['__test_form_fields'],
		$GLOBALS['__test_fetch_row'],
		$GLOBALS['__test_simple_perms'],
		$_SESSION['sess_user_id']
	);

	$GLOBALS['__test_request'] = [];
	$GLOBALS['__test_config']  = [];
	$GLOBALS['__test_columns'] = [];
});

describe('failed panel queries', function () {
	it('checks no table when the table list cannot be read', function () {
		$GLOBALS['__test_query'] = failed_query_handler(['SHOW TABLES', 'SHOW GLOBAL STATUS LIKE \'%'], [
			"LIKE 'max_connections'"      => ['Variable_name' => 'max_connections', 'Value' => '151'],
			"LIKE 'max_used_connections'" => ['Variable_name' => 'Max_used_connections', 'Value' => '12'],
		]);

		analyse_db(['id' => 1, 'panel_id' => 'analyse_db', 'data' => '', 'alarm' => 'green'], 0);

		$saved = failed_query_writes('SET data = ?, alarm = ?');

		expect($saved)->not->toBe([])
			->and($saved[0]['params'][0])->toContain('All tables: 0')
			->and($saved[0]['params'][0])->toContain('Max connection reached: 12 / 151')
			->and($saved[0]['params'][0])->toContain('Connection errors: 0');
	});

	it('records no poller trend when the pollers cannot be read', function () {
		$GLOBALS['__test_query'] = failed_query_handler(['FROM poller']);

		poller_stat_trend();

		expect(failed_query_writes('REPLACE INTO plugin_intropage_trends'))->toBe([]);
	});

	it('lists no down device when the device list cannot be read', function () {
		$GLOBALS['__test_simple_perms'] = true;
		$GLOBALS['__test_query']        = failed_query_handler(['status_fail_date'], ['WHERE status = 1' => '2']);

		$panel = graph_host_detail();

		expect($panel['detail'])->toContain('Down')
			->and($panel['detail'])->not->toContain('Device Failed on');
	});

	it('averages the Busiest rows, and gives 0 for no rows or a failed query', function () {
		expect(busiest_rows_average([['xvalue' => '10'], ['xvalue' => '30']]))->toBe(20.0)
			->and(busiest_rows_average([]))->toBe(0.0)
			->and(busiest_rows_average(false))->toBe(0.0);
	});

	it('renders the Busiest disk panels when their queries fail', function () {
		$GLOBALS['__test_config']       = ['dsstats_enable' => 'on'];
		$GLOBALS['__test_simple_perms'] = true;
		$GLOBALS['__test_query']        = failed_query_handler(['FROM data_template_data'], ['FROM data_template' => ['id' => 5, 'name' => 'Host MIB']]);

		busiest_hdd(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'grey'], 3);

		$detail = busiest_hdd_detail();

		expect(failed_query_writes('SET data = ?, alarm = ?'))->not->toBe([])
			->and($detail)->toHaveKey('detail');
	});
});

describe('permission forms', function () {
	it('withholds the user form on a read error', function (string $failure) {
		$GLOBALS['__test_request'] = ['id' => '3'];
		$GLOBALS['__test_query']   = failed_query_handler([$failure], [
			'SELECT COUNT(*)' => '1',
			'FROM plugin_intropage_user_auth' => ['user_id' => 3],
		]);

		ob_start();
		$result = intropage_user_admin_run_action('intropage_settings_edit');
		$html   = ob_get_clean();

		expect($result)->toBeFalse()
			->and($html)->toContain('Unable to load panel permissions')->not->toContain('selectAllPerms')
			->and(isset($GLOBALS['__test_form_fields']))->toBeFalse();
	})->with(['UNION', 'FROM plugin_intropage_user_auth']);

	it('withholds the group form on a read error', function (string $failure) {
		$GLOBALS['__test_request'] = ['id' => '2'];
		$GLOBALS['__test_query']   = failed_query_handler([$failure], [
			'SELECT COUNT(*)' => '1',
			'FROM plugin_intropage_user_group_auth' => ['user_group_id' => 2],
		]);

		ob_start();
		$result = intropage_user_group_admin_run_action('intropage_group_settings_edit');
		$html   = ob_get_clean();

		expect($result)->toBeFalse()
			->and($html)->toContain('Unable to load panel permissions')->not->toContain('selectAllPerms')
			->and(isset($GLOBALS['__test_form_fields']))->toBeFalse();
	})->with(['UNION', 'FROM plugin_intropage_user_group_auth']);
});

describe('permission saves', function () {
	it('passes the save chain on for another tab', function () {
		$GLOBALS['__test_request'] = ['tab' => 'general'];

		expect(intropage_user_admin_user_save('chain'))->toBe('chain')
			->and(intropage_user_group_admin_save('chain'))->toBe('chain')
			->and($GLOBALS['__test_db_calls'])->toBe([]);
	});
	it('saves the user permissions and creates the rows of newly permitted panels', function () {
		$GLOBALS['__test_columns']['plugin_intropage_user_auth.permissions'] = true;
		$GLOBALS['__test_request'] = ['ntp_dns' => 'on', 'favourite_graph' => 'on'];
		$GLOBALS['__test_query']   = failed_query_handler([], [
			'SELECT * FROM plugin_intropage_panel_definition' => [['panel_id' => 'ntp_dns'], ['panel_id' => 'cpuload']],
			'SELECT id FROM plugin_intropage_panel_data'      => fn ($params) => $params[0] === 'ntp_dns' ? '4' : '0',
			'WHERE panel_id = ?'                              => fn ($params) => $params[0] === 'cpuload' ? ['level' => 0, 'priority' => 10, 'alarm' => 'red', 'refresh' => 60] : [],
		]);

		expect(intropage_save_user_permissions(3))->toBeTrue();

		$rows = array_column($GLOBALS['__test_saves'], 'row');

		expect($rows)->toHaveCount(2)
			->and($rows[0])->toMatchArray(['panel_id' => 'cpuload', 'user_id' => 0, 'priority' => 10, 'alarm' => 'red', 'refresh_interval' => 60])
			->and($rows[1])->toMatchArray(['panel_id' => 'favourite_graph', 'user_id' => 3, 'priority' => 99, 'alarm' => 'green', 'refresh_interval' => 300])
			->and(failed_query_writes('SET permissions = ?')[0]['params'])->toBe([json_encode(['ntp_dns' => 'on', 'cpuload' => '', 'favourite_graph' => 'on']), 3]);
	});

	it('saves each panel column of a user in the legacy mode', function () {
		$GLOBALS['__test_request'] = ['ntp_dns' => 'on'];
		$GLOBALS['__test_query']   = failed_query_handler([], [
			'SELECT * FROM plugin_intropage_panel_definition' => [['panel_id' => 'ntp_dns'], ['panel_id' => 'maint']],
		]);

		expect(intropage_save_user_permissions(3))->toBeTrue();

		$updates = failed_query_writes('UPDATE plugin_intropage_user_auth');

		expect($updates)->toHaveCount(1)
			->and($updates[0]['sql'])->toContain('SET `ntp_dns` = ?')
			->and($updates[0]['params'])->toBe(['on', 3])
			->and($GLOBALS['__test_saves'])->toBe([]);
	});

	it('preserves user and group permissions on a failed lookup', function () {
		$GLOBALS['__test_columns']['plugin_intropage_user_auth.permissions'] = true;
		$GLOBALS['__test_request'] = ['favourite_graph' => 'on'];
		$GLOBALS['__test_query']   = failed_query_handler(['SELECT * FROM plugin_intropage_panel_definition']);

		expect(intropage_save_user_permissions(3))->toBeFalse()
			->and(intropage_save_group_permissions(2))->toBeFalse()
			->and(failed_query_writes('SET permissions = ?'))->toBe([])
			->and($GLOBALS['__test_saves'])->toBe([]);
	});

	it('allows an empty permission list when the lookup succeeds', function () {
		$GLOBALS['__test_columns']['plugin_intropage_user_auth.permissions'] = true;
		$GLOBALS['__test_query'] = failed_query_handler([]);

		expect(intropage_save_user_permissions(3))->toBeTrue()
			->and(intropage_save_group_permissions(2))->toBeTrue()
			->and(array_column(failed_query_writes('SET permissions = ?'), 'params'))->toBe([['[]', 3], ['[]', 2]]);
	});

	it('keeps the saved permissions when a new panel row cannot be created', function () {
		$GLOBALS['__test_columns']['plugin_intropage_user_auth.permissions'] = true;
		$GLOBALS['__test_request']   = ['favourite_graph' => 'on'];
		$GLOBALS['__test_query']     = failed_query_handler([]);
		$GLOBALS['__test_insert_id'] = false;

		try {
			expect(intropage_save_user_permissions(3))->toBeFalse()
				->and(failed_query_writes('SET permissions = ?'))->toBe([]);
		} finally {
			unset($GLOBALS['__test_insert_id']);
		}
	});

	it('reports failed permission updates to the save hooks', function () {
		$GLOBALS['__test_columns']['plugin_intropage_user_auth.permissions'] = true;
		$GLOBALS['__test_query']             = failed_query_handler([], [
			'SELECT * FROM plugin_intropage_panel_definition' => [['panel_id' => 'ntp_dns']],
			'SELECT id FROM plugin_intropage_panel_data'      => '4',
		]);
		$GLOBALS['__test_db_execute_result'] = false;

		try {
			expect(intropage_save_user_permissions(3))->toBeFalse()
				->and(intropage_save_group_permissions(2))->toBeFalse();

			$GLOBALS['__test_columns'] = [];
			expect(intropage_save_user_permissions(3))->toBeFalse();
		} finally {
			unset($GLOBALS['__test_db_execute_result']);
		}
	});

	it('saves selected group permissions', function () {
		$GLOBALS['__test_request'] = ['ntp_dns' => 'on', 'favourite_graph' => 'on'];
		$GLOBALS['__test_query']   = failed_query_handler([], [
			'SELECT * FROM plugin_intropage_panel_definition' => [['panel_id' => 'ntp_dns'], ['panel_id' => 'cpuload']],
		]);

		expect(intropage_save_group_permissions(2))->toBeTrue();

		$updates = failed_query_writes('UPDATE plugin_intropage_user_group_auth');

		expect($updates)->toHaveCount(1)
			->and($updates[0]['params'])->toBe([json_encode(['ntp_dns' => 'on', 'cpuload' => '', 'favourite_graph' => 'on']), 2]);
	});
});
