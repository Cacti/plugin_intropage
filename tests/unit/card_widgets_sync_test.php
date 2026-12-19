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

/*
 * css/card-widgets.css is a verbatim copy of Cacti core's
 * include/css/card-widgets.css.  It is loaded only when the running core does
 * not ship the file.  The pinned hash is the core file as of
 * Cacti/cacti#9322 and Cacti/cacti#9323;
 * re-sync the file and update the hash together.
 */

test('the bundled card widget stylesheet is the pinned copy of the core file', function () {
	$file = dirname(__DIR__, 2) . '/css/card-widgets.css';

	expect(is_file($file))->toBeTrue()
		->and(hash_file('sha256', $file))->toBe('f1b152e70086de7b31ea3e27b6f66b7a199d21d9d29fff38af0bd66d833e6301');
});
