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

require_once __DIR__ . '/Intropage/DatasetApi.php';

use Cacti\Plugin\Intropage\DatasetApi;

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
function intropage_dataset_envelope(string $provider, array $rows, array $meta = array(), int $ttl = 60, ?int $now = null): array {
	return DatasetApi::envelope($provider, $rows, $meta, $ttl, $now);
}

/**
 * Checks whether a dataset envelope is still fresh at $now.
 *
 * @param array<string, mixed> $envelope Dataset envelope.
 * @param int|null             $now      Optional Unix timestamp.
 *
 * @return bool
 */
function intropage_dataset_is_fresh(array $envelope, ?int $now = null): bool {
	return DatasetApi::isFresh($envelope, $now);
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
function intropage_transform_dataset(array $envelope, array $transforms): array {
	return DatasetApi::transform($envelope, $transforms);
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
function intropage_scoped_cache_key(string $dataset_id, int $user_id, array $scope = array()): string {
	return DatasetApi::scopedCacheKey($dataset_id, $user_id, $scope);
}

/**
 * Fetches or computes a permission-scoped dataset through a bounded per-request memoisation cache (static array, one request only).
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
function intropage_scoped_cache_get(string $dataset_id, int $user_id, callable $loader, int $ttl = 60, array $scope = array(), ?int $now = null): array {
	return DatasetApi::scopedCacheGet($dataset_id, $user_id, $loader, $ttl, $scope, $now);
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
function intropage_record_panel_timing(string $panel_id, float $duration_ms, int $query_count = 0, bool $reset = false): array {
	return DatasetApi::recordTiming($panel_id, $duration_ms, $query_count, $reset);
}

/**
 * Returns panel timing stats and identifies slow panels exceeding $slow_threshold_ms.
 *
 * @param float $slow_threshold_ms Threshold in milliseconds.
 *
 * @return array{panels:array<string, mixed>, slow:array<int, string>}
 */
function intropage_panel_timing_stats(float $slow_threshold_ms = 250.0): array {
	return DatasetApi::timingStats($slow_threshold_ms);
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
 */
function intropage_export_dashboard_json(array $panels, array $variables = array(), string $layout = 'grid'): string {
	return DatasetApi::exportDashboardJson($panels, $variables, $layout);
}

/**
 * Validates and imports a versioned dashboard JSON document (#550).
 *
 * @param string $json Raw JSON string.
 *
 * @return array{ok:bool, error:string, dashboard:array<string, mixed>|null}
 */
function intropage_import_dashboard_json(string $json): array {
	return DatasetApi::importDashboardJson($json);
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
function intropage_merge_timeline_overlays(array $availability, array $thold_events = array(), array $stream_rows = array()): array {
	return DatasetApi::mergeTimelineOverlays($availability, $thold_events, $stream_rows);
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
function intropage_dataset_provider_registry(string $provider_id = '', ?callable $handler = null, int $ttl = 60): array {
	return DatasetApi::providerRegistry($provider_id, $handler, $ttl);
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
function intropage_register_dataset_provider(string $provider_id, callable $handler, int $ttl = 60): void {
	DatasetApi::registerProvider($provider_id, $handler, $ttl);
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
function intropage_query_dataset_provider(string $provider_id, int $user_id, array $scope = array(), array $transforms = array(), ?int $now = null): array {
	return DatasetApi::queryProvider($provider_id, $user_id, $scope, $transforms, $now);
}
