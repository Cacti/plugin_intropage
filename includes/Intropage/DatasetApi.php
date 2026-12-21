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

namespace Cacti\Plugin\Intropage;

/**
 * Namespaced Intropage dataset, cache, timing, timeline, and dashboard JSON API.
 */
final class DatasetApi {
	/** Largest dashboard JSON document importDashboardJson() reads, in bytes. */
	private const IMPORT_MAX_BYTES = 262144;

	/** Deepest nesting importDashboardJson() decodes. */
	private const IMPORT_MAX_DEPTH = 8;

	/** Most panels an imported dashboard may hold. */
	private const IMPORT_MAX_PANELS = 200;

	/** Most variables, or options of one panel, an imported dashboard may hold. */
	private const IMPORT_MAX_ENTRIES = 100;

	/**
	 * Builds a versioned Intropage dataset envelope (#544).
	 *
	 * @param string               $provider Dataset provider identifier.
	 * @param array<int, mixed>    $rows     Dataset rows.
	 * @param array<string, mixed> $meta     Optional metadata.
	 * @param int                  $ttl      Time-to-live in seconds.
	 * @param int|null             $now      Optional Unix timestamp.
	 *
	 * @return array{schema:int, provider:string, generated_at:int, ttl:int, meta:array<string, mixed>, rows:array<int, mixed>}
	 */
	public static function envelope(string $provider, array $rows, array $meta = [], int $ttl = 60, ?int $now = null): array {
		return [
			'schema'       => 1,
			'provider'     => $provider,
			'generated_at' => $now ?? time(),
			'ttl'          => max(1, $ttl),
			'meta'         => $meta,
			'rows'         => array_values($rows),
		];
	}

	/**
	 * Checks whether a dataset envelope is still fresh at $now.
	 *
	 * @param array<string, mixed> $envelope Dataset envelope.
	 * @param int|null             $now      Optional Unix timestamp.
	 *
	 * @return bool
	 */
	public static function isFresh(array $envelope, ?int $now = null): bool {
		$ts        = $now ?? time();
		$generated = (int) ($envelope['generated_at'] ?? 0);
		$ttl       = max(1, (int) ($envelope['ttl'] ?? 60));

		return $ts >= $generated && ($ts - $generated) < $ttl;
	}

	/**
	 * Applies reusable transformations (filter, sort, limit, aggregate) to a
	 * dataset envelope (#546).
	 *
	 * @param array<string, mixed> $envelope   Dataset envelope.
	 * @param array<string, mixed> $transforms Supported keys: filter, sort, limit, aggregate.
	 *
	 * @return array<string, mixed>
	 */
	public static function transform(array $envelope, array $transforms): array {
		$rows = is_array($envelope['rows'] ?? null) ? $envelope['rows'] : [];

		if (isset($transforms['filter']) && is_array($transforms['filter'])) {
			foreach ($transforms['filter'] as $field => $expected) {
				$rows = array_values(array_filter($rows, function ($row) use ($field, $expected): bool {
					return is_array($row) && ($row[$field] ?? null) === $expected;
				}));
			}
		}

		if (isset($transforms['sort']) && is_array($transforms['sort'])) {
			$field = (string) ($transforms['sort']['field'] ?? '');
			$dir   = strtolower((string) ($transforms['sort']['direction'] ?? 'asc')) === 'desc' ? -1 : 1;

			if ($field !== '') {
				usort($rows, function ($a, $b) use ($field, $dir): int {
					$va = is_array($a) ? ($a[$field] ?? null) : null;
					$vb = is_array($b) ? ($b[$field] ?? null) : null;

					return ($va <=> $vb) * $dir;
				});
			}
		}

		if (isset($transforms['limit'])) {
			$limit = max(0, (int) $transforms['limit']);
			$rows  = array_slice($rows, 0, $limit);
		}

		if (isset($transforms['aggregate']) && is_array($transforms['aggregate'])) {
			$op    = (string) ($transforms['aggregate']['op'] ?? 'count');
			$field = (string) ($transforms['aggregate']['field'] ?? '');
			$val   = 0.0;

			if ($op === 'count') {
				$val = (float) count($rows);
			} elseif ($field !== '') {
				$count = 0;

				foreach ($rows as $row) {
					if (is_array($row) && isset($row[$field]) && is_numeric($row[$field])) {
						$val += (float) $row[$field];
						$count++;
					}
				}

				if ($op === 'avg') {
					$val = $count > 0 ? $val / $count : null;
				}
			}

			$envelope['aggregate'] = ['op' => $op, 'field' => $field, 'value' => $val];
		}

		$envelope['rows'] = $rows;

		return $envelope;
	}

