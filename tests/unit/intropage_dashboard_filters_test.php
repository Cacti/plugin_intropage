<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Dashboard filters for registered panels (includes/filters.php), the
 * numeric_list request-variable type, transient panel results and the
 * publishing of registrations made before their plugin was installed.
 *
 * Reads are answered by intropage_filter_router() from $GLOBALS['__flt'];
 * writes are recorded by the bootstrap stubs in $GLOBALS['__test_db_calls'].
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/database.php';
require_once __DIR__ . '/../../setup.php';

/**
 * Routes the scripted reads of the filter code to $GLOBALS['__flt'].
 */
function intropage_filter_router(string $kind, string $sql, array $params) {
	$f   = $GLOBALS['__flt'];
	$has = static fn ($needle) => strpos($sql, $needle) !== false;

	if ($kind === 'cell') {
		if ($has('FROM user_auth')) {
			return '4';
		}

		if ($has('FROM plugin_intropage_dashboard') && $has('COUNT(*)')) {
			return $f['owned'];
		}

		if ($has('FROM plugin_intropage_dashboard') && $has('MIN(dashboard_id)')) {
			return $f['first'] ?? null;
		}

		if ($has('FROM plugin_config') && $has('directory = ?')) {
			return '1';
		}

		return '0';
	}

	if ($kind === 'row') {
		if ($has('FROM plugin_intropage_panel_registration')) {
			return $f['registration'];
		}

		if ($has('FROM plugin_intropage_panel_data') && $has('UNIX_TIMESTAMP(last_update)')) {
			return $f['panel_row'];
		}

		if ($has('FROM plugin_intropage_panel_definition')) {
			return $f['definition'];
		}

		if ($has('FROM plugin_intropage_panel_data') && $has('recheck')) {
			return $f['stored'];
		}

		if ($has('SELECT panel_id')) {
			return $f['create_row'];
		}

		return [];
	}

	if ($has('SELECT panel_id, request_vars')) {
		return $f['request_vars'];
	}

	if ($has('FROM plugin_intropage_dashboard_filter')) {
		return $f['saved'];
	}

	if ($has('FROM sites')) {
		return $f['sites'];
	}

	if ($has('SELECT DISTINCT pd.panel_id')) {
		return $f['placed'];
	}

	if ($has('LEFT JOIN plugin_intropage_panel_definition')) {
		return $f['pending'];
	}

	if ($has('INNER JOIN plugin_config')) {
		return $f['load_rows'];
	}

	return [];
}

/**
 * A registration row declaring the given request variables.
 */
function intropage_filter_vars_row(string $panel_id, array $vars): array {
	return ['panel_id' => $panel_id, 'request_vars' => json_encode($vars)];
}

/**
 * The recorded writes whose SQL contains $needle.
 */
function intropage_filter_writes(string $needle): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], static fn ($call) => strpos($call['sql'], $needle) !== false));
}

function intropage_filter_test_update(array $panel, int $user_id): void {
	$GLOBALS['__flt_calls'][] = $panel;

	$panel['data']  = 'rendered ' . json_encode($panel['vars'] ?? null);
	$panel['alarm'] = 'red';

	save_panel_result($panel, $user_id);
}

function intropage_filter_test_silent(array $panel, int $user_id): void {
	$GLOBALS['__flt_calls'][] = $panel;
}

beforeEach(function () {
	$GLOBALS['__test_db_calls']  = [];
	$GLOBALS['__test_cacti_log'] = [];
	$GLOBALS['__test_request']   = [];
	$GLOBALS['__test_tables']    = [
		'plugin_intropage_dashboard_filter'   => true,
		'plugin_intropage_panel_registration' => true,
		'plugin_intropage_panel_data'         => true,
	];
	$GLOBALS['__test_query']     = 'intropage_filter_router';
	$GLOBALS['__flt_calls']      = [];
	$_SESSION['sess_user_id']    = 7;
	$_REQUEST                    = [];

	unset($_SESSION['intropage_filters']);

	$GLOBALS['__flt'] = [
		'owned'        => '1',
		'registration' => [],
		'panel_row'    => [],
		'definition'   => [],
		'stored'       => ['id' => 3, 'data' => 'stored data', 'alarm' => 'green', 'last_update' => '', 'height' => 'normal', 'recheck' => ''],
		'create_row'   => [],
		'request_vars' => [],
		'saved'        => [],
		'sites'        => [['id' => '4', 'name' => 'Brno'], ['id' => '2', 'name' => 'Prague']],
		'placed'       => [],
		'pending'      => [],
		'load_rows'    => [],
	];

	intropage_filter_reset_cache();
	intropage_registration_reset_cache();
	unset($GLOBALS['intropage_transient_results']);
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__flt'], $GLOBALS['__test_tables'], $GLOBALS['intropage_transient_results']);

	intropage_filter_reset_cache();
	intropage_registration_reset_cache();
});

