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

describe('versioned dataset contract and transformations (#544, #546)', function () {
	it('builds fresh dataset envelopes and checks TTL boundaries', function () {
		$env = intropage_dataset_envelope('availability', [['host' => 'r1', 'up' => 1]], ['site' => 4], 60, 1000);

		expect($env['schema'])->toBe(1)
			->and($env['provider'])->toBe('availability')
			->and(intropage_dataset_is_fresh($env, 1000))->toBeTrue()
			->and(intropage_dataset_is_fresh($env, 1059))->toBeTrue()
			->and(intropage_dataset_is_fresh($env, 1060))->toBeFalse()
			->and(intropage_dataset_is_fresh($env, 999))->toBeFalse();
	});

	it('filters, sorts, limits, and aggregates datasets', function () {
		$env = intropage_dataset_envelope('devices', [
			['site' => 1, 'name' => 'sw1', 'cpu' => 20],
			['site' => 2, 'name' => 'sw2', 'cpu' => 80],
			['site' => 1, 'name' => 'sw3', 'cpu' => 60],
		]);

		$res = intropage_transform_dataset($env, [
			'filter'    => ['site' => 1],
			'sort'      => ['field' => 'cpu', 'direction' => 'desc'],
			'limit'     => 2,
			'aggregate' => ['op' => 'avg', 'field' => 'cpu'],
		]);

		expect(array_column($res['rows'], 'name'))->toBe(['sw3', 'sw1'])
			->and($res['aggregate']['value'])->toBe(40.0);
	});
});

describe('permission-scoped snapshot cache and query telemetry (#545, #547, #552)', function () {
	it('isolates cached datasets by user_id and scope', function () {
		$loads = 0;
		$loader = function () use (&$loads): array {
			$loads++;

			return [['count' => $loads]];
		};

		$a = intropage_scoped_cache_get('avail', 1, $loader, 60, ['site' => 10], 2000);
		$b = intropage_scoped_cache_get('avail', 1, $loader, 60, ['site' => 10], 2010);
		$c = intropage_scoped_cache_get('avail', 2, $loader, 60, ['site' => 10], 2010);

		expect($a['cache_hit'])->toBeFalse()
			->and($b['cache_hit'])->toBeTrue()
			->and($c['cache_hit'])->toBeFalse()
			->and($loads)->toBe(2);
	});

	it('tracks per-panel timing and flags slow panels', function () {
		intropage_record_panel_timing('', 0.0, 0, true);
		intropage_record_panel_timing('fast_panel', 12.5, 2);
		intropage_record_panel_timing('slow_panel', 310.0, 14);

		$stats = intropage_panel_timing_stats(250.0);

		expect($stats['slow'])->toBe(['slow_panel'])
			->and($stats['panels']['slow_panel']['queries'])->toBe(14);
	});
});

describe('versioned dashboard JSON and fuzzed inputs (#549, #550, #508)', function () {
	it('round-trips versioned dashboard JSON and rejects malformed JSON safely', function () {
		$json = intropage_export_dashboard_json([
			['instance_id' => 'p1', 'panel_id' => 'info', 'options' => ['rows' => 5], 'position' => 0],
			['instance_id' => 'p2', 'panel_id' => 'thold_events', 'options' => ['site' => 2], 'position' => 1],
		], ['site' => 2], 'compact');

		$parsed = intropage_import_dashboard_json($json);

		expect($parsed['ok'])->toBeTrue()
			->and($parsed['dashboard']['layout'])->toBe('compact')
			->and($parsed['dashboard']['panels'])->toHaveCount(2)
			->and($parsed['dashboard']['variables'])->toBe(['site' => 2]);

		mt_srand(20261226);
		for ($i = 0; $i < 80; $i++) {
			$fuzz = substr(str_shuffle('{"schema":1,"panels":[],abc123}'), 0, mt_rand(0, 32));
			$res  = intropage_import_dashboard_json($fuzz);
			expect($res)->toHaveKeys(['ok', 'error', 'dashboard']);
		}

		$edgeCases = [
			'{"schema":1,"panels":[]}',
			'{"schema":1,"panels":{"foo":{"panel_id":"info","instance_id":["bad"],"position":"bad"}}}',
		];
		foreach ($edgeCases as $edgeJson) {
			$res = intropage_import_dashboard_json($edgeJson);
			expect($res['ok'])->toBeTrue()
				->and($res['dashboard']['layout'])->toBe('grid');
		}
	});

	it('registers and queries named dataset providers through scoped cache and transforms', function () {
		intropage_register_dataset_provider('test_devices', function (int $user_id, array $scope): array {
			return [
				['user' => $user_id, 'site' => $scope['site_id'] ?? 0, 'status' => 'up'],
				['user' => $user_id, 'site' => $scope['site_id'] ?? 0, 'status' => 'down'],
			];
		}, 120);

		$missing = intropage_query_dataset_provider('nonexistent', 1);
		expect($missing['ok'])->toBeFalse()
			->and($missing['error'])->toBe('unknown_provider');

		$res = intropage_query_dataset_provider('test_devices', 5, ['site_id' => 3], ['filter' => ['status' => 'down']], 5000);
		expect($res['ok'])->toBeTrue()
			->and($res['envelope']['rows'])->toHaveCount(1)
			->and($res['envelope']['rows'][0]['site'])->toBe(3);
	});
});