	/**
	 * Builds a permission-scoped cache key (#545, #547).
	 *
	 * @param string               $dataset_id Dataset identifier.
	 * @param int                  $user_id    Cacti user id.
	 * @param array<string, mixed> $scope      Optional scope parameters (e.g. site_id).
	 *
	 * @return string
	 */
	public static function scopedCacheKey(string $dataset_id, int $user_id, array $scope = []): string {
		ksort($scope);

		return $dataset_id . ':u' . $user_id . ':' . hash('sha256', (string) json_encode($scope));
	}

	/**
	 * Fetches or computes a permission-scoped dataset through a bounded per-request memoisation cache.
	 *
	 * The cache is a static array, so it lives for one PHP request only; the TTL
	 * decides whether an entry is reused within that request, not across requests.
	 *
	 * @param string               $dataset_id Dataset identifier.
	 * @param int                  $user_id    Cacti user id.
	 * @param callable             $loader     Callback fn(): array returning rows or envelope.
	 * @param int                  $ttl        Cache TTL in seconds.
	 * @param array<string, mixed> $scope      Scope parameters.
	 * @param int|null             $now        Optional Unix timestamp.
	 *
	 * @return array{envelope:array<string, mixed>, cache_hit:bool, duration_ms:float}
	 */
	public static function scopedCacheGet(string $dataset_id, int $user_id, callable $loader, int $ttl = 60, array $scope = [], ?int $now = null): array {
		static $cache = [];

		$ts  = $now ?? time();
		$key = self::scopedCacheKey($dataset_id, $user_id, $scope);

		if (isset($cache[$key]) && self::isFresh($cache[$key], $ts)) {
			return ['envelope' => $cache[$key], 'cache_hit' => true, 'duration_ms' => 0.0];
		}

		if (count($cache) >= 1024) {
			array_shift($cache);
		}

		$t0  = microtime(true);
		$raw = $loader();
		$ms  = round((microtime(true) - $t0) * 1000, 3);

		$envelope = (is_array($raw) && isset($raw['schema'], $raw['rows']))
			? $raw
			: self::envelope($dataset_id, is_array($raw) ? $raw : [], $scope, $ttl, $ts);

		$cache[$key] = $envelope;

		return ['envelope' => $envelope, 'cache_hit' => false, 'duration_ms' => $ms];
	}

	/**
	 * Records per-panel execution duration and query count (#552), kept in memory for the current request only.
	 *
	 * @param string $panel_id    Panel identifier.
	 * @param float  $duration_ms Execution time in milliseconds.
	 * @param int    $query_count Number of DB queries executed.
	 * @param bool   $reset       When true, resets stored timings.
	 *
	 * @return array<string, array{runs:int, total_ms:float, max_ms:float, queries:int}>
	 */
	public static function recordTiming(string $panel_id, float $duration_ms, int $query_count = 0, bool $reset = false): array {
		static $timings = [];

		if ($reset) {
			$timings = [];

			return $timings;
		}

		if ($panel_id === '') {
			return $timings;
		}

		if (!isset($timings[$panel_id])) {
			$timings[$panel_id] = ['runs' => 0, 'total_ms' => 0.0, 'max_ms' => 0.0, 'queries' => 0];
		}

		$ms = max(0.0, $duration_ms);
		$timings[$panel_id]['runs']++;
		$timings[$panel_id]['total_ms'] += $ms;
		$timings[$panel_id]['max_ms']    = max($timings[$panel_id]['max_ms'], $ms);
		$timings[$panel_id]['queries']  += max(0, $query_count);

		return $timings;
	}