describe('numeric_list request variables', function () {
	it('parses a comma string or an array into unique integers in order', function () {
		expect(intropage_parse_numeric_list('3,1,,3, 2'))->toBe([3, 1, 2]);
		expect(intropage_parse_numeric_list(['0', 5, '5', '', true]))->toBe([0, 5, 1]);
		expect(intropage_parse_numeric_list('-1'))->toBe([-1]);
		expect(intropage_parse_numeric_list(''))->toBe([]);
	});

	it('rejects a list with a non-numeric piece or a non-scalar value', function () {
		expect(intropage_parse_numeric_list('1,x'))->toBeNull();
		expect(intropage_parse_numeric_list([1, [2]]))->toBeNull();
		expect(intropage_parse_numeric_list(null))->toBeNull();
	});

	it('falls back to the normalized default for an empty or invalid value', function () {
		expect(intropage_numeric_list_value('2,0', '-1'))->toBe([2, 0]);
		expect(intropage_numeric_list_value('', '-1'))->toBe([-1]);
		expect(intropage_numeric_list_value('bad', '1,2'))->toBe([1, 2]);
		expect(intropage_numeric_list_value('bad', 'also bad'))->toBe([]);
	});

	it('is accepted in a request variable declaration', function () {
		expect(intropage_validate_request_var_spec([['name' => 'site', 'type' => 'numeric_list']]))->toBe([]);
	});

	it('validates numeric_list request variables from the request', function () {
		$GLOBALS['__flt']['registration'] = [
			'panel_id'     => 'demo_panel',
			'request_vars' => json_encode([
				['name' => 'site', 'type' => 'numeric_list', 'default' => '-1'],
				['name' => 'ids', 'type' => 'numeric_list', 'default' => '1'],
				['name' => 'bad', 'type' => 'numeric_list', 'default' => '-1'],
				['name' => 'absent', 'type' => 'numeric_list', 'default' => '-1'],
			]),
		];

		$GLOBALS['__test_request'] = ['site' => '4,0,4', 'ids' => ['3', '2'], 'bad' => '1;2'];
		$_REQUEST                  = $GLOBALS['__test_request'];

		expect(intropage_validate_request_vars('demo_panel'))->toBe([
			'site'   => [4, 0],
			'ids'    => [3, 2],
			'bad'    => [-1],
			'absent' => [-1],
		]);
	});
});

