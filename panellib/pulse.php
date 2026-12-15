<?php
/* vim: ts=4
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group, Inc.                           |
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
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

/*
 * Overview panels for a compact, dense dashboard. The ticker is a full-width
 * strip of data sources, each with its latest value and its change against
 * the daily average. Values come from the DSStats tables the poller already
 * fills, never from the RRD files, and every data source is checked against
 * the panel user's device and graph permissions.
 */

// Most data sources the ticker shows, pinned or chosen.
const INTROPAGE_PULSE_TICKER_MAX = 12;

// Data sources the fallback picks from each signal when none are pinned.
const INTROPAGE_PULSE_TICKER_PER_SIGNAL = 4;

// Most DSStats rows read for one pin or signal while looking for data sources
// the user may see, so a user denied the busiest ones still gets the next.
const INTROPAGE_PULSE_TICKER_SCAN = 120;

/**
 * Registers the 'pulse' panel category.
 *
 * @return array The panel definitions provided by this file.
 */
function register_pulse(): array {
	global $registry;

	$registry['pulse'] = [
		'name'        => __('Overview Panels', 'intropage'),
		'description' => __('Compact overview panels for a dense dashboard.', 'intropage')
	];

	return [
		'pulse_ticker' => [
			'name'         => __('Data Source Ticker', 'intropage'),
			'description'  => __('A strip of data sources with their latest value and the change against their daily average, read from DSStats.', 'intropage'),
			'class'        => 'pulse',
			'level'        => PANEL_USER,
			'priority'     => 99,
			'alarm'        => 'grey',
			'requires'     => false,
			'refresh'      => 300,
			'trefresh'     => false,
			'force'        => true,
			'width'        => 'full-panel',
			'height'       => 'normal',
			'height_fixed' => true,
			'update_func'  => 'pulse_ticker',
			'details_func' => false,
			'trends_func'  => false
		]
	];
}

/**
 * Parses the pinned data sources setting: local data ids, each optionally
 * followed by a colon and one data source name and by a tilde, separated by
 * commas or white space. The tilde marks a data source whose lower values are
 * better, such as polling time or latency. Malformed entries and duplicates
 * are dropped; of a repeated data source the first entry counts.
 *
 * @param string $setting The raw setting value.
 *
 * @return array<int, array{local_data_id: int, rrd_name: string, lower_is_better: bool}> At most
 *         INTROPAGE_PULSE_TICKER_MAX entries; an empty rrd_name stands for every
 *         data source name.
 */
