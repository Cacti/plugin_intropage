<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * The Data Source Ticker panel. The last test writes
 * tests/fixtures/Ui/pulse-ticker.html from the real panel function for the
 * browser tests; set UPDATE_PULSE_FIXTURE=1 to rewrite it.
 */

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../panellib/pulse.php';

/**
 * Builds a DSStats row as pulse_ticker_rows() returns it.
 *
 * @param int        $id       The local data id.
 * @param string     $name     The data source title.
 * @param string     $rrd      The data source name.
 * @param float      $current  The latest value.
 * @param float|null $baseline The daily average.
 *
 * @return array<string, mixed>
 */
function pulse_test_row(int $id, string $name, string $rrd, float $current, ?float $baseline): array {
	return ['local_data_id' => $id, 'name_cache' => $name, 'rrd_name' => $rrd, 'current' => $current, 'baseline' => $baseline];
}

/**
 * Scripts the ticker queries. $rows maps a SQL or parameter marker to the
 * DSStats rows returned for it; every data source is drawn by graph id
 * 1000 + its local data id.
 *
 * @param callable $rows Returns the rows for (sql, params).
 *
 * @return void
 */
function pulse_test_queries(callable $rows): void {
	$GLOBALS['__test_ticker_queries'] = [];
	$GLOBALS['__test_query']          = function ($kind, $sql, $params) use ($rows) {
		if (strpos($sql, 'FROM data_source_stats_hourly_last') !== false) {
			$GLOBALS['__test_ticker_queries'][] = [$sql, $params];

			return $rows($sql, $params);
		}

		// A data source the user may not see is drawn by no graph here, so
		// the tests do not depend on how is_graph_allowed() is stubbed.
		if (strpos($sql, 'FROM graph_templates_item') !== false) {
			return in_array(1000 + $params[0], $GLOBALS['__test_ticker_graphs'], true) ? [['local_graph_id' => 1000 + $params[0]]] : [];
		}

		if (strpos($sql, 'FROM user_auth_realm') !== false) {
			return $GLOBALS['__test_console'] ?? [];
		}

		return $kind === 'assoc' || $kind === 'row' ? [] : '';
	};
}

/**
 * Runs the panel and returns the HTML and alarm it saved.
 *
 * @param int $user_id The panel user.
 *
 * @return array{string, string}
 */
function pulse_test_render(int $user_id = 5): array {
	$GLOBALS['__test_db_calls'] = [];

	pulse_ticker(['id' => 1, 'data' => '', 'alarm' => 'grey', 'height' => 'normal'], $user_id);

	foreach (array_reverse($GLOBALS['__test_db_calls']) as $call) {
		if (strpos($call['sql'], 'SET data = ?') !== false) {
			return [$call['params'][0], $call['params'][1]];
		}
	}

	return ['', ''];
}

beforeEach(function () {
	$GLOBALS['__test_db_calls']       = [];
	$GLOBALS['__test_config']         = ['dsstats_enable' => 'on'];
	$GLOBALS['__test_simple_perms']   = true;
	$GLOBALS['__test_ticker_graphs']  = [];
	$GLOBALS['__test_graph_checks']   = [];
	$_SESSION['sess_user_id']         = 1;
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__test_console'], $GLOBALS['__test_allowed_devices'], $GLOBALS['__test_graph_allowed']);
});

it('registers a full-width user panel that refreshes no faster than once a minute', function () {
	$panel = register_pulse()['pulse_ticker'];

	expect($panel['width'])->toBe('full-panel')
		->and($panel['level'])->toBe(PANEL_USER)
		->and($panel['refresh'])->toBeGreaterThanOrEqual(60)
		->and($panel['height_fixed'])->toBeTrue()
		->and($panel['update_func'])->toBe('pulse_ticker');
});

it('parses the pinned data sources and drops malformed and repeated entries', function () {
	expect(pulse_ticker_pins(" 12:traffic_in, 15\n12:traffic_in 0 x7 7:bad-name 8:" . str_repeat('a', 20) . ' 9:cpu'))->toBe([
		['local_data_id' => 12, 'rrd_name' => 'traffic_in', 'lower_is_better' => false],
		['local_data_id' => 15, 'rrd_name' => '', 'lower_is_better' => false],
		['local_data_id' => 9, 'rrd_name' => 'cpu', 'lower_is_better' => false],
	])->and(pulse_ticker_pins(''))->toBe([])
		->and(pulse_ticker_pins(implode(',', range(1, 20))))->toHaveCount(INTROPAGE_PULSE_TICKER_MAX);
});