describe('filter catalog', function () {
	it('lists No Site first and then the sites ordered by name', function () {
		expect(intropage_filter_site_options(0))->toBe([0 => 'No Site', 4 => 'Brno', 2 => 'Prague']);
		expect(array_keys(intropage_filter_catalog()))->toBe(['site', 'device']);
	});

	it('shows a filter only on dashboards holding a panel that declares it', function () {
		$GLOBALS['__flt']['request_vars'] = [
			intropage_filter_vars_row('site_panel', [['name' => 'site', 'type' => 'string', 'default' => '-1']]),
			intropage_filter_vars_row('other_panel', [['name' => 'device', 'type' => 'integer'], 'not an array']),
			intropage_filter_vars_row('broken_panel', []),
		];

		$GLOBALS['__flt']['placed'] = [['panel_id' => 'other_panel']];
		expect(intropage_dashboard_filter_names(7, 1))->toBe([]);
		expect(intropage_filter_toolbar(7, 1))->toBe('');

		$GLOBALS['__flt']['placed'] = [['panel_id' => 'other_panel'], ['panel_id' => 'site_panel']];
		expect(intropage_dashboard_filter_names(7, 1))->toBe(['site']);
	});

	it('ignores a declared filter of a type it cannot pass', function () {
		$GLOBALS['__flt']['request_vars'] = [intropage_filter_vars_row('site_panel', [['name' => 'site', 'type' => 'integer']])];

		expect(intropage_panel_filter_vars('site_panel'))->toBe([]);
	});

	it('renders nothing until the filter table exists', function () {
		$GLOBALS['__test_tables']['plugin_intropage_dashboard_filter'] = false;
		$GLOBALS['__flt']['placed']                                    = [['panel_id' => 'site_panel']];

		expect(intropage_dashboard_filter_names(7, 1))->toBe([]);
		expect(intropage_get_dashboard_filters(7, 1))->toBe([]);
		expect(intropage_save_dashboard_filter(7, 1, 'site', '2'))->toBeFalse();

		intropage_delete_dashboard_filters(7);
		intropage_copy_dashboard_filters(1, 1, 7, 2);
		intropage_purge_orphan_filters(10);

		expect($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('renders the Site multi-select with All Sites first and the saved sites selected', function () {
		$GLOBALS['__flt']['request_vars'] = [intropage_filter_vars_row('site_panel', [['name' => 'site', 'type' => 'numeric_list', 'default' => '-1']])];
		$GLOBALS['__flt']['placed']       = [['panel_id' => 'site_panel']];
		$GLOBALS['__flt']['saved']        = [['name' => 'site', 'value' => '0,2'], ['name' => 'retired', 'value' => '1']];

		$html = intropage_filter_toolbar(7, 1);

		expect($html)->toContain("<option value='-1'>All Sites</option><option value='0' selected='selected'>No Site</option><option value='4'>Brno</option><option value='2' selected='selected'>Prague</option>");
	});

	it('selects All Sites when the saved value is All or nothing is saved', function () {
		$GLOBALS['__flt']['request_vars'] = [intropage_filter_vars_row('site_panel', [['name' => 'site', 'type' => 'numeric_list', 'default' => '-1']])];
		$GLOBALS['__flt']['placed']       = [['panel_id' => 'site_panel']];

		$expected = "<option value='-1' selected='selected'>All Sites</option><option value='0'>No Site</option>";

		expect(intropage_filter_toolbar(7, 1))->toContain($expected);

		intropage_filter_reset_cache();
		$GLOBALS['__flt']['saved'] = [['name' => 'site', 'value' => '-1']];

		expect(intropage_filter_toolbar(7, 1))->toContain($expected);
	});

	it('uses core select2 when the core ships it and jQuery UI MultiSelect otherwise', function () {
		$GLOBALS['__flt']['request_vars'] = [intropage_filter_vars_row('site_panel', [['name' => 'site', 'type' => 'numeric_list', 'default' => '-1']])];
		$GLOBALS['__flt']['placed']       = [['panel_id' => 'site_panel']];

		$base    = sys_get_temp_dir() . '/intropage-filter-' . uniqid();
		$restore = $GLOBALS['config']['base_path'];

		mkdir($base . '/include/js', 0777, true);

		try {
			$GLOBALS['config']['base_path'] = $base;

			$legacy = intropage_filter_toolbar(7, 1);

			touch($base . '/include/js/select2.js');

			$select2 = intropage_filter_toolbar(7, 1);
		} finally {
			$GLOBALS['config']['base_path'] = $restore;

			@unlink($base . '/include/js/select2.js');
			@rmdir($base . '/include/js');
			@rmdir($base . '/include');
			@rmdir($base);
		}

		expect($select2)->toContain("<select id='intropage_filter_site' class='intropage_filter select2-multi-count' multiple='multiple' data-filter='site'")
			->and($select2)->toContain("data-select-all-value='-1' data-select-all-text='All Sites' data-select-count-text='Selected'")
			->and($select2)->toContain("data-select-zero-value='0' data-select-zero-text='No Site'")
			->and($select2)->not->toContain('data-none-text')
			->and($legacy)->toContain("<select id='intropage_filter_site' class='intropage_filter multiselect' multiple='multiple' data-filter='site'")
			->and($legacy)->toContain("data-none-text='All Sites' data-selected-text='# Selected'")
			->and($legacy)->not->toContain('select2-multi-count')
			->and($legacy)->not->toContain('check-all');
	});
});

describe('filter persistence', function () {
	it('saves a valid value per user, dashboard and name', function () {
		expect(intropage_save_dashboard_filter(7, 2, 'site', '2,0'))->toBe([2, 0]);

		$writes = intropage_filter_writes('INSERT INTO plugin_intropage_dashboard_filter');

		expect($writes)->toHaveCount(1)
			->and($writes[0]['params'])->toBe([7, 2, 'site', '2,0']);
	});

	it('saves an empty selection or one holding -1 as All', function () {
		expect(intropage_save_dashboard_filter(7, 2, 'site', ''))->toBe([-1]);
		expect(intropage_save_dashboard_filter(7, 2, 'site', '3,-1'))->toBe([-1]);
	});

	it('rejects an unknown name, an invalid value and an invalid dashboard', function () {
		expect(intropage_save_dashboard_filter(7, 2, 'device', '1'))->toBeFalse();
		expect(intropage_save_dashboard_filter(7, 2, 'site', '1,two'))->toBeFalse();
		expect(intropage_save_dashboard_filter(7, 0, 'site', '1'))->toBeFalse();
		expect($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('sets the filter action\'s value for the session only, on the user\'s own dashboard', function () {
		$GLOBALS['__test_request'] = ['dashboard_id' => '2', 'name' => 'site', 'value' => '4'];

		expect(json_decode(intropage_action_filter(7), true))->toBe(['success' => true, 'value' => '4'])
			->and($_SESSION['intropage_filters'][2])->toBe(['site' => [4]]);

		$GLOBALS['__flt']['owned'] = '0';
		$GLOBALS['__test_request'] = ['dashboard_id' => '3', 'name' => 'site', 'value' => '2'];

		expect(json_decode(intropage_action_filter(7), true))->toBe(['success' => false])
			->and($_SESSION['intropage_filters'])->not->toHaveKey(3);
		expect(intropage_filter_writes('INSERT INTO plugin_intropage_dashboard_filter'))->toBe([]);
	});

	it('applies the session values over the saved ones for the session user only', function () {
		$GLOBALS['__flt']['saved']  = [['name' => 'site', 'value' => '3']];
		$_SESSION['intropage_filters'] = [1 => ['site' => [4]]];

		expect(intropage_get_dashboard_filters(7, 1))->toBe(['site' => [4]])
			->and(intropage_get_dashboard_filters(8, 1))->toBe(['site' => [3]]);
	});

	it('saves the session values of a dashboard for later sessions', function () {
		$GLOBALS['__test_request']     = ['dashboard_id' => '2'];
		$_SESSION['intropage_filters'] = [2 => ['site' => [4]], 3 => ['site' => [2]]];

		expect(json_decode(intropage_action_save_filters(7), true))->toBe(['success' => true]);

		expect(intropage_filter_writes('INSERT INTO plugin_intropage_dashboard_filter')[0]['params'])->toBe([7, 2, 'site', '4'])
			->and($_SESSION['intropage_filters'])->toBe([3 => ['site' => [2]]]);
	});

	it('sets only the dashboard shown first after login as the default', function () {
		$GLOBALS['__test_user_settings'] = [];
		$GLOBALS['__test_request']       = ['dashboard_id' => '2'];
		$_SESSION['intropage_filters']   = [2 => ['site' => [4]]];

		expect(json_decode(intropage_action_set_default(7), true))->toBe(['success' => true])
			->and($GLOBALS['__test_user_settings'])->toBe([['intropage_default_dashboard', 2]])
			->and($GLOBALS['__test_db_calls'])->toBe([])
			->and($_SESSION['intropage_filters'])->toBe([2 => ['site' => [4]]]);
	});

	it('keeps the session values and reports failure when a save fails', function () {
		$GLOBALS['__test_request']          = ['dashboard_id' => '2'];
		$GLOBALS['__test_db_execute_result'] = false;
		$_SESSION['intropage_filters']      = [2 => ['site' => [4]]];

		try {
			expect(json_decode(intropage_action_save_filters(7), true))->toBe(['success' => false])
				->and($_SESSION['intropage_filters'])->toBe([2 => ['site' => [4]]]);
		} finally {
			unset($GLOBALS['__test_db_execute_result']);
		}
	});

	it('drops the session values of a deleted dashboard', function () {
		$_SESSION['intropage_filters'] = [2 => ['site' => [4]], 3 => ['site' => [2]]];

		intropage_delete_dashboard_filters(8, 2);

		expect($_SESSION['intropage_filters'])->toHaveKey(2);

		intropage_delete_dashboard_filters(7, 2);

		expect($_SESSION['intropage_filters'])->toBe([3 => ['site' => [2]]]);

		intropage_delete_dashboard_filters(7);

		expect($_SESSION)->not->toHaveKey('intropage_filters');
	});

	it('forgets a removed dashboard as the default', function () {
		$GLOBALS['__test_user_settings']                               = [];
		$GLOBALS['__test_user_setting']['intropage_default_dashboard'] = '2';

		try {
			intropage_forget_default_dashboard(7, 3);

			expect($GLOBALS['__test_user_settings'])->toBe([]);

			intropage_forget_default_dashboard(7, 2);

			expect($GLOBALS['__test_user_settings'])->toBe([['intropage_default_dashboard', 0]]);
		} finally {
			unset($GLOBALS['__test_user_setting']['intropage_default_dashboard']);
		}
	});

	it('sets session values only for the session user and a posted dashboard', function () {
		expect(intropage_set_session_dashboard_filter(8, 2, 'site', '4'))->toBeFalse()
			->and($_SESSION)->not->toHaveKey('intropage_filters');

		$GLOBALS['__test_request'] = [];

		expect(json_decode(intropage_action_set_default(7), true))->toBe(['success' => false])
			->and($GLOBALS['__test_db_calls'])->toBe([]);
	});

	it('refuses to save or default another user\'s dashboard', function () {
		$GLOBALS['__test_user_settings'] = [];
		$GLOBALS['__test_request']       = ['dashboard_id' => '2'];
		$GLOBALS['__flt']['owned']       = '0';
		$_SESSION['intropage_filters']   = [2 => ['site' => [4]]];

		expect(json_decode(intropage_action_set_default(7), true))->toBe(['success' => false])
			->and(json_decode(intropage_action_save_filters(7), true))->toBe(['success' => false])
			->and($GLOBALS['__test_db_calls'])->toBe([])
			->and($GLOBALS['__test_user_settings'])->toBe([]);
	});

	it('opens the saved default dashboard while the user has it, else the first', function () {
		$GLOBALS['__test_user_setting']['intropage_default_dashboard'] = '3';
		$GLOBALS['__flt']['first']                                     = '2';

		expect(intropage_default_dashboard(7))->toBe(3);

		$GLOBALS['__flt']['owned'] = '0';

		expect(intropage_default_dashboard(7))->toBe(2);

		unset($GLOBALS['__test_user_setting']['intropage_default_dashboard']);
		$GLOBALS['__flt']['first'] = null;

		expect(intropage_default_dashboard(7))->toBe(1);
	});

	it('reads the saved values once per request until they change', function () {
		$GLOBALS['__flt']['saved'] = [['name' => 'site', 'value' => '3']];

		expect(intropage_get_dashboard_filters(7, 1))->toBe(['site' => [3]]);

		$GLOBALS['__flt']['saved'] = [['name' => 'site', 'value' => '5']];

		expect(intropage_get_dashboard_filters(7, 1))->toBe(['site' => [3]]);

		intropage_save_dashboard_filter(7, 1, 'site', '5');

		expect(intropage_get_dashboard_filters(7, 1))->toBe(['site' => [5]]);
	});

	it('deletes the filters of a dashboard or of a user', function () {
		intropage_delete_dashboard_filters(7, 3);
		intropage_delete_dashboard_filters(7);

		$deletes = intropage_filter_writes('DELETE FROM plugin_intropage_dashboard_filter');

		expect($deletes)->toHaveCount(2)
			->and($deletes[0]['params'])->toBe([7, 3])
			->and($deletes[1]['params'])->toBe([7]);
	});

	it('deletes the filters of a removed user', function () {
		intropage_user_remove(9);

		expect(intropage_filter_writes('DELETE FROM plugin_intropage_dashboard_filter')[0]['params'])->toBe([9]);
	});

	it('purges the filters of users that no longer exist', function () {
		intropage_purge_orphan_rows(25);

		$purge = intropage_filter_writes('DELETE FROM plugin_intropage_dashboard_filter');

		expect($purge)->toHaveCount(1)
			->and($purge[0]['sql'])->toContain('user_id NOT IN (SELECT id FROM user_auth)')
			->and($purge[0]['sql'])->toContain('LIMIT 25');
	});

	it('copies the owner\'s filters to a shared dashboard taken over', function () {
		intropage_copy_dashboard_filters(1, 4, 7, 2);

		$copy = intropage_filter_writes('INSERT INTO plugin_intropage_dashboard_filter');

		expect($copy)->toHaveCount(1)
			->and($copy[0]['sql'])->toContain('SELECT ?, ?, name, value')
			->and($copy[0]['params'])->toBe([7, 2, 1, 4]);
	});
});

describe('passing filter values to panels', function () {
	beforeEach(function () {
		$GLOBALS['__flt']['request_vars'] = [
			intropage_filter_vars_row('list_panel', [['name' => 'site', 'type' => 'numeric_list', 'default' => '-1']]),
			intropage_filter_vars_row('string_panel', [['name' => 'site', 'type' => 'string', 'default' => '-1']]),
		];
	});

	it('passes a list to numeric_list and a comma string to string declarations', function () {
		$GLOBALS['__flt']['saved'] = [['name' => 'site', 'value' => '0,2']];

		$list   = intropage_panel_filter_state('list_panel', 7, 1);
		$string = intropage_panel_filter_state('string_panel', 7, 1);

		expect($list['vars'])->toBe(['site' => [0, 2]])
			->and($list['active'])->toBeTrue()
			->and($list['title'])->toBe('Filtered by Site: No Site, Prague')
			->and($string['vars'])->toBe(['site' => '0,2'])
			->and($string['names'])->toBe(['site']);
	});

	it('does not filter at the default or without a saved value', function () {
		$GLOBALS['__flt']['saved'] = [['name' => 'site', 'value' => '-1']];

		$state = intropage_panel_filter_state('list_panel', 7, 1);

		expect($state['vars'])->toBe(['site' => [-1]])
			->and($state['active'])->toBeFalse();

		intropage_filter_reset_cache();
		$GLOBALS['__flt']['saved'] = [];

		expect(intropage_panel_filter_state('list_panel', 7, 1)['vars'])->toBe([]);
		expect(intropage_panel_filter_state('plain_panel', 7, 1))->toBe(['names' => [], 'vars' => [], 'active' => false, 'title' => '']);
	});

	it('names a site that no longer exists by its id', function () {
		expect(intropage_filter_title(['site' => [9]], 7, 1))->toBe('Filtered by Site: #9');
	});

	it('reuses the stored result only at the declared default', function () {
		$GLOBALS['__flt']['request_vars'] = [intropage_filter_vars_row('two_panel', [['name' => 'site', 'type' => 'numeric_list', 'default' => '2']])];
		$GLOBALS['__flt']['saved']        = [['name' => 'site', 'value' => '2']];

		expect(intropage_panel_filter_state('two_panel', 7, 1)['active'])->toBeFalse();

		intropage_filter_reset_cache();
		$GLOBALS['__flt']['saved'] = [['name' => 'site', 'value' => '-1']];

		$state = intropage_panel_filter_state('two_panel', 7, 1);

		expect($state['active'])->toBeTrue()
			->and($state['title'])->toBe('Filtered by Site: All Sites');
	});

	it('keeps saved sites that no longer exist selected in the filter', function () {
		$GLOBALS['__flt']['request_vars'] = [intropage_filter_vars_row('site_panel', [['name' => 'site', 'type' => 'numeric_list', 'default' => '-1']])];
		$GLOBALS['__flt']['placed']       = [['panel_id' => 'site_panel']];
		$GLOBALS['__flt']['saved']        = [['name' => 'site', 'value' => '9,2']];

		expect(intropage_filter_toolbar(7, 1))->toContain("<option value='-1'>All Sites</option><option value='0'>No Site</option><option value='4'>Brno</option><option value='2' selected='selected'>Prague</option><option value='9' selected='selected'>#9</option></select>");
	});

	it('stores an unfiltered update as before and only when due or forced', function () {
		$GLOBALS['__flt']['saved'] = [['name' => 'site', 'value' => '-1']];

		$panel = ['id' => 3, 'panel_id' => 'list_panel', 'last' => time(), 'refresh' => 300];

		intropage_panel_view_data('intropage_filter_test_update', $panel, 0, false, 7, 1);

		expect($GLOBALS['__flt_calls'])->toBe([]);

		$data = intropage_panel_view_data('intropage_filter_test_update', $panel, 0, true, 7, 1);

		expect($GLOBALS['__flt_calls'][0]['vars'])->toBe(['site' => [-1]])
			->and($GLOBALS['__flt_calls'][0])->not->toHaveKey('transient')
			->and(intropage_filter_writes('UPDATE plugin_intropage_panel_data'))->toHaveCount(1)
			->and($data['data'])->toBe('stored data')
			->and($data)->not->toHaveKey('filtered');
	});

	it('renders a filtered panel transiently without storing it', function () {
		$GLOBALS['__flt']['saved'] = [['name' => 'site', 'value' => '2']];

		$panel = ['id' => 3, 'panel_id' => 'list_panel', 'last' => time(), 'refresh' => 300];

		$data = intropage_panel_view_data('intropage_filter_test_update', $panel, 0, false, 7, 1);

		expect($GLOBALS['__flt_calls'][0]['transient'])->toBeTrue()
			->and($data['data'])->toBe('rendered {"site":[2]}')
			->and($data['alarm'])->toBe('red')
			->and($data['filtered'])->toBe('Filtered by Site: Prague')
			->and(intropage_filter_writes('UPDATE plugin_intropage_panel_data'))->toBe([])
			->and($GLOBALS['intropage_transient_results'])->toBe([]);
	});

	it('renders a filtered panel at the height it has on the dashboard', function () {
		$GLOBALS['__flt']['saved'] = [['name' => 'site', 'value' => '2']];

		$panel = ['id' => 3, 'panel_id' => 'list_panel', 'height' => 'double', 'last' => time(), 'refresh' => 300];

		$data = intropage_panel_view_data('intropage_filter_test_update', $panel, 0, false, 7, 1, 'normal');

		expect($GLOBALS['__flt_calls'][0]['height'])->toBe('normal')
			->and($GLOBALS['__flt_calls'][0]['transient'])->toBeTrue()
			->and($data['data'])->toBe('rendered {"site":[2]}')
			->and($data['filtered'])->toBe('Filtered by Site: Prague')
			->and(intropage_filter_writes('UPDATE plugin_intropage_panel_data'))->toBe([]);
	});

	it('serves the stored result when an unfiltered panel rendered at another height saves nothing', function () {
		$GLOBALS['__flt']['saved'] = [['name' => 'site', 'value' => '-1']];

		$panel = ['id' => 3, 'panel_id' => 'list_panel', 'height' => 'double', 'last' => time(), 'refresh' => 300];

		$data = intropage_panel_view_data('intropage_filter_test_silent', $panel, 0, false, 7, 1, 'normal');

		expect($GLOBALS['__flt_calls'][0]['vars'])->toBe(['site' => [-1]])
			->and($GLOBALS['__flt_calls'][0]['height'])->toBe('normal')
			->and($GLOBALS['__flt_calls'][0]['transient'])->toBeTrue()
			->and($data['data'])->toBe('stored data')
			->and($data)->not->toHaveKey('filtered');
	});

	it('shows no data rather than the unfiltered stored result when a filtered panel saves nothing', function () {
		$GLOBALS['__flt']['saved'] = [['name' => 'site', 'value' => '2']];

		$panel = ['id' => 3, 'panel_id' => 'list_panel', 'last' => time(), 'refresh' => 300];

		$data = intropage_panel_view_data('intropage_filter_test_silent', $panel, 0, false, 7, 1);

		expect($data['data'])->toBe('')
			->and($data['alarm'])->toBe('grey')
			->and($data['filtered'])->toBe('Filtered by Site: Prague');
	});

	it('keeps a transient result in the request instead of the table', function () {
		save_panel_result(['id' => 5, 'data' => 'x', 'alarm' => 'yellow', 'transient' => true], 7);

		expect($GLOBALS['__test_db_calls'])->toBe([])
			->and(intropage_transient_take(5))->toBe(['data' => 'x', 'alarm' => 'yellow'])
			->and(intropage_transient_take(5))->toBeNull();
	});

	it('marks a filtered panel in its header and on the dashboard grid', function () {
		$html = intropage_panel_header(7, 'P', 'grey', 'normal', '/d', false, false, false, 'Filtered by Site: <Prague>');

		expect($html)->toContain('<span class="intropage_filtered" title="Filtered by Site: &lt;Prague&gt;"')
			->and($html)->toContain('fa-filter')
			->and(intropage_panel_header(7, 'P', 'grey', 'normal', '/d', false, false, false))->not->toContain('intropage_filtered');
	});

	it('flags site-aware panels and shows a spinner on filtered ones', function () {
		$GLOBALS['__flt']['saved']      = [['name' => 'site', 'value' => '2']];
		$GLOBALS['__flt']['create_row'] = ['panel_id' => 'list_panel', 'height' => 'normal'];
		$GLOBALS['__flt']['load_rows']  = [[
			'panel_id'     => 'list_panel', 'plugin' => 'demo', 'name' => 'List', 'description' => '', 'class' => 'demo',
			'level'        => 1, 'priority' => 50, 'alarm' => 'grey', 'width' => 'quarter-panel', 'height' => 'normal',
			'height_fixed' => 0, 'force' => 1, 'requires' => '', 'include_file' => '', 'update_func' => 'intropage_filter_test_update',
			'details_func' => '', 'trends_func' => '', 'refresh' => 300, 'trefresh' => 300, 'request_vars' => '[]', 'enabled' => 1,
		]];
		$GLOBALS['intropage_panel_library_stale'] = true;

		ob_start();
		intropage_create_panel(3, 1);
		$filtered = ob_get_clean();

		intropage_filter_reset_cache();
		$GLOBALS['__flt']['saved'] = [];

		ob_start();
		intropage_create_panel(3, 1);
		$plain = ob_get_clean();

		$GLOBALS['intropage_panel_library_stale'] = true;

		expect($filtered)->toContain('<li id="panel_3" class="panel_1_1 grid_item" data-filters="site">')
			->and($filtered)->toContain('<div class="intropage_filter_loading" title="Filtered by Site: Prague"><i class="fa fa-spinner fa-spin"></i></div>')
			->and($plain)->toContain('data-filters="site"')
			->and($plain)->not->toContain('intropage_filter_loading');
	});
});

describe('registration robustness', function () {
	it('publishes registrations stored before their plugin was installed', function () {
		$GLOBALS['__flt']['pending']      = [['panel_id' => 'late_panel', 'plugin' => 'late']];
		$GLOBALS['__flt']['registration'] = [
			'panel_id'     => 'late_panel', 'plugin' => 'late', 'name' => 'Late', 'description' => '', 'class' => '',
			'level'        => 0, 'priority' => 50, 'alarm' => 'grey', 'width' => 'quarter-panel', 'height' => 'normal',
			'height_fixed' => 0, 'force' => 1, 'requires' => 'late', 'include_file' => '', 'update_func' => 'late_update',
			'details_func' => '', 'trends_func' => '', 'refresh' => 300, 'trefresh' => 300, 'request_vars' => '[]', 'enabled' => 1,
		];

		expect(intropage_publish_pending_registrations())->toBe(1);

		$definition = intropage_filter_writes('INSERT INTO plugin_intropage_panel_definition');

		expect($definition)->toHaveCount(1)
			->and($definition[0]['params'][0])->toBe('late_panel')
			->and($GLOBALS['__test_cacti_log'][0])->toContain('Published panel registration "late_panel" of plugin "late"');
	});

	it('seeds a published panel as due on the next poller run at both levels', function () {
		foreach ([0, 1] as $level) {
			$GLOBALS['__test_db_calls']       = [];
			$GLOBALS['__flt']['registration'] = [
				'panel_id'     => 'late_panel', 'plugin' => 'late', 'name' => 'Late', 'description' => '', 'class' => '',
				'level'        => $level, 'priority' => 50, 'alarm' => 'grey', 'width' => 'quarter-panel', 'height' => 'normal',
				'height_fixed' => 0, 'force' => 1, 'requires' => 'late', 'include_file' => '', 'update_func' => 'late_update',
				'details_func' => '', 'trends_func' => '', 'refresh' => 300, 'trefresh' => 300, 'request_vars' => '[]', 'enabled' => 1,
			];

			intropage_apply_panel_registration('late_panel');

			$seed = intropage_filter_writes('INSERT INTO plugin_intropage_panel_data');

			expect($seed)->toHaveCount(1)
				->and(preg_replace('/\s+/', ' ', $seed[0]['sql']))->toContain('height, last_update) VALUES (?, ?, ?, ?, ?, ?, ?, DATE_SUB(NOW(), INTERVAL ? SECOND))')
				->and(end($seed[0]['params']))->toBe(301);
		}
	});

	it('selects only enabled third-party registrations without a definition', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			$GLOBALS['__flt_sql'][] = $sql;

			return [];
		};

		expect(intropage_publish_pending_registrations())->toBe(0);

		$sql = preg_replace('/\s+/', ' ', $GLOBALS['__flt_sql'][0]);

		expect($sql)->toContain('INNER JOIN plugin_config AS p ON p.directory = r.plugin')
			->and($sql)->toContain('LEFT JOIN plugin_intropage_panel_definition AS d ON d.panel_id = r.panel_id')
			->and($sql)->toContain("WHERE r.enabled = 1 AND r.plugin != 'intropage' AND d.panel_id IS NULL");

		unset($GLOBALS['__flt_sql']);
	});

	it('publishes nothing before the registration table exists', function () {
		$GLOBALS['__test_tables'] = [];

		expect(intropage_publish_pending_registrations())->toBe(0);
		expect(intropage_registration_request_vars())->toBe([]);
	});

	it('maps the declared request variables of enabled registrations', function () {
		$GLOBALS['__flt']['request_vars'] = [
			intropage_filter_vars_row('a_panel', [['name' => 'site', 'type' => 'string']]),
			['panel_id' => 'b_panel', 'request_vars' => 'not json'],
		];

		expect(intropage_registration_request_vars())->toBe(['a_panel' => [['name' => 'site', 'type' => 'string']]]);
	});
});

describe('schema', function () {
	it('widens the panel data column and creates the filter table', function () {
		intropage_upgrade_panel_filters();

		$alter = intropage_filter_writes('ALTER TABLE plugin_intropage_panel_data');

		expect($alter)->toHaveCount(1)
			->and(preg_replace('/\s+/', ' ', $alter[0]['sql']))->toContain('MODIFY COLUMN `data` MEDIUMTEXT NULL');

		$GLOBALS['__test_db_calls']   = [];
		$GLOBALS['__test_tables']     = [];

		intropage_upgrade_panel_filters();

		expect(intropage_filter_writes('ALTER TABLE'))->toBe([]);
	});

	it('runs the filter schema step only while the filter table is missing', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			return $kind === 'cell' && strpos($sql, 'SELECT version') !== false ? plugin_intropage_version()['version'] : [];
		};

		$GLOBALS['__test_tables'] = ['plugin_intropage_panel_data' => true];

		intropage_upgrade_database();

		expect(intropage_filter_writes('MEDIUMTEXT'))->toHaveCount(1);

		$GLOBALS['__test_db_calls']                                    = [];
		$GLOBALS['__test_tables']['plugin_intropage_dashboard_filter'] = true;

		intropage_upgrade_database();

		expect(intropage_filter_writes('MEDIUMTEXT'))->toBe([]);
	});

	it('creates panel data as MEDIUMTEXT and drops the filter table on uninstall', function () {
		expect(plugin_test_read_source('includes/database.php'))->toContain("['name' => 'data', 'type' => 'mediumtext', 'NULL' => true]");

		intropage_drop_database();

		expect(intropage_filter_writes('DROP TABLE IF EXISTS plugin_intropage_dashboard_filter'))->toHaveCount(1);
	});
});