function pulse_ticker_pins(string $setting): array {
	$pins = [];

	foreach (preg_split('/[\s,]+/', trim($setting), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $entry) {
		if (preg_match('/\A([1-9][0-9]{0,9})(?::([A-Za-z0-9_]{1,19}))?(~)?\z/', $entry, $match) !== 1) {
			continue;
		}

		$key = $match[1] . ':' . ($match[2] ?? '');

		if (!isset($pins[$key])) {
			$pins[$key] = [
				'local_data_id'   => (int) $match[1],
				'rrd_name'        => $match[2] ?? '',
				'lower_is_better' => ($match[3] ?? '') === '~'
			];
		}
	}

	return array_slice(array_values($pins), 0, INTROPAGE_PULSE_TICKER_MAX);
}

/**
 * Tells whether the user may see at least one graph that draws a data source.
 * A data source no graph uses is not shown, since the user could not open it
 * anywhere else either.
 *
 * @param int $local_data_id The data source.
 * @param int $user_id       The panel user.
 *
 * @return bool
 */
function pulse_data_source_allowed(int $local_data_id, int $user_id): bool {
	$graphs = db_fetch_assoc_prepared('SELECT DISTINCT gti.local_graph_id
		FROM graph_templates_item AS gti
		INNER JOIN data_template_rrd AS dtr
		ON gti.task_item_id = dtr.id
		WHERE dtr.local_data_id = ?
		AND gti.local_graph_id > 0',
		[$local_data_id]) ?: [];

	foreach ($graphs as $graph) {
		if (is_graph_allowed((int) $graph['local_graph_id'], $user_id)) {
			return true;
		}
	}

	return false;
}

/**
 * Reads the DSStats rows of the ticker candidates within the user's device
 * scope.
 *
 * @param string            $where  Extra SQL conditions, starting with AND.
 * @param array<int, mixed> $params Parameters of $where.
 * @param string            $cond   The device scope condition.
 * @param int               $limit  Most rows to return.
 * @param int               $offset Rows to skip.
 *
 * @return array<int, array<string, mixed>>
 */
function pulse_ticker_rows(string $where, array $params, string $cond, int $limit, int $offset = 0): array {
	return db_fetch_assoc_prepared("SELECT dtd.local_data_id, dtd.name_cache, last.rrd_name,
		COALESCE(last.calculated, last.value) AS current, daily.average AS baseline
		FROM data_source_stats_hourly_last AS last
		INNER JOIN data_template_data AS dtd
		ON dtd.local_data_id = last.local_data_id
		INNER JOIN data_local AS dl
		ON dl.id = last.local_data_id
		INNER JOIN host AS h
		ON h.id = dl.host_id
		LEFT JOIN data_source_stats_daily AS daily
		ON daily.local_data_id = last.local_data_id
		AND daily.rrd_name = last.rrd_name
		WHERE h.disabled != 'on'
		AND COALESCE(last.calculated, last.value) IS NOT NULL
		$cond
		$where
		LIMIT " . $offset . ', ' . $limit,
		$params) ?: [];
}

/**
 * Selects the ticker items the user may see: the pinned data sources in their
 * pinned order, or, when none are pinned, the busiest interface traffic, CPU
 * and ping latency data sources.
 *
 * @param int $user_id The panel user.
 *
 * @return array<int, array<string, mixed>> Rows with local_data_id,
 *                                          name_cache, rrd_name, current,
 *                                          baseline and lower_is_better.
 */
function pulse_ticker_items(int $user_id): array {
	['simple' => $simple, 'allowed' => $allowed, 'cond' => $cond] = intropage_device_filter($user_id, 'AND dl.host_id');

	if (!$simple && $allowed === false) {
		return [];
	}

	$pins   = pulse_ticker_pins((string) read_config_option('intropage_pulse_ticker_items'));
	$groups = [];

	if (cacti_sizeof($pins)) {
		// Pinned data sources keep their order and share the whole strip.
		foreach ($pins as $pin) {
			$where  = 'AND last.local_data_id = ?';
			$params = [$pin['local_data_id']];

			if ($pin['rrd_name'] !== '') {
				$where .= ' AND last.rrd_name = ?';
				$params[] = $pin['rrd_name'];
			}

			$groups[] = [$where . ' ORDER BY last.rrd_name', $params, INTROPAGE_PULSE_TICKER_MAX, $pin['lower_is_better']];
		}
	} else {
		// Interface traffic and host CPU are the stock data templates the
		// busiest panels read; ping latency is the stock ping data source name.
		$signals = [
			['AND dtd.data_template_id IN (SELECT id FROM data_template WHERE hash = ?) AND last.rrd_name IN (?, ?)', ['6632e1e0b58a565c135d7ff90440c335', 'traffic_in', 'traffic_out']],
			['AND dtd.data_template_id IN (SELECT id FROM data_template WHERE hash = ?)', ['f6e7d21c19434666bbdac00ccef9932f']],
			['AND last.rrd_name = ?', ['ping']],
		];

		foreach ($signals as [$where, $params]) {
			// The id and name break ties, so the pages below neither repeat nor
			// skip rows of equal value.
			$groups[] = [$where . ' ORDER BY current DESC, last.local_data_id, last.rrd_name', $params, INTROPAGE_PULSE_TICKER_PER_SIGNAL, false];
		}
	}

	$items    = [];
	$seen     = [];
	$visible  = [];

	foreach ($groups as [$where, $params, $quota, $lower_is_better]) {
		$taken  = 0;
		$offset = 0;

		// The graph permission is checked per row, so read further pages until
		// the quota is met, the rows run out or the scan limit is reached.
		do {
			$rows    = pulse_ticker_rows($where, $params, $cond, INTROPAGE_PULSE_TICKER_MAX, $offset);
			$offset += INTROPAGE_PULSE_TICKER_MAX;

			foreach ($rows as $row) {
				$id  = (int) $row['local_data_id'];
				$key = $id . ':' . $row['rrd_name'];

				if ($taken >= $quota || cacti_count($items) >= INTROPAGE_PULSE_TICKER_MAX) {
					break 2;
				}

				if (isset($seen[$key])) {
					continue;
				}

				if (!isset($visible[$id])) {
					$visible[$id] = pulse_data_source_allowed($id, $user_id);
				}

				if ($visible[$id]) {
					$seen[$key] = true;
					$items[]    = $row + ['lower_is_better' => $lower_is_better];
					$taken++;
				}
			}
		} while (cacti_count($rows) == INTROPAGE_PULSE_TICKER_MAX && $offset < INTROPAGE_PULSE_TICKER_SCAN
			&& $taken < $quota && cacti_count($items) < INTROPAGE_PULSE_TICKER_MAX);
	}

	return $items;
}

/**
 * Describes the change of a value against its baseline as a signed percentage
 * with an arrow, so the direction does not depend on colour.
 *
 * @param float      $current  The latest value.
 * @param float|null $baseline The daily average, or null when there is none.
 *
 * @return array{text: string, direction: string} direction is up, down,
 *                                                flat or none.
 */
function pulse_delta(float $current, ?float $baseline): array {
	if ($baseline === null || $baseline == 0) {
		return ['text' => '—', 'direction' => 'none'];
	}

	$change = round(($current - $baseline) / abs($baseline) * 100, 1);

	if ($change == 0) {
		return ['text' => '±' . pulse_number(0, 1) . '%', 'direction' => 'flat'];
	}

	// A baseline near zero gives huge percentages; cap the text so the item
	// keeps its width.
	$amount = abs($change) > 999.9 ? '>' . pulse_number(999, 0) : (($change > 0 ? '+' : '−') . pulse_number(abs($change), 1));

	return $change > 0
		? ['text' => '▲ ' . $amount . '%', 'direction' => 'up']
		: ['text' => '▼ ' . $amount . '%', 'direction' => 'down'];
}

/**
 * Decides whether a change is good or bad news. A rise is good and a fall bad
 * unless lower values are better, which swaps them. A flat or unknown change
 * is neither.
 *
 * @param string $direction       The direction of pulse_delta(): up, down, flat or none.
 * @param bool   $lower_is_better Whether a lower value is the better one.
 *
 * @return string good, bad or an empty string.
 */
function pulse_tone(string $direction, bool $lower_is_better): string {
	if ($direction !== 'up' && $direction !== 'down') {
		return '';
	}

	return ($direction === 'down') === $lower_is_better ? 'good' : 'bad';
}

/**
 * Formats a number with a fixed count of decimals in the user's locale.
 * number_format_i18n() drops trailing zeros with intl and adds K/M suffixes
 * without it, so the ticker formats its own numbers.
 *
 * @param float $value    The number.
 * @param int   $decimals Decimals to show.
 *
 * @return string
 */
function pulse_number(float $value, int $decimals): string {
	global $cacti_locale, $cacti_country;

	if (class_exists('NumberFormatter') && !empty($cacti_locale)) {
		try {
			$fmt = new NumberFormatter($cacti_locale . '_' . strtoupper((string) $cacti_country), NumberFormatter::DECIMAL);
			// An unknown locale must not stop the panel; use plain formatting.
			// Whether an unknown locale throws depends on the PHP and ICU
			// release (PHP 8.2 and 8.3 fall back to the root locale), so the
			// coverage of this branch depends on the CI runtime.
			// @codeCoverageIgnoreStart
		} catch (Throwable $e) {
			return number_format($value, $decimals);
		}
		// @codeCoverageIgnoreEnd

		$fmt->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $decimals);
		$fmt->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $decimals);

		return (string) $fmt->format($value);
	}

	return number_format($value, $decimals);
}