it('reads a tilde after a pin as lower is better, and nothing else as a flag', function () {
	expect(pulse_ticker_pins('20:ping~, 21~ 22:cpu 23:cpu~~ 24~:x ~25 20:ping'))->toBe([
		['local_data_id' => 20, 'rrd_name' => 'ping', 'lower_is_better' => true],
		['local_data_id' => 21, 'rrd_name' => '', 'lower_is_better' => true],
		['local_data_id' => 22, 'rrd_name' => 'cpu', 'lower_is_better' => false],
	]);
});

it('tells good news from bad news by the direction and by which values are better', function (string $direction, bool $lower, string $tone) {
	expect(pulse_tone($direction, $lower))->toBe($tone);
})->with([
	'rise, higher is better'  => ['up', false, 'good'],
	'fall, higher is better'  => ['down', false, 'bad'],
	'rise, lower is better'   => ['up', true, 'bad'],
	'fall, lower is better'   => ['down', true, 'good'],
	'flat, higher is better'  => ['flat', false, ''],
	'flat, lower is better'   => ['flat', true, ''],
	'unknown, lower is better' => ['none', true, ''],
	'unknown, higher is better' => ['none', false, ''],
]);

it('tints an item by good or bad news while the arrow keeps the real direction', function () {
	$higher = pulse_ticker_item('core-sw', 'traffic_in', 75.0, 100.0);
	$lower  = pulse_ticker_item('core-sw', 'polling_time', 75.0, 100.0, true);
	$rise   = pulse_ticker_item('core-sw', 'polling_time', 125.0, 100.0, true);
	$flat   = pulse_ticker_item('core-sw', 'polling_time', 100.0, 100.0, true);

	expect($higher)->toContain('pulseTick--down pulseTick--bad')
		->and($lower)->toContain('pulseTick--down pulseTick--good')
		->and($lower)->toContain('▼')
		->and($rise)->toContain('pulseTick--up pulseTick--bad')
		->and($rise)->toContain('▲')
		->and($flat)->toContain('pulseTick--flat"')
		->and($flat)->not->toContain('pulseTick--good')
		->and($flat)->not->toContain('pulseTick--bad');
});

it('carries the lower is better mark of a pin to its ticker items', function () {
	$GLOBALS['__test_config']['intropage_pulse_ticker_items'] = '3:ping~, 4';
	$GLOBALS['__test_ticker_graphs']                          = [1003, 1004];

	pulse_test_queries(fn ($sql, $params) => [
		3 => [pulse_test_row(3, 'edge', 'ping', 5.0, 8.0)],
		4 => [pulse_test_row(4, 'core', 'traffic_in', 5.0, 8.0)],
	][$params[0]] ?? []);

	expect(array_column(pulse_ticker_items(5), 'lower_is_better', 'local_data_id'))->toBe([3 => true, 4 => false]);

	$GLOBALS['__test_config']['intropage_pulse_ticker_items'] = '';
	pulse_test_queries(fn () => [pulse_test_row(9, 'edge', 'ping', 5.0, 8.0)]);
	$GLOBALS['__test_ticker_graphs'] = [1009];

	expect(array_unique(array_column(pulse_ticker_items(5), 'lower_is_better')))->toBe([false]);
});

it('renders a fallen lower is better pin as good news and the same pin without the mark as bad', function () {
	$GLOBALS['__test_ticker_graphs'] = [1003];

	foreach (['3:polling_time~' => 'pulseTick--down pulseTick--good', '3:polling_time' => 'pulseTick--down pulseTick--bad'] as $pin => $classes) {
		$GLOBALS['__test_config']['intropage_pulse_ticker_items'] = $pin;
		pulse_test_queries(fn () => [pulse_test_row(3, 'edge', 'polling_time', 4.0, 6.0)]);

		[$html] = pulse_test_render();

		expect($html)->toContain($classes);
	}
});

