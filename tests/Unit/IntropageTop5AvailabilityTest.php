<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The Bottom Availability panel reads its alarm levels in the stored
 * yellow/red order.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/top5.php';

beforeEach(function () {
	$GLOBALS['__test_db_calls']     = [];
	$GLOBALS['__test_simple_perms'] = true;
	$GLOBALS['config']['is_web']    = false;
});

afterEach(function () {
	unset($GLOBALS['__test_query']);
});

it('colours each device by the yellow and red availability levels', function (string $availability, string $square, string $alarm) {
	$GLOBALS['__test_config'] = ['intropage_alert_worst_availability' => '99/95'];
	$GLOBALS['__test_query']  = fn ($kind, $sql) => strpos($sql, 'FROM host') !== false
		? [['description' => 'dev', 'id' => 1, 'availability' => $availability]]
		: ($kind === 'assoc' || $kind === 'row' ? [] : '');

	top5_availability(['id' => 7, 'data' => '', 'alarm' => 'grey', 'height' => 'normal'], 5);

	$saved = null;

	foreach ($GLOBALS['__test_db_calls'] as $call) {
		if (strpos($call['sql'], 'SET data = ?') !== false) {
			$saved = $call['params'];
		}
	}

	expect($saved[1])->toBe($alarm)
		->and($saved[0])->toContain("color_$square");
})->with([
	'between the levels' => ['97', 'yellow', 'yellow'],
	'below both levels'  => ['90', 'red', 'red'],
]);

it('uses the same levels in the detail window', function () {
	$GLOBALS['__test_config'] = ['intropage_alert_worst_availability' => '99/95'];
	$GLOBALS['__test_query']  = fn ($kind, $sql) => strpos($sql, 'FROM host') !== false
		? [['description' => 'dev', 'id' => 1, 'availability' => '97']]
		: ($kind === 'assoc' || $kind === 'row' ? [] : '');

	$_SESSION['sess_user_id'] = 5;

	$panel = top5_availability_detail();

	expect($panel['alarm'])->toBe('yellow')
		->and($panel['detail'])->toContain('color_yellow');
});
