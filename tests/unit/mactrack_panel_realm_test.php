<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The MacTrack panels are rendered by the poller for each user, so they
 * check the MacTrack realms of the panel user through
 * intropage_user_realm_auth() rather than the session.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/mactrack.php';

/*
 * The unit bootstrap's is_realm_allowed() grants every realm, so a realm is
 * refused here by marking it as belonging to a disabled plugin.
 */
if (!function_exists('api_plugin_realm_is_disabled')) {
	function api_plugin_realm_is_disabled($realm_id, $force = false) {
		return !empty($GLOBALS['__test_disabled_realms'][$realm_id]);
	}
}

/**
 * Returns the data save_panel_result() stored for the panel.
 *
 * @return string The stored panel data.
 */
function mactrack_realm_saved_data(): string {
	$saves = array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => $call['fn'] === 'db_execute_prepared'
		&& str_contains($call['sql'], 'UPDATE plugin_intropage_panel_data')));

	return (string) ($saves[0]['params'][0] ?? '');
}

beforeEach(function () {
	$GLOBALS['__test_db_calls']           = [];
	$GLOBALS['__test_enabled_plugins']    = ['mactrack' => true];
	$GLOBALS['user_auth_realm_filenames'] = ['mactrack_view_sites.php' => 120, 'mactrack_devices.php' => 121];
	$GLOBALS['__test_mactrack_reads']     = 0;

	$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
		if (str_contains($sql, 'mac_track_')) {
			$GLOBALS['__test_mactrack_reads']++;
		}

		return $kind === 'assoc' ? [] : ($kind === 'cell' ? 0 : []);
	};
});

afterEach(function () {
	unset(
		$GLOBALS['__test_enabled_plugins'],
		$GLOBALS['__test_disabled_realms'],
		$GLOBALS['__test_mactrack_reads'],
		$GLOBALS['__test_query'],
		$GLOBALS['user_auth_realm_filenames']
	);
});

it('reads MacTrack for a panel user holding either realm', function (string $fn, array $disabled) {
	$GLOBALS['__test_disabled_realms'] = $disabled;

	$fn(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'green'], 601);

	expect($GLOBALS['__test_mactrack_reads'])->toBeGreaterThan(0)
		->and(mactrack_realm_saved_data())->not->toBe('You don\'t have plugin permission');
})->with([
	'mactrack, viewer'       => ['mactrack', [121 => true]],
	'mactrack, admin'        => ['mactrack', [120 => true]],
	'mactrack_sites, viewer' => ['mactrack_sites', [121 => true]],
	'mactrack_sites, admin'  => ['mactrack_sites', [120 => true]],
]);

it('refuses a panel user holding neither realm', function (string $fn) {
	$GLOBALS['__test_disabled_realms'] = [120 => true, 121 => true];

	$fn(['id' => 1, 'height' => 'normal', 'data' => '', 'alarm' => 'green'], 601);

	expect($GLOBALS['__test_mactrack_reads'])->toBe(0)
		->and(mactrack_realm_saved_data())->toBe('You don\'t have plugin permission');
})->with(['mactrack', 'mactrack_sites']);