it('describes the change against the daily average with an arrow and a sign', function (float $current, ?float $baseline, array $delta) {
	expect(pulse_delta($current, $baseline))->toBe($delta);
})->with([
	'rising'      => [110.0, 100.0, ['text' => '▲ +10.0%', 'direction' => 'up']],
	'falling'     => [75.0, 100.0, ['text' => '▼ −25.0%', 'direction' => 'down']],
	'flat'        => [100.01, 100.0, ['text' => '±0.0%', 'direction' => 'flat']],
	'no baseline' => [5.0, null, ['text' => '—', 'direction' => 'none']],
	'zero'        => [5.0, 0.0, ['text' => '—', 'direction' => 'none']],
	'negative'    => [-5.0, -10.0, ['text' => '▲ +50.0%', 'direction' => 'up']],
]);

it('caps the change of a data source whose daily average is near zero', function () {
	expect(pulse_delta(5.0, 0.000001))->toBe(['text' => '▲ >999%', 'direction' => 'up'])
		->and(pulse_delta(-5.0, 0.000001))->toBe(['text' => '▼ >999%', 'direction' => 'down']);
});

it('keeps the decimals of a number in the user locale', function () {
	$GLOBALS['cacti_locale']  = 'de';
	$GLOBALS['cacti_country'] = 'de';

	try {
		expect(pulse_number(1234.5, 2))->toBe('1.234,50')
			->and(pulse_number(10.0, 1))->toBe('10,0')
			->and(pulse_delta(110.0, 100.0)['text'])->toBe('▲ +10,0%');
	} finally {
		unset($GLOBALS['cacti_locale'], $GLOBALS['cacti_country']);
	}
})->skip(!extension_loaded('intl'), 'needs the intl extension');

it('keeps the decimals for a locale intl does not know', function () {
	$GLOBALS['cacti_locale']  = 'a b';
	$GLOBALS['cacti_country'] = '';

	try {
		// Newer PHP releases reject the locale and use number_format(); PHP
		// 8.2 formats with the root locale, without grouping.
		expect(pulse_number(1234.5, 2))->toBeIn(['1,234.50', '1234.50']);
	} finally {
		unset($GLOBALS['cacti_locale'], $GLOBALS['cacti_country']);
	}
})->skip(!extension_loaded('intl'), 'needs the intl extension');

it('formats small values with decimals and large ones with SI prefixes', function () {
	expect(pulse_format_value(12.345))->toBe('12.35')
		->and(pulse_format_value(-999.0))->toBe('-999.00')
		->and(pulse_format_value(2500000.0))->toBe('2.5 M');
});

it('escapes every text of an item when it builds it', function () {
	$html = pulse_ticker_item('<img src=x onerror=alert(1)> "edge"', '<b>in</b>', 1.0, 2.0);

	expect($html)->not->toContain('<img')
		->and($html)->not->toContain('<b>')
		->and($html)->toContain('&lt;img src=x onerror=alert(1)&gt; &quot;edge&quot;')
		->and($html)->toContain('&lt;b&gt;in&lt;/b&gt;')
		->and($html)->toContain('pulseTick--down');
});

it('checks the graphs of a data source as the panel user, not the session user', function () {
	pulse_test_queries(fn () => []);
	$GLOBALS['__test_ticker_graphs'] = [1007];
	$_SESSION['sess_user_id']        = 1;

	$allowed = pulse_data_source_allowed(7, 42);

	$GLOBALS['__test_graph_allowed'] = false;

	expect($allowed)->toBeTrue()
		->and(pulse_data_source_allowed(7, 42))->toBeFalse()
		->and($GLOBALS['__test_graph_checks'])->toBe([[1007, 42], [1007, 42]]);
});

it('hides a data source that no graph draws', function () {
	$GLOBALS['__test_query'] = fn ($kind, $sql, $params) => [];

	expect(pulse_data_source_allowed(7, 42))->toBeFalse();
});

