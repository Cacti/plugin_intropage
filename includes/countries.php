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
 * Country outlines for the Site Map panel. images/countries.svg holds one
 * path per country, keyed by its ISO 3166-1 alpha-2 code, which the browser
 * fetches once and the panel references with <use>. images/countries.json
 * holds each country's name and extents. Both are built from Natural Earth
 * by tools/build_countries.py.
 */

/**
 * Returns the country index of images/countries.json.
 *
 * 'view' is the extent of the country's main territory, which the map shows;
 * 'bbox' covers every part, including distant islands and territories. Both
 * are [west, south, east, north] in degrees.
 *
 * @return array<string, array{name: string, view: array<int, float>, bbox: array<int, float>}>
 */
function intropage_countries(): array {
	static $countries = null;

	if ($countries === null) {
		$json      = @file_get_contents(__DIR__ . '/../images/countries.json');
		$data      = $json !== false ? json_decode($json, true) : null;
		$countries = is_array($data) && is_array($data['countries'] ?? null) ? $data['countries'] : [];
	}

	return $countries;
}

/**
 * Returns a country's name in the user's language when PHP's intl extension
 * knows it, or the English name from the index.
 *
 * @param string $code    The ISO 3166-1 alpha-2 code.
 * @param string $english The English name.
 *
 * @return string The display name.
 */
function intropage_country_name(string $code, string $english): string {
	if (class_exists('Locale')) {
		$locale = defined('CACTI_LOCALE') ? CACTI_LOCALE : 'en';
		$name   = Locale::getDisplayRegion('-' . $code, $locale);

		// intl answers a code it does not know with the code or with its 'ZZ' name
		if (is_string($name) && $name !== '' && $name !== $code && $name !== Locale::getDisplayRegion('-ZZ', $locale)) {
			return $name;
		}
	}

	return $english;
}

/**
 * Returns the choices of the Site Map Area setting: the world, the extent of
 * the sites, or one country, with the countries sorted by name.
 *
 * @return array<string, string> Setting value => label.
 */
function intropage_map_areas(): array {
	$names = [];

	foreach (intropage_countries() as $code => $country) {
		$names[$code] = intropage_country_name($code, $country['name']);
	}

	asort($names, SORT_NATURAL | SORT_FLAG_CASE);

	return ['world' => __('World', 'intropage'), 'sites' => __('Fit to Sites', 'intropage')] + $names;
}
