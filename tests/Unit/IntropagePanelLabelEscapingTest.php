<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Panel names, descriptions and alarm colours are printed escaped in the
 * panel settings form and the detail view.
 */

require_once __DIR__ . '/../../includes/functions.php';

// Test doubles of the Cacti form helpers the settings form calls; they print nothing.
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

if (!function_exists('html_start_box')) {
	/**
	 * Test double of Cacti's html_start_box(): prints nothing.
	 *
	 * @param mixed ...$args Ignored.
	 *
	 * @return void
	 */
	function html_start_box(...$args) {
	}
}

if (!function_exists('html_end_box')) {
	/**
	 * Test double of Cacti's html_end_box(): prints nothing.
	 *
	 * @param mixed ...$args Ignored.
	 *
	 * @return void
	 */
	function html_end_box(...$args) {
	}
}

if (!function_exists('form_dropdown')) {
	/**
	 * Test double of Cacti's form_dropdown(): prints nothing.
	 *
	 * @param mixed ...$args Ignored.
	 *
	 * @return void
	 */
	function form_dropdown(...$args) {
	}
}

if (!function_exists('form_hidden_box')) {
	/**
	 * Test double of Cacti's form_hidden_box(): prints nothing.
	 *
	 * @param mixed ...$args Ignored.
	 *
	 * @return void
	 */
	function form_hidden_box(...$args) {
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

if (!function_exists('form_end')) {
	/**
	 * Test double of Cacti's form_end(): prints nothing.
	 *
	 * @param mixed ...$args Ignored.
	 *
	 * @return void
	 */
	function form_end(...$args) {
	}
}

if (!function_exists('array_rekey')) {
	/**
	 * Test double of Cacti's array_rekey().
	 *
	 * @param array  $array     The rows.
	 * @param string $key       The column to key by.
	 * @param string $key_value The column to keep as the value.
	 *
	 * @return array The rows keyed by $key.
	 */
	function array_rekey($array, $key, $key_value) {
		return array_column((array) $array, $key_value, $key);
	}
}

beforeEach(function () {
	$GLOBALS['__test_realms'] = [];
	unset($GLOBALS['__test_query']);
});

describe('intropage_detail_title', function () {
	it('escapes the detail name and alarm colour', function () {
		$html = intropage_detail_title(['name' => 'Hosts <b>down</b>', 'alarm' => 'red"x']);

		expect($html)->toContain('Hosts &lt;b&gt;down&lt;/b&gt;')
			->and($html)->toContain('color_red&quot;x_bubble')
			->and($html)->not->toContain('<b>');
	});
});

describe('intropage_panel_setting_label', function () {
	it('escapes the panel name and description', function () {
		$html = intropage_panel_setting_label(['name' => 'NTP & DNS', 'description' => '<i>checks</i>']);

		expect($html)->toContain('NTP &amp; DNS')
			->and($html)->toContain('&lt;i&gt;checks&lt;/i&gt;</span>');
	});
});

describe('intropage_configure_panel', function () {
	it('prints every panel row label escaped', function () {
		$_SESSION['sess_user_id']  = 401;
		$GLOBALS['__test_realms']  = ['intropage_admin.php' => true];
		$GLOBALS['__test_query']   = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM plugin_intropage_panel_data') !== false) {
				return [[
					'panel_id'         => 'ntp_dns',
					'id'               => 9,
					'name'             => 'Panel <b>9</b>',
					'level'            => 1,
					'description'      => 'About <i>9</i>',
					'refresh_interval' => 300,
					'default_refresh'  => 300,
					'trend_interval'   => 300,
					'default_trefresh' => 300,
					'user_id'          => 401,
				]];
			}

			return $kind === 'assoc' ? [] : '';
		};

		ob_start();
		intropage_configure_panel();
		$html = ob_get_clean();

		// User, system and trend sections each list the panel once.
		expect(substr_count($html, 'Panel &lt;b&gt;9&lt;/b&gt;'))->toBe(3)
			->and(substr_count($html, 'About &lt;i&gt;9&lt;/i&gt;'))->toBe(3)
			->and($html)->not->toContain('<b>9</b>');
	});

	it('prints each dashboard name in an escaped, themed text box', function () {
		$_SESSION['sess_user_id']  = 401;
		$GLOBALS['__test_realms']  = [];
		$GLOBALS['__test_query']   = function ($kind, $sql, $params) {
			if (strpos($sql, 'FROM plugin_intropage_dashboard') !== false) {
				return [['dashboard_id' => 2, 'name' => 'Ops & <b>NOC</b>']];
			}

			return $kind === 'assoc' ? [] : '';
		};

		ob_start();
		intropage_configure_panel();
		$html = ob_get_clean();

		expect($html)->toContain('<input type="text" class="ui-state-default ui-corner-all" name="name_2" value="Ops &amp; &lt;b&gt;NOC&lt;/b&gt;">')
			->and($html)->not->toContain('<b>NOC</b>');
	});
});