it('shows the pinned data sources in order and drops those the user may not see', function () {
	$GLOBALS['__test_config']['intropage_pulse_ticker_items'] = '9:cpu, 3, 4, 9:cpu, 3:traffic_in';
	$GLOBALS['__test_ticker_graphs']                          = [1009, 1003];

	pulse_test_queries(function ($sql, $params) {
		if (($params[1] ?? '') === 'traffic_in') {
			return [pulse_test_row(3, 'edge', 'traffic_in', 5.0, 4.0)];
		}

		return [
			9 => [pulse_test_row(9, 'core-sw', 'cpu', 40.0, 30.0)],
			3 => [pulse_test_row(3, 'edge', 'traffic_in', 5.0, 4.0), pulse_test_row(3, 'edge', 'traffic_out', 6.0, 8.0)],
			4 => [pulse_test_row(4, 'hidden', 'ping', 3.0, 3.0)],
		][$params[0]] ?? [];
	});

	$items = pulse_ticker_items(5);

	expect(array_map(fn ($row) => $row['local_data_id'] . ':' . $row['rrd_name'], $items))->toBe(['9:cpu', '3:traffic_in', '3:traffic_out'])
		->and($GLOBALS['__test_ticker_queries'][0][1])->toBe([9, 'cpu'])
		->and($GLOBALS['__test_ticker_queries'][1][1])->toBe([3]);
});

it('falls back to the busiest traffic, CPU and ping data sources, a few of each', function () {
	$GLOBALS['__test_ticker_graphs']  = range(1000, 1100);

	pulse_test_queries(function ($sql, $params) {
		$base = ['traffic_in' => 10, 'f6e7d21c19434666bbdac00ccef9932f' => 30, 'ping' => 50][$params[1] ?? $params[0]] ?? 0;

		return array_map(fn ($i) => pulse_test_row($base + $i, "device $i", 'x', 100.0 - $i, 50.0), range(1, 6));
	});

	$items = pulse_ticker_items(5);

	expect(array_column($items, 'local_data_id'))->toBe([11, 12, 13, 14, 31, 32, 33, 34, 51, 52, 53, 54])
		->and($GLOBALS['__test_ticker_queries'][0][1])->toBe(['6632e1e0b58a565c135d7ff90440c335', 'traffic_in', 'traffic_out'])
		->and($GLOBALS['__test_ticker_queries'][0][0])->toContain('ORDER BY current DESC');
});

it('reads further rows when the user may not see the busiest data sources', function () {
	$GLOBALS['__test_ticker_graphs']  = [1200, 1201, 1202, 1203];

	pulse_test_queries(function ($sql, $params) {
		if (($params[0] ?? '') !== '6632e1e0b58a565c135d7ff90440c335') {
			return [];
		}

		preg_match('/LIMIT (\d+), (\d+)/', $sql, $limit);

		return array_map(fn ($i) => pulse_test_row(100 + $limit[1] + $i, "device $i", 'traffic_in', 100.0 - $i, 50.0), range(0, $limit[2] - 1));
	});

	$items   = pulse_ticker_items(5);
	$traffic = array_values(array_filter($GLOBALS['__test_ticker_queries'], fn ($query) => $query[1][0] === '6632e1e0b58a565c135d7ff90440c335'));

	expect(array_column($items, 'local_data_id'))->toBe([200, 201, 202, 203])
		->and($traffic)->toHaveCount(9)
		->and($traffic[0][0])->toContain('ORDER BY current DESC, last.local_data_id, last.rrd_name')
		->and($traffic[0][0])->toContain('LIMIT 0, 12')
		->and($traffic[8][0])->toContain('LIMIT 96, 12');
});

it('stops reading a signal at the scan limit', function () {
	pulse_test_queries(function ($sql, $params) {
		preg_match('/LIMIT (\d+), (\d+)/', $sql, $limit);

		return array_map(fn ($i) => pulse_test_row(1000 + $limit[1] + $i, "device $i", 'ping', 1.0, 1.0), range(0, $limit[2] - 1));
	});

	expect(pulse_ticker_items(5))->toBe([])
		->and($GLOBALS['__test_ticker_queries'])->toHaveCount(3 * INTROPAGE_PULSE_TICKER_SCAN / INTROPAGE_PULSE_TICKER_MAX);
});

it('limits the data sources to the devices the user may see', function () {
	$GLOBALS['__test_simple_perms']    = false;
	$GLOBALS['__test_allowed_devices'] = [['id' => 4], ['id' => 6]];

	pulse_test_queries(fn () => []);
	pulse_ticker_items(5);

	expect($GLOBALS['__test_ticker_queries'][0][0])->toContain('AND dl.host_id IN (4,6)');
});

