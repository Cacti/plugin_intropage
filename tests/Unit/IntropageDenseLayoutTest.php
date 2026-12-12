<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2026 The Cacti Group                                 |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
*/

/*
 * Full-width panels and the per-dashboard dense layout. The last test writes
 * tests/fixtures/Ui/dense-layout.html from the real class helpers for the
 * browser tests; set UPDATE_LAYOUT_FIXTURE=1 to rewrite it.
 */

require_once __DIR__ . '/../../includes/functions.php';

beforeEach(function () {
	$GLOBALS['__test_db_calls']      = [];
	$GLOBALS['__test_user_settings'] = [];
	$GLOBALS['__test_user_setting']  = [];
});

afterEach(function () {
	unset($GLOBALS['__test_query'], $GLOBALS['__test_request']);
});

/**
 * Returns the settings_user deletes the test has issued.
 *
 * @return array<int, array<string, mixed>>
 */
function layout_test_deletes(): array {
	return array_values(array_filter($GLOBALS['__test_db_calls'], fn ($call) => strpos($call['sql'], 'DELETE FROM settings_user') !== false));
}

it('maps panel widths and heights to grid span classes', function (string $width, string $height, string $class) {
	expect(intropage_panel_grid_class($width, $height))->toBe($class);
})->with([
	'quarter'             => ['quarter-panel', 'normal', 'panel_1_1'],
	'quarter, double'     => ['quarter-panel', 'double', 'panel_2_1'],
	'quarter, triple'     => ['quarter-panel', 'triple', 'panel_3_1'],
	'half'                => ['half-panel', 'normal', 'panel_1_2'],
	'half, triple'        => ['half-panel', 'triple', 'panel_3_2'],
	'full'                => ['full-panel', 'normal', 'panel_1_full'],
	'full, double'        => ['full-panel', 'double', 'panel_2_full'],
	'full, triple'        => ['full-panel', 'triple', 'panel_3_full'],
	'unknown height'      => ['full-panel', 'tall', 'panel_1_full'],
]);

it('renders a panel the same whatever its width or the dashboard layout', function () {
	// Width and layout only size the grid cell. They never reach the panel's
	// update function, so the render cache key must not vary with them.
	$panel = ['id' => 7, 'height' => 'double', 'vars' => ['site' => [2]]];

	$plain = intropage_render_cache_key($panel);

	foreach (['quarter-panel', 'half-panel', 'full-panel'] as $width) {
		foreach (['standard', 'dense'] as $layout) {
			expect(intropage_render_cache_key($panel + ['width' => $width, 'layout' => $layout]))->toBe($plain);
		}
	}
});

it('sizes a full-width panel by the height of its placement', function () {
	// a full-width panel keeps spanning the row as heightmore/heightless change its rows
	$classes = array_map(fn ($height) => intropage_panel_grid_class('full-panel', $height), ['normal', 'double', 'triple']);

	expect($classes)->toBe(['panel_1_full', 'panel_2_full', 'panel_3_full']);
});

it('prints the panel shell with the span class of its width and stored height', function () {
	$GLOBALS['__test_query'] = function ($kind, $sql, $params) {
		if ($kind === 'row' && strpos($sql, 'FROM plugin_intropage_panel_data') !== false) {
			return ['panel_id' => 'favourite_graph', 'height' => 'triple'];
		}

		return $kind === 'assoc' || $kind === 'row' ? [] : '';
	};

	ob_start();
	intropage_create_panel(42, 1);
	$html = (string) ob_get_clean();

	// a favourite graph is always a normal quarter panel
	expect($html)->toBe('<li id="panel_42" class="panel_1_1 grid_item"><div class="panel_wrapper"></div></li>');
});

it('builds the panel grid classes of each layout', function (string $layout, bool $wide, string $class) {
	expect(intropage_panel_container_class($layout, $wide))->toBe($class);
})->with([
	'standard'       => ['standard', false, 'container_col_3'],
	'standard, wide' => ['standard', true, 'container_col_4'],
	'dense'          => ['dense', false, 'container_col_4 layout_dense'],
	'dense, wide'    => ['dense', true, 'container_col_6 layout_dense'],
]);

it('reads a dashboard layout from its own user setting, never from the session cache', function () {
	$stored = [7 => ['intropage_layout_3' => 'dense', 'intropage_layout_4' => 'bogus']];

	$GLOBALS['__test_query'] = function ($kind, $sql, $params) use ($stored) {
		return $kind === 'cell' && strpos($sql, 'FROM settings_user') !== false ? ($stored[$params[0]][$params[1]] ?? false) : '';
	};

	expect(intropage_dashboard_layout(3, 7))->toBe('dense')
		->and(intropage_dashboard_layout(4, 7))->toBe('standard')
		->and(intropage_dashboard_layout(5, 7))->toBe('standard');
});

