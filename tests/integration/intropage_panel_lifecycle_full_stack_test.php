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
	require_once __DIR__ . '/../../includes/functions.php';
	require_once __DIR__ . '/../../setup.php';
});

describe('Intropage full-stack panel lifecycle & enhancements', function () {
	it('validates panel registration, request vars, definition conversion, and prefixing end-to-end', function () {
		$panel = array(
			'panel_id'        => 'thold_breached',
			'plugin'          => 'thold',
			'name'            => 'Breached Thresholds',
			'description'     => 'Lists breached thresholds',
			'level'           => 0,
			'class'           => 'thold',
			'priority'        => 25,
			'alarm'           => 'red',
			'requires'        => 'thold',
			'update_func'     => 'thold_intropage_update',
			'details_func'    => 'thold_intropage_details',
			'file'            => 'plugins/thold/includes/intropage.php',
			'has_details'     => 1,
			'refresh'         => 300,
			'trefresh'        => 60,
			'enabled'         => 1,
			'request_vars'    => array('site_id' => 'numeric_list'),
		);

		$validated = intropage_validate_panel_registration($panel);
		expect($validated['errors'] ?? array())->toBe(array());

		$def = intropage_registration_to_definition($panel + intropage_registration_defaults());
		expect($def)->toBeArray()
			->and($def['name'])->toContain('Breached Thresholds')
			->and(intropage_source_prefix('thold'))->not->toBe('')
			->and(intropage_parse_numeric_list('1, 4, 9'))->toBe(array(1, 4, 9))
			->and(intropage_sanitize_request_var('numeric_list', '2,5', array()))->toBe(array(2, 5))
			->and(intropage_sanitize_request_var('numeric_list', '2,5,bad', array()))->toBe(array());
	});

	it('isolates multi-user scoped datasets and preserves dashboard JSON round-trip idempotency', function () {
		intropage_record_panel_timing('', 0.0, 0, true);

		$u1 = intropage_scoped_cache_get('site_summary', 101, fn (): array => array(
			array('ts' => 1700000000, 'site' => 'West', 'up' => 10, 'down' => 1),
			array('ts' => 1700000060, 'site' => 'East', 'up' => 20, 'down' => 0),
		), 60, array('site_id' => 1), 1700000100);

		$u2 = intropage_scoped_cache_get('site_summary', 202, fn (): array => array(
			array('ts' => 1700000000, 'site' => 'North', 'up' => 5, 'down' => 3),
		), 60, array('site_id' => 2), 1700000100);

		expect($u1['envelope']['rows'])->toHaveCount(2)
			->and($u2['envelope']['rows'])->toHaveCount(1);

		$sum = intropage_transform_dataset($u1['envelope'], array(
			'aggregate' => array('op' => 'sum', 'field' => 'up'),
		));
		expect($sum['aggregate']['value'])->toBe(30.0);

		$json1 = intropage_export_dashboard_json(
			array(array('instance_id' => 'p1', 'panel_id' => 'thold_breached', 'options' => array('limit' => 5), 'position' => 0)),
			array('site_id' => 1),
			'compact'
		);
		$imp = intropage_import_dashboard_json($json1);
		expect($imp['ok'])->toBeTrue();

		$json2 = intropage_export_dashboard_json(
			$imp['dashboard']['panels'],
			$imp['dashboard']['variables'],
			$imp['dashboard']['layout']
		);
		expect($json2)->toBe($json1);
	});

	it('ships valid panellib modules and plugin metadata', function () {
		$info = plugin_intropage_version();
		expect($info)->toHaveKey('name')
			->and($info['name'])->toBe('intropage');

		$panels = glob(__DIR__ . '/../../panellib/*.php') ?: array();
		expect(count($panels))->toBeGreaterThanOrEqual(10);
	});
});