	/**
	 * Returns panel timing stats and identifies slow panels exceeding $slow_threshold_ms.
	 *
	 * @param float $slow_threshold_ms Threshold in milliseconds.
	 *
	 * @return array{panels:array<string, mixed>, slow:array<int, string>}
	 */
	public static function timingStats(float $slow_threshold_ms = 250.0): array {
		$all  = self::recordTiming('', 0.0, 0, false);
		$slow = [];

		unset($all['']);

		foreach ($all as $panel_id => $stat) {
			if ($stat['max_ms'] >= $slow_threshold_ms) {
				$slow[] = $panel_id;
			}
		}

		return ['panels' => $all, 'slow' => $slow];
	}

	/**
	 * Exports a versioned dashboard JSON document with independent panel
	 * identities, layout mode, and dashboard variables (#549, #550, #508).
	 *
	 * @param array<int, array<string, mixed>> $panels    Panel definitions.
	 * @param array<string, mixed>             $variables Dashboard variables.
	 * @param string                           $layout    Layout mode ('grid' or 'compact').
	 *
	 * @return string JSON document.
	 *
	 * @throws \JsonException When the dashboard cannot be encoded as JSON.
	 */
	public static function exportDashboardJson(array $panels, array $variables = [], string $layout = 'grid'): string {
		$mode = in_array($layout, ['grid', 'compact'], true) ? $layout : 'grid';
		$norm = [];

		foreach ($panels as $idx => $p) {
			if (!is_array($p) || empty($p['panel_id'])) {
				continue;
			}
			$norm[] = [
				'instance_id' => (string) ($p['instance_id'] ?? ('inst_' . ($idx + 1))),
				'panel_id'    => (string) $p['panel_id'],
				'options'     => is_array($p['options'] ?? null) ? $p['options'] : [],
				'position'    => (int) ($p['position'] ?? $idx),
			];
		}

		return json_encode([
			'schema'    => 1,
			'layout'    => $mode,
			'variables' => $variables,
			'panels'    => $norm,
		], JSON_THROW_ON_ERROR);
	}

	/**
	 * Validates and imports a versioned dashboard JSON document (#550).
	 *
	 * @param string $json Raw JSON string.
	 *
	 * @return array{ok:bool, error:string, dashboard:array<string, mixed>|null}
	 */
	public static function importDashboardJson(string $json): array {
		if (strlen($json) > self::IMPORT_MAX_BYTES) {
			return ['ok' => false, 'error' => 'Dashboard JSON is too large', 'dashboard' => null];
		}

		$data = json_decode($json, true, self::IMPORT_MAX_DEPTH);

		if (!is_array($data) || ($data['schema'] ?? null) !== 1 || !is_array($data['panels'] ?? null)) {
			return ['ok' => false, 'error' => 'Invalid dashboard JSON schema', 'dashboard' => null];
		}

		if (count($data['panels']) > self::IMPORT_MAX_PANELS
			|| (is_array($data['variables'] ?? null) && count($data['variables']) > self::IMPORT_MAX_ENTRIES)) {
			return ['ok' => false, 'error' => 'Dashboard JSON has too many panels or variables', 'dashboard' => null];
		}

		$raw_layout = $data['layout'] ?? 'grid';
		$layout     = in_array($raw_layout, ['grid', 'compact'], true) ? $raw_layout : 'grid';
		$panels     = [];
		$pos        = 0;

		foreach ($data['panels'] as $p) {
			if (!is_array($p) || empty($p['panel_id']) || !is_string($p['panel_id'])) {
				continue;
			}
			if (is_array($p['options'] ?? null) && count($p['options']) > self::IMPORT_MAX_ENTRIES) {
				return ['ok' => false, 'error' => 'Dashboard JSON has too many panel options', 'dashboard' => null];
			}

			$instance_id = (isset($p['instance_id']) && is_string($p['instance_id']) && $p['instance_id'] !== '')
				? $p['instance_id']
				: ('inst_' . ($pos + 1));
			$position    = (isset($p['position']) && is_numeric($p['position']))
				? (int) $p['position']
				: $pos;
			$panels[]    = [
				'instance_id' => $instance_id,
				'panel_id'    => $p['panel_id'],
				'options'     => is_array($p['options'] ?? null) ? $p['options'] : [],
				'position'    => $position,
			];
			$pos++;
		}

		return [
			'ok'        => true,
			'error'     => '',
			'dashboard' => [
				'schema'    => 1,
				'layout'    => $layout,
				'variables' => is_array($data['variables'] ?? null) ? $data['variables'] : [],
				'panels'    => $panels,
			],
		];
	}