/**
 * Formats a ticker value: two decimals below a thousand, SI prefixes above.
 *
 * @param float $value The value.
 *
 * @return string
 */
function pulse_format_value(float $value): string {
	if (abs($value) < 1000) {
		return pulse_number($value, 2);
	}

	return (string) human_readable($value, true, 2);
}

/**
 * Builds one ticker item. Every text is escaped here, because the panel body
 * is stored and printed as HTML.
 *
 * @param string     $name            The data source title.
 * @param string     $rrd_name        The data source name within it.
 * @param float      $current         The latest value.
 * @param float|null $baseline        The daily average, or null.
 * @param bool       $lower_is_better Whether a lower value is the better one.
 *
 * @return string
 */
function pulse_ticker_item(string $name, string $rrd_name, float $current, ?float $baseline, bool $lower_is_better = false): string {
	$delta = pulse_delta($current, $baseline);
	$label = $name . ' - ' . $rrd_name;
	$tone  = pulse_tone($delta['direction'], $lower_is_better);

	return '<li class="pulseTick pulseTick--' . $delta['direction'] . ($tone !== '' ? ' pulseTick--' . $tone : '') . '" title="' . html_escape($label) . '">'
		. '<span class="pulseTickName">' . html_escape($name) . ' <span class="pulseTickDs">' . html_escape($rrd_name) . '</span></span>'
		. '<span class="pulseTickValue">' . html_escape(pulse_format_value($current)) . '</span>'
		. '<span class="pulseTickDelta">' . html_escape($delta['text']) . '</span>'
		. '</li>';
}

