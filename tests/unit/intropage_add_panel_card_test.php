<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Adding a panel without reloading the dashboard: intropage_action=addpanelcard
 * adds the panel with the same checks as the full-page add and returns only
 * the new card; intropage_action=filterbar returns only the filter area.
 * User ids are unique per test because is_panel_allowed() caches the
 * resolved permissions per user.
 */

require_once __DIR__ . '/../../includes/functions.php';

/**
 * Scripts the permission and panel data reads for one test.
 *
 * @param array $permissions panel_id => 'on' map stored for the user
 * @param array $rows        panel data rows keyed by row id
 */
function intropage_card_fixture(array $permissions, array $rows): void {
	$GLOBALS['__test_query'] = function ($kind, $sql, $params) use ($permissions, $rows) {
		if (strpos($sql, 'FROM plugin_intropage_user_auth') !== false) {
			return json_encode($permissions);
		}

		if (strpos($sql, 'FROM plugin_intropage_panel_data') !== false) {
			$row = $rows[$params[0]] ?? null;

			if ($row === null) {
				return $kind === 'cell' ? '' : [];
			}

			return $kind === 'cell' ? $row['panel_id'] : $row;
		}

		return $kind === 'assoc' ? [] : '';
	};
}

function intropage_card_inserts(): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], function ($call) {
		return strpos($call['sql'], 'INSERT INTO plugin_intropage_panel_dashboard') !== false;
	}));
}

beforeEach(function () {
	$GLOBALS['__test_db_calls'] = [];
	$GLOBALS['__test_request']  = [];
	$GLOBALS['__test_tables']   = [];

	intropage_filter_reset_cache();
	intropage_registration_reset_cache();
});

afterEach(function () {
	unset($GLOBALS['__test_request'], $GLOBALS['__test_query'], $GLOBALS['__test_tables'], $_SERVER['REQUEST_METHOD']);

	intropage_filter_reset_cache();
	intropage_registration_reset_cache();
});

describe('intropage_action_add_panel_card', function () {
	it('adds the panel and returns only the new card', function () {
		$_SESSION['sess_user_id'] = 911;

		intropage_card_fixture(['favourite_graph' => 'on'], [3 => ['panel_id' => 'favourite_graph', 'height' => 'normal']]);
		$GLOBALS['__test_request'] = ['intropage_addpanel' => '3', 'dashboard_id' => '2'];

		$reply = json_decode(intropage_action_add_panel_card(), true);

		expect($reply['success'])->toBeTrue()
			->and($reply['id'])->toBe(3)
			->and($reply['html'])->toBe('<li id="panel_3" class="panel_1_1 grid_item"><div class="panel_wrapper"></div></li>')
			->and(intropage_card_inserts())->toHaveCount(1)
			->and(array_slice(intropage_card_inserts()[0]['params'], 0, 3))->toBe(['3', 911, '2']);
	});

	it('refuses a panel the user has no permission for', function () {
		$_SESSION['sess_user_id'] = 912;

		intropage_card_fixture(['alert_host' => 'on'], [3 => ['panel_id' => 'analyse_db', 'height' => 'normal']]);
		$GLOBALS['__test_request'] = ['intropage_addpanel' => '3', 'dashboard_id' => '2'];

		expect(json_decode(intropage_action_add_panel_card(), true))->toBe(['success' => false])
			->and(intropage_card_inserts())->toBe([]);
	});

	it('refuses an unknown panel name and an invalid dashboard', function () {
		$_SESSION['sess_user_id'] = 913;

		intropage_card_fixture(['favourite_graph' => 'on'], [3 => ['panel_id' => 'favourite_graph', 'height' => 'normal']]);

		$GLOBALS['__test_request'] = ['intropage_addpanel' => 'no_such_panel', 'dashboard_id' => '2'];
		expect(json_decode(intropage_action_add_panel_card(), true))->toBe(['success' => false]);

		$GLOBALS['__test_request'] = ['intropage_addpanel' => '3', 'dashboard_id' => '0'];
		expect(json_decode(intropage_action_add_panel_card(), true))->toBe(['success' => false]);

		expect(intropage_card_inserts())->toBe([]);
	});

	it('ignores the card request sent as GET', function () {
		$_SESSION['sess_user_id']  = 914;
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$GLOBALS['__test_request'] = ['intropage_action' => 'addpanelcard', 'intropage_addpanel' => '3', 'dashboard_id' => '2'];

		process_page_request_variables();

		expect(intropage_card_inserts())->toBe([]);
	});
});

describe('intropage_filter_bar', function () {
	it('is an empty container when no panel on the dashboard declares a filter', function () {
		expect(intropage_filter_bar(915, 1))->toBe("<span id='intropage_filterbar'></span>");
	});

	it('holds the Site filter while a site-aware panel is on the dashboard', function () {
		$GLOBALS['__test_tables'] = ['plugin_intropage_dashboard_filter' => true, 'plugin_intropage_panel_registration' => true];
		$GLOBALS['__test_query']  = function ($kind, $sql, $params) {
			if (strpos($sql, 'SELECT panel_id, request_vars') !== false) {
				return [['panel_id' => 'site_panel', 'request_vars' => json_encode([['name' => 'site', 'type' => 'numeric_list', 'default' => '-1']])]];
			}

			if (strpos($sql, 'SELECT DISTINCT pd.panel_id') !== false) {
				return [['panel_id' => 'site_panel']];
			}

			return $kind === 'assoc' ? [] : '';
		};

		$bar = intropage_filter_bar(916, 1);

		expect($bar)->toStartWith("<span id='intropage_filterbar'><select id='intropage_filter_site'")
			->and($bar)->toContain("</select>&nbsp; &nbsp;<input type='button' class='ui-button ui-corner-all ui-widget' id='intropage_save_filters' value='Save'")
			->and($bar)->toEndWith('</span>');
	});
});