	/**
	 * Merges timestamped availability snapshots, Thold events (#551), and Stream
	 * sender freshness (#553) onto a synchronized chronological timeline (#548).
	 *
	 * @param array<int, array<string, mixed>> $availability Availability points with 'ts'.
	 * @param array<int, array<string, mixed>> $thold_events Thold events with 'ts'.
	 * @param array<int, array<string, mixed>> $stream_rows  Stream freshness points with 'ts'.
	 *
	 * @return array<int, array<string, mixed>> Sorted ascending by 'ts'.
	 */
	public static function mergeTimelineOverlays(array $availability, array $thold_events = [], array $stream_rows = []): array {
		$timeline = [];

		foreach ($availability as $row) {
			if (is_array($row) && isset($row['ts'])) {
				$timeline[] = ['ts' => (int) $row['ts'], 'source' => 'availability', 'data' => $row];
			}
		}

		foreach ($thold_events as $row) {
			if (is_array($row) && isset($row['ts'])) {
				$timeline[] = ['ts' => (int) $row['ts'], 'source' => 'thold', 'data' => $row];
			}
		}

		foreach ($stream_rows as $row) {
			if (is_array($row) && isset($row['ts'])) {
				$timeline[] = ['ts' => (int) $row['ts'], 'source' => 'stream', 'data' => $row];
			}
		}

		usort($timeline, function (array $a, array $b): int {
			return $a['ts'] <=> $b['ts'];
		});

		return $timeline;
	}

	/**
	 * Registers or queries a named Intropage dataset provider (#543, #544).
	 *
	 * @param string        $provider_id Provider identifier (e.g. 'availability', 'thold_breaches').
	 * @param callable|null $handler     Optional callback fn(int $user_id, array $scope): array.
	 * @param int           $ttl         Default cache TTL in seconds.
	 *
	 * @return array<string, array{handler:callable, ttl:int}>
	 */
	public static function providerRegistry(string $provider_id = '', ?callable $handler = null, int $ttl = 60): array {
		static $registry = [];

		if ($provider_id !== '' && $handler !== null) {
			$registry[$provider_id] = [
				'handler' => $handler,
				'ttl'     => max(1, $ttl),
			];
		}

		return $registry;
	}

	/**
	 * Registers a named Intropage dataset provider.
	 *
	 * @param string   $provider_id Provider identifier.
	 * @param callable $handler     Callback fn(int $user_id, array $scope): array.
	 * @param int      $ttl         Default cache TTL in seconds.
	 *
	 * @return void
	 */
	public static function registerProvider(string $provider_id, callable $handler, int $ttl = 60): void {
		self::providerRegistry($provider_id, $handler, $ttl);
	}

	/**
	 * Queries a registered Intropage dataset provider through the permission-scoped
	 * cache and optional dataset transformations.
	 *
	 * @param string               $provider_id Provider identifier.
	 * @param int                  $user_id     Cacti user id.
	 * @param array<string, mixed> $scope       Scope parameters (e.g. site_id).
	 * @param array<string, mixed> $transforms  Optional dataset transforms.
	 * @param int|null             $now         Optional Unix timestamp.
	 *
	 * @return array{ok:bool, error:string, envelope:array<string, mixed>|null, cache_hit:bool}
	 */
	public static function queryProvider(string $provider_id, int $user_id, array $scope = [], array $transforms = [], ?int $now = null): array {
		$registry = self::providerRegistry();

		if (!isset($registry[$provider_id])) {
			return ['ok' => false, 'error' => 'unknown_provider', 'envelope' => null, 'cache_hit' => false];
		}

		$entry  = $registry[$provider_id];
		$result = self::scopedCacheGet(
			$provider_id,
			$user_id,
			fn (): array => ($entry['handler'])($user_id, $scope),
			$entry['ttl'],
			$scope,
			$now
		);

		$envelope = !empty($transforms)
			? self::transform($result['envelope'], $transforms)
			: $result['envelope'];

		return ['ok' => true, 'error' => '', 'envelope' => $envelope, 'cache_hit' => $result['cache_hit']];
	}
}
