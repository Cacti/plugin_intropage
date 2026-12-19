<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/analyze.php';

/* Date format constants from Cacti's include/global_constants.php. */
foreach ([
	'GD_MO_D_Y'  => 0,
	'GD_MN_D_Y'  => 1,
	'GD_D_MO_Y'  => 2,
	'GD_D_MN_Y'  => 3,
	'GD_Y_MO_D'  => 4,
	'GD_Y_MN_D'  => 5,
	'GDC_HYPHEN' => 0,
	'GDC_SLASH'  => 1,
	'GDC_DOT'    => 2,
] as $intropage_test_name => $intropage_test_value) {
	if (!defined($intropage_test_name)) {
		define($intropage_test_name, $intropage_test_value);
	}
}

describe('analyse_log_detail', function () {
	beforeEach(function () {
		$this->log = tempnam(sys_get_temp_dir(), 'intropage-log-');

		$GLOBALS['__test_config'] = [
			'path_cactilog'              => $this->log,
			'intropage_analyse_log_rows' => 10,
			'default_date_format'        => 4,
			'default_datechar'           => 1,
		];

		$GLOBALS['__test_user_setting'] = ['intropage_important_period' => 3600];
		$_SESSION['sess_user_id']       = 1;
	});

	afterEach(function () {
		if (file_exists($this->log)) {
			unlink($this->log);
		}

		unset($GLOBALS['__test_config'], $GLOBALS['__test_user_setting'], $_SESSION['sess_user_id']);
	});

	it('escapes log lines in the detail view', function () {
		$line = date('Y/m/d H:i:s') . ' - AUTH LOGIN: User <b>x</b> & "y" failed';

		file_put_contents($this->log, $line . "\n");

		$panel = analyse_log_detail();

		expect($panel['detail'])->not->toContain('<b>x</b>');
		expect($panel['detail'])->toContain('&lt;b&gt;x&lt;/b&gt; &amp; &quot;y&quot;');
	});
});
