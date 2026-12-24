<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

// Date format constants from Cacti's include/global_constants.php.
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