it('stores the dense layout and removes the setting for the standard one', function () {
	intropage_set_dashboard_layout(3, 7, 'dense');

	expect($GLOBALS['__test_user_settings'])->toBe([['intropage_layout_3', 'dense']])
		->and(layout_test_deletes())->toBe([]);

	intropage_set_dashboard_layout(3, 7, 'standard');

	expect(layout_test_deletes())->toHaveCount(1)
		->and(layout_test_deletes()[0]['params'])->toBe([7, 'intropage_layout_3']);
});

/**
 * Scripts the dashboard ownership lookup of the layout action.
 *
 * @param int             $owner The user who owns the dashboards.
 * @param array<int, int> $owned Dashboard ids that user owns.
 *
 * @return void
 */
function layout_test_owned(int $owner, array $owned): void {
	$GLOBALS['__test_query'] = function ($kind, $sql, $params) use ($owner, $owned) {
		if ($kind === 'cell' && strpos($sql, 'FROM plugin_intropage_dashboard') !== false) {
			return $params[0] === $owner && in_array($params[1], $owned, true) ? '1' : '0';
		}

		return $kind === 'assoc' || $kind === 'row' ? [] : '';
	};
}

it('switches the layout of the dashboard named in the Actions entry', function () {
	$_SESSION['sess_user_id'] = 9;

	layout_test_owned(9, [2]);

	$GLOBALS['__test_request'] = ['intropage_action' => 'layout_dense_2'];
	intropage_actions();

	$GLOBALS['__test_request'] = ['intropage_action' => 'layout_standard_2'];
	intropage_actions();

	expect($GLOBALS['__test_user_settings'])->toBe([['intropage_layout_2', 'dense']])
		->and(layout_test_deletes()[0]['params'])->toBe([9, 'intropage_layout_2']);
});

it('still switches the wide display before the layout entry', function () {
	$GLOBALS['__test_request'] = ['intropage_action' => 'displaywide_on'];
	intropage_actions();

	expect($GLOBALS['__test_user_settings'])->toBe([['intropage_display_wide', 'on']]);
});

it('ignores a layout entry without a dashboard id or for a dashboard of another user', function () {
	$_SESSION['sess_user_id'] = 9;

	layout_test_owned(9, [2]);

	foreach (['layout_dense', 'layout_dense_x', 'layout_dense_0', 'layout_dense_3', 'layout_standard_3'] as $action) {
		$GLOBALS['__test_request'] = ['intropage_action' => $action];
		intropage_actions();
	}

	$_SESSION['sess_user_id']  = 10;
	$GLOBALS['__test_request'] = ['intropage_action' => 'layout_dense_2'];
	intropage_actions();

	expect($GLOBALS['__test_user_settings'])->toBe([])
		->and(layout_test_deletes())->toBe([]);
});

it('keeps the dense layout browser fixture in step with the class helpers', function () {
	$panels = [
		['Full width strip', 'full-panel', 'normal', '<p>One row across the dashboard.</p>'],
		['Quarter one', 'quarter-panel', 'normal', '<p>Short.</p>'],
		['Quarter two', 'quarter-panel', 'normal', '<p>Line one.</p><p>Line two.</p><p>Line three.</p>'],
		['Half', 'half-panel', 'normal', '<p>Two columns wide.</p>'],
		['Quarter double', 'quarter-panel', 'double', '<p>Two rows high.</p>'],
		['Full width double', 'full-panel', 'double', '<p>Two rows across the dashboard.</p>'],
		['Full width triple', 'full-panel', 'triple', '<p>Three rows across the dashboard.</p>'],
	];

	$items = '';
	$id    = 1;

	foreach ($panels as [$name, $width, $height, $body]) {
		$items .= "\t\t\t" . '<li id="panel_' . $id++ . '" class="' . intropage_panel_grid_class($width, $height) . ' grid_item"><div class="panel_wrapper">'
			. '<header class="ccCardHeader color_green"><h2 class="ccTitle">' . html_escape($name) . '</h2></header>'
			. '<div class="panel_data ccCardBody">' . $body . "</div></div></li>\n";
	}

	$html = "<!DOCTYPE html>\n<html lang=\"en\">\n<head><meta charset=\"utf-8\"><title>Dense layout fixture</title></head>\n<body>\n"
		. "\t<main style=\"padding:20px;max-width:1080px;margin:auto\">\n"
		. "\t\t<ul id=\"panel_container\" class=\"" . intropage_panel_container_class('dense', false) . "\">\n" . $items . "\t\t</ul>\n"
		. "\t</main>\n</body>\n</html>\n";

	$file = __DIR__ . '/../fixtures/Ui/dense-layout.html';

	if (getenv('UPDATE_LAYOUT_FIXTURE') === '1') {
		file_put_contents($file, $html);
	}

	expect(file_exists($file))->toBeTrue('generate it with UPDATE_LAYOUT_FIXTURE=1')
		->and(file_get_contents($file))->toBe($html);
});
