<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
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
 |                                                                         |
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

beforeAll(function () {
	require_once __DIR__ . '/../../includes/intropage_enhancements.php';
});

it('runs the full-stack dataset cache, transform, timeline overlay, timing, and dashboard JSON pipeline', function () {
	intropage_record_panel_timing('', 0.0, 0, true);

	// 1. Permission-scoped snapshot load
	$scoped = intropage_scoped_cache_get('site_avail', 7, function (): array {
		return [
			['ts' => 1700000100, 'site' => 'Edge', 'up' => 18, 'down' => 2],
			['ts' => 1700000200, 'site' => 'Core', 'up' => 40, 'down' => 0],
		];
	}, 120, ['site_id' => 0], 1700000250);

	intropage_record_panel_timing('site_avail', $scoped['duration_ms'], 1);

	// 2. Transform dataset (filter down > 0)
	$down = intropage_transform_dataset($scoped['envelope'], [
		'filter' => ['site' => 'Edge'],
		'limit'  => 5,
	]);
	expect($down['rows'])->toHaveCount(1);

	// 3. Synchronized timeline with Thold + Stream overlays
	$timeline = intropage_merge_timeline_overlays(
		$scoped['envelope']['rows'],
		[['ts' => 1700000150, 'event' => 'thold_breach', 'host' => 'edge-r1']],
		[['ts' => 1700000180, 'sender' => 'telegraf-edge', 'fresh' => true]]
	);
	expect(array_column($timeline, 'source'))->toBe(['availability', 'thold', 'stream', 'availability']);

	// 4. Export and re-import versioned dashboard JSON
	$json     = intropage_export_dashboard_json([['instance_id' => 'tl1', 'panel_id' => 'timeline', 'options' => ['window' => 3600]]], ['site_id' => 0], 'compact');
	$imported = intropage_import_dashboard_json($json);

	expect($imported['ok'])->toBeTrue()
		->and($imported['dashboard']['panels'][0]['panel_id'])->toBe('timeline');
});