it('shows nothing to a user who may see no device', function () {
	$GLOBALS['__test_simple_perms']    = false;
	$GLOBALS['__test_allowed_devices'] = [];

	pulse_test_queries(fn () => [pulse_test_row(1, 'a', 'b', 1.0, 1.0)]);

	expect(pulse_ticker_items(5))->toBe([])
		->and($GLOBALS['__test_ticker_queries'])->toBe([]);
});

it('asks for DSStats when it is disabled', function () {
	$GLOBALS['__test_config']['dsstats_enable'] = '';

	pulse_test_queries(fn () => []);
	$GLOBALS['__test_console'] = [['realm_id' => 8]];
	[$admin, $alarm]           = pulse_test_render();

	unset($GLOBALS['__test_console']);
	[$user] = pulse_test_render();

	expect($alarm)->toBe('grey')
		->and($admin)->toContain('settings.php?tab=data')
		->and($user)->toContain('Ask admin to enable DS stats')
		->and($user)->not->toContain('settings.php');
});

it('says when there is nothing to show', function () {
	pulse_test_queries(fn () => []);

	[$html, $alarm] = pulse_test_render();

	expect($alarm)->toBe('grey')
		->and($html)->toContain('pulseEmpty');
});

it('keeps the ticker browser fixture in step with the panel output', function () {
	$GLOBALS['__test_config']['intropage_pulse_ticker_items'] = '1, 2, 3, 4, 5, 6:polling_time~';
	$GLOBALS['__test_ticker_graphs']                          = range(1000, 1010);

	pulse_test_queries(fn ($sql, $params) => [
		1 => [pulse_test_row(1, 'core-router-01 - Traffic', 'traffic_in', 1250000000.0, 1000000000.0)],
		2 => [pulse_test_row(2, 'core-router-01 - Traffic', 'traffic_out', 820000000.0, 1000000000.0)],
		3 => [pulse_test_row(3, 'edge-switch-02 - CPU Utilization', 'cpu', 42.0, 42.0)],
		4 => [pulse_test_row(4, 'branch-firewall-03 - Ping Latency', 'ping', 12.4, null)],
		5 => [pulse_test_row(5, 'distribution-switch-with-a-long-description-04 - Traffic', 'traffic_in', 640.0, 500.0)],
		6 => [pulse_test_row(6, 'core-router-01 - Polling Time', 'polling_time', 3.2, 4.0)],
	][$params[0]] ?? []);

	[$ticker, $alarm] = pulse_test_render();

	pulse_test_queries(fn () => []);
	[$empty] = pulse_test_render();

	$items = '';

	foreach ([['Data Source Ticker', $ticker, $alarm], ['Data Source Ticker (empty)', $empty, 'grey']] as [$name, $data, $color]) {
		$items .= "\t\t\t" . '<li class="' . intropage_panel_grid_class('full-panel', 'normal') . ' grid_item"><div class="panel_wrapper"><header class="ccCardHeader color_' . $color . '"><h2 class="ccTitle">'
			. html_escape($name) . '</h2></header><div class="panel_data ccCardBody">' . $data . "</div></div></li>\n";
	}

	$html = "<!DOCTYPE html>\n<html lang=\"en\">\n<head><meta charset=\"utf-8\"><title>Data Source Ticker fixture</title></head>\n<body>\n"
		. "\t<main style=\"padding:20px;max-width:1080px;margin:auto\">\n"
		. "\t\t<ul id=\"panel_container\" class=\"" . intropage_panel_container_class('dense', false) . "\">\n" . $items . "\t\t</ul>\n"
		. "\t</main>\n</body>\n</html>\n";

	$file = __DIR__ . '/../fixtures/Ui/pulse-ticker.html';

	if (getenv('UPDATE_PULSE_FIXTURE') === '1') {
		file_put_contents($file, $html);
	}

	expect($alarm)->toBe('green')
		->and(file_exists($file))->toBeTrue('generate it with UPDATE_PULSE_FIXTURE=1')
		->and(file_get_contents($file))->toBe($html);
});
