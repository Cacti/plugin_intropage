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

use Cacti\Plugin\Intropage\DatasetApi;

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

	it('averages measurements without treating missing samples as zero', function () {
		$transform = ['aggregate' => ['op' => 'avg', 'field' => 'cpu']];
		$missing   = [['cpu' => null], [], ['cpu' => 'U']];
		$env       = intropage_dataset_envelope('devices', $missing);

		expect(intropage_transform_dataset($env, $transform)['aggregate']['value'])->toBeNull();

		$env['rows'][] = ['cpu' => '80'];
		expect(intropage_transform_dataset($env, $transform)['aggregate']['value'])->toBe(80.0);

		$env['rows'][] = ['cpu' => 0];
		expect(intropage_transform_dataset($env, $transform)['aggregate']['value'])->toBe(40.0);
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
	it('uses the same cache key for reordered filters and separates sites', function () {
		$key = intropage_scoped_cache_key('devices', 7, ['site' => 1, 'status' => 'up']);

		expect(intropage_scoped_cache_key('devices', 7, ['status' => 'up', 'site' => 1]))->toBe($key)
			->and(intropage_scoped_cache_key('devices', 7, ['status' => 'up', 'site' => 2]))->not->toBe($key);
	});

	it('evicts the oldest snapshot when a new site exceeds the cache capacity', function () {
		$load = static fn (): array => [['count' => 1]];

		for ($site = 1; $site <= 1024; $site++) {
			intropage_scoped_cache_get('site_counts', 4, $load, 60, ['site' => $site], 3000);
		}

		expect(intropage_scoped_cache_get('site_counts', 4, $load, 60, ['site' => 1], 3001)['cache_hit'])->toBeTrue();

		intropage_scoped_cache_get('site_counts', 4, $load, 60, ['site' => 1025], 3002);

		expect(intropage_scoped_cache_get('site_counts', 4, $load, 60, ['site' => 2], 3003)['cache_hit'])->toBeTrue()
			->and(intropage_scoped_cache_get('site_counts', 4, $load, 60, ['site' => 1], 3003)['cache_hit'])->toBeFalse();
	});

	it('isolates cached datasets by user_id and scope', function () {
		$loads  = 0;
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
	it('keeps valid panels when exporting and importing incomplete layouts', function () {
		$json = intropage_export_dashboard_json([['position' => 0], ['panel_id' => 'info', 'instance_id' => 'left']]);
		$data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

		expect(array_column($data['panels'], 'instance_id'))->toBe(['left']);

		$data['panels'][] = ['panel_id' => 42];
		$data['panels'][] = ['panel_id' => 'thold_events'];
		$parsed           = intropage_import_dashboard_json(json_encode($data, JSON_THROW_ON_ERROR));

		expect($parsed['ok'])->toBeTrue()
			->and(array_column($parsed['dashboard']['panels'], 'panel_id'))->toBe(['info', 'thold_events'])
			->and($parsed['dashboard']['panels'][1]['instance_id'])->toBe('inst_2');
	});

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

		$fuzzInputs = ['', '{', '}', '{"schema":1', '{"schema":1,"panels":[', 'schema":1,"panels":[]}', '[1,2,3]', '"abc123"', '{"panels":[],abc123}', '{"schema":1,"panels":[],abc123}'];

		foreach ($fuzzInputs as $fuzz) {
			$res = intropage_import_dashboard_json($fuzz);
			expect($res)->toHaveKeys(['ok', 'error', 'dashboard']);
		}

		$deep = str_repeat('[', 20) . str_repeat(']', 20);
		expect(intropage_import_dashboard_json('{"schema":1,"panels":[],"variables":{"a":' . $deep . '}}')['ok'])->toBeFalse();
		expect(intropage_import_dashboard_json(json_encode(['schema' => 1, 'panels' => array_fill(0, 201, ['panel_id' => 'info'])], JSON_THROW_ON_ERROR))['ok'])->toBeFalse();
		expect(intropage_import_dashboard_json(json_encode(['schema' => 1, 'panels' => [], 'variables' => array_fill(0, 101, 1)], JSON_THROW_ON_ERROR))['ok'])->toBeFalse();
		expect(intropage_import_dashboard_json(json_encode(['schema' => 1, 'panels' => [['panel_id' => 'info', 'options' => array_fill(0, 101, 1)]]], JSON_THROW_ON_ERROR))['ok'])->toBeFalse();
		expect(intropage_import_dashboard_json('{"schema":1,"panels":[],"pad":"' . str_repeat('a', 262144) . '"}')['ok'])->toBeFalse();
		expect(fn () => intropage_export_dashboard_json([['panel_id' => 'info', 'options' => ['bad' => "\xff"]]]))->toThrow(JsonException::class);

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

	it('preserves a provider envelope and counts filtered rows without changing the cached snapshot', function () {
		$rows     = [['site' => 1], ['site' => 1], ['site' => 2]];
		$envelope = intropage_dataset_envelope('device_totals', $rows, ['source' => 'poller'], 30, 6000);
		$provider = static fn (int $user_id, array $scope): array => $envelope;
		intropage_dataset_provider_registry('device_totals', $provider, 120);

		$result = intropage_query_dataset_provider('device_totals', 9, [], [
			'filter'    => ['site' => 1],
			'aggregate' => ['op' => 'count'],
		], 6001);
		$cached = intropage_query_dataset_provider('device_totals', 9, [], [], 6029);

		expect(intropage_dataset_provider_registry()['device_totals']['ttl'])->toBe(120)
			->and($result['envelope']['aggregate']['value'])->toBe(2.0)
			->and($cached['cache_hit'])->toBeTrue()
			->and($cached['envelope'])->toBe($envelope)
			->and(intropage_query_dataset_provider('device_totals', 9, [], [], 6030)['cache_hit'])->toBeFalse();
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

describe('namespaced Cacti\\Plugin\\Intropage\\DatasetApi', function () {
	it('provides the namespaced DatasetApi static methods', function () {
		$env = DatasetApi::envelope('ns_avail', [['host' => 'r1', 'cpu' => 50]], ['site' => 2], 60, 3000);
		expect($env['schema'])->toBe(1)
			->and(DatasetApi::isFresh($env, 3059))->toBeTrue()
			->and(DatasetApi::isFresh($env, 3060))->toBeFalse();

		$transformed = DatasetApi::transform($env, ['aggregate' => ['op' => 'sum', 'field' => 'cpu']]);
		expect($transformed['aggregate']['value'])->toBe(50.0);

		$key1 = DatasetApi::scopedCacheKey('ns_avail', 1, ['b' => 2, 'a' => 1]);
		$key2 = DatasetApi::scopedCacheKey('ns_avail', 1, ['a' => 1, 'b' => 2]);
		expect($key1)->toBe($key2);

		$cached = DatasetApi::scopedCacheGet('ns_avail', 1, fn (): array => [['host' => 'r1']], 60, ['a' => 1], 3000);
		$hit    = DatasetApi::scopedCacheGet('ns_avail', 1, fn (): array => [['host' => 'r2']], 60, ['a' => 1], 3010);
		expect($cached['cache_hit'])->toBeFalse()
			->and($hit['cache_hit'])->toBeTrue();

		DatasetApi::recordTiming('', 0.0, 0, true);
		DatasetApi::recordTiming('ns_panel', 300.0, 4);
		$stats = DatasetApi::timingStats(250.0);
		expect($stats['slow'])->toBe(['ns_panel']);

		$json     = DatasetApi::exportDashboardJson([['panel_id' => 'info', 'instance_id' => 'ns1', 'position' => 0]], ['site' => 2], 'compact');
		$imported = DatasetApi::importDashboardJson($json);
		expect($imported['ok'])->toBeTrue()
			->and($imported['dashboard']['layout'])->toBe('compact');

		$timeline = DatasetApi::mergeTimelineOverlays(
			[['ts' => 200, 'up' => 1]],
			[['ts' => 100, 'event' => 'breach']],
			[['ts' => 150, 'sender' => 's1']]
		);
		expect(array_column($timeline, 'source'))->toBe(['thold', 'stream', 'availability']);

		DatasetApi::registerProvider('ns_provider', fn (int $uid, array $scope): array => [['uid' => $uid, 'scope' => $scope]], 60);
		$queried = DatasetApi::queryProvider('ns_provider', 9, ['site_id' => 7], [], 4000);
		expect($queried['ok'])->toBeTrue()
			->and($queried['envelope']['rows'][0]['uid'])->toBe(9);
	});
});
