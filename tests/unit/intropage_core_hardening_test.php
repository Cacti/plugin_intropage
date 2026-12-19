<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Input and command handling in the core framework: the background poller
 * command, the login option action, the panel order request, stored panel
 * permissions and panel placement.
 */

require_once __DIR__ . '/../../setup.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!function_exists('cacti_escapeshellarg')) {
	/**
	 * Test double of Cacti's cacti_escapeshellarg() for a POSIX shell.
	 *
	 * @param string $string The argument to quote.
	 * @param bool   $quote  Ignored; Cacti always quotes on POSIX.
	 *
	 * @return string The quoted argument.
	 */
	function cacti_escapeshellarg($string, $quote = true) {
		return escapeshellarg($string);
	}
}

if (!function_exists('exec_background')) {
	/**
	 * Test double of Cacti's exec_background(): records the call.
	 *
	 * @param string $filename The executable.
	 * @param string $args     The argument string.
	 *
	 * @return void
	 */
	function exec_background($filename, $args = '') {
		$GLOBALS['__test_exec_background'][] = [$filename, $args];
	}
}

beforeEach(function () {
	$GLOBALS['__test_db_calls']        = [];
	$GLOBALS['__test_exec_background'] = [];
	$GLOBALS['__test_request']         = [];
	$GLOBALS['__test_realms']          = [];
	unset($GLOBALS['__test_query']);
});

describe('intropage_poller_bottom', function () {
	it('quotes the poller script path in the background command', function () {
		$lib = sys_get_temp_dir() . '/intropage-lib-' . uniqid();
		mkdir($lib, 0777, true);
		file_put_contents($lib . '/poller.php', "<?php\n");

		$restore = $GLOBALS['config'];
		$GLOBALS['config']['library_path'] = $lib;
		$GLOBALS['config']['base_path']    = '/opt/my cacti';

		try {
			intropage_poller_bottom();
		} finally {
			$GLOBALS['config'] = $restore;
		}

		expect($GLOBALS['__test_exec_background'])->toHaveCount(1)
			->and($GLOBALS['__test_exec_background'][0][1])
			->toBe(" -q '/opt/my cacti/plugins/intropage/poller_intropage.php'");
	});
});

describe('loginopt action', function () {
	$updates = function (): array {
		return array_values(array_filter($GLOBALS['__test_db_calls'], function ($call) {
			return strpos($call['sql'], 'UPDATE user_auth SET login_opts') !== false;
		}));
	};

	it('stores the console start page for a user with the console realm', function () use ($updates) {
		$_SESSION['sess_user_id']   = 301;
		$GLOBALS['__test_realms']   = ['index.php' => true];
		$GLOBALS['__test_request']  = ['intropage_action' => 'loginopt_console'];

		intropage_actions();

		$calls = $updates();

		expect($calls)->toHaveCount(1)
			->and($calls[0]['fn'])->toBe('db_execute_prepared')
			->and($calls[0]['sql'])->toContain('login_opts = 2')
			->and($calls[0]['params'])->toBe([301]);
	});

	it('refuses the console start page without the console realm', function () use ($updates) {
		$_SESSION['sess_user_id']  = 302;
		$GLOBALS['__test_request'] = ['intropage_action' => 'loginopt_console'];

		intropage_actions();

		expect($updates())->toBe([]);
	});

	it('stores the graph and tab start pages with a write query', function () use ($updates) {
		$_SESSION['sess_user_id'] = 303;

		foreach (['graph' => 'login_opts = 3', 'tab' => 'login_opts = 4'] as $value => $expected) {
			$GLOBALS['__test_db_calls'] = [];
			$GLOBALS['__test_request']  = ['intropage_action' => 'loginopt_' . $value];

			intropage_actions();

			$calls = $updates();

			expect($calls)->toHaveCount(1)
				->and($calls[0]['fn'])->toBe('db_execute_prepared')
				->and($calls[0]['sql'])->toContain($expected);
		}
	});
});

describe('intropage_order_panel_ids', function () {
	it('returns the panel ids in the posted order', function () {
		expect(intropage_order_panel_ids(['panel_12', 'panel_3', 'panel_40']))->toBe([12, 3, 40]);
	});

	it('returns nothing for a value that is not a list', function () {
		expect(intropage_order_panel_ids('panel_12'))->toBe([])
			->and(intropage_order_panel_ids(null))->toBe([]);
	});

	it('stops at the first item without an underscore, a non-string or a non-numeric id', function () {
		expect(intropage_order_panel_ids(['panel_5', 'panel7', 'panel_8']))->toBe([5])
			->and(intropage_order_panel_ids(['panel_5', ['panel_6'], 'panel_8']))->toBe([5])
			->and(intropage_order_panel_ids(['panel_x', 'panel_8']))->toBe([]);
	});
});

describe('is_panel_allowed', function () {
	it('grants nothing from a malformed stored permission set', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM user_auth_group_members') !== false) {
				return [['group_id' => 1]];
			}

			if (strpos($sql, 'FROM plugin_intropage_user_group_auth') !== false
				|| strpos($sql, 'FROM plugin_intropage_user_auth') !== false) {
				return '{not json';
			}

			return $kind === 'assoc' ? [] : '';
		};

		expect(is_panel_allowed('ntp_dns', 5304))->toBeFalse();
	});

	it('still reads a valid permission set', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM plugin_intropage_user_auth') !== false) {
				return json_encode(['ntp_dns' => 'on']);
			}

			return $kind === 'assoc' ? [] : '';
		};

		expect(is_panel_allowed('ntp_dns', 5305))->toBeTrue();
	});
});

describe('get_allowed_panels', function () {
	it('returns no panels from malformed stored permission sets', function () {
		$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM user_auth_group_members') !== false) {
				return [['group_id' => 1]];
			}

			if (strpos($sql, 'FROM plugin_intropage_user_group_auth') !== false
				|| strpos($sql, 'FROM plugin_intropage_user_auth') !== false) {
				return 'null';
			}

			return $kind === 'assoc' ? [] : '';
		};

		expect(get_allowed_panels(307))->toBeFalse();
	});
});

describe('intropage_add_placement', function () {
	it('leaves an existing placement in place instead of failing on the key', function () {
		intropage_add_placement(7, 306, 2);

		expect($GLOBALS['__test_db_calls'])->toHaveCount(1)
			->and($GLOBALS['__test_db_calls'][0]['sql'])
			->toContain('ON DUPLICATE KEY UPDATE plugin_intropage_panel_dashboard.panel_id = plugin_intropage_panel_dashboard.panel_id');
	});
});