/**
 * Update function of the 'pulse_ticker' panel.
 *
 * @param array $panel   The panel row.
 * @param int   $user_id The panel user.
 *
 * @return void
 */
function pulse_ticker($panel, $user_id): void {
	global $config;

	$user_id        = (int) $user_id;
	$panel['alarm'] = 'grey';

	if (read_config_option('dsstats_enable') != 'on') {
		$panel['data'] = '<div class="pulseEmpty">' . __esc('Panel needs DS stats enabled.', 'intropage') . ' ';

		if (get_console_access($user_id)) {
			$panel['data'] .= '<a class="pic" href="' . html_escape($config['url_path'] . 'settings.php?tab=data') . '">' . __esc('Please enable and configure DS stats', 'intropage') . '</a>';
		} else {
			$panel['data'] .= __esc('Ask admin to enable DS stats', 'intropage');
		}

		$panel['data'] .= '</div>';

		save_panel_result($panel, $user_id);

		return;
	}

	$items = pulse_ticker_items($user_id);

	if (!cacti_sizeof($items)) {
		$panel['data'] = '<div class="pulseEmpty">' . __esc('No data sources to show. Pin data sources in the Intropage settings, or wait for DSStats to collect data for the devices you may see.', 'intropage') . '</div>';

		save_panel_result($panel, $user_id);

		return;
	}

	$panel['alarm'] = 'green';
	$panel['data']  = '<ul class="pulseTicker" aria-label="' . __esc('Data source ticker', 'intropage') . '">';

	foreach ($items as $item) {
		$panel['data'] .= pulse_ticker_item(
			(string) $item['name_cache'],
			(string) $item['rrd_name'],
			(float) $item['current'],
			is_numeric($item['baseline']) ? (float) $item['baseline'] : null,
			!empty($item['lower_is_better'])
		);
	}

	$panel['data'] .= '</ul>';

	save_panel_result($panel, $user_id);
}
