/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';
const { test, expect } = require('@playwright/test');
const { resolve } = require('node:path');
const { readFileSync, writeFileSync } = require('node:fs');

const root = resolve(__dirname, '../..');
const core = process.env.CACTI_ROOT || resolve(root, '../..');

/* Load the real resize helpers from js/intropage.js without running its
 * jQuery ready block (the only top-level statement in the file), which would
 * call initPage() and the rest of the dashboard bootstrap. */
const intropageSource = readFileSync(resolve(root, 'js/intropage.js'), 'utf8')
	.replace(/\$\(function\(\) \{[\s\S]*?\n\}\);/, '/* ready block removed for the isolated helper test */');

test('a chart that renders after reload_panel still gets resized to its container', async ({ page }) => {
	await page.route('http://chart-resize.test/**', route => {
		const path = new URL(route.request().url()).pathname;
		const file = resolve(core, path.replace(/^\/core\//, ''));
		return file.startsWith(core + '/') ? route.fulfill({ path: file }) : route.abort();
	});

	await page.setViewportSize({ width: 1280, height: 720 });

	await page.setContent('<!DOCTYPE html><ul id="panel_container">' +
		'<li id="panel_1" class="grid_item">' +
		'<div class="panel_wrapper" style="width:600px">' +
		'<div style="height:180px" class="chart_wrapper center" id="line_t"></div>' +
		'</div></li></ul>');

	for (const file of ['jquery.js', 'd3.js', 'billboard.js']) {
		await page.addScriptTag({ url: `http://chart-resize.test/core/include/js/${file}` });
	}

	await page.evaluate(() => { window.panels = {}; });
	await page.addScriptTag({ content: intropageSource });

	// The chart has not rendered yet: start watching for it, exactly as
	// reload_panel() does once the reloaded markup is in place.
	await page.evaluate(() => { window.resizeChartWhenRendered('1'); });

	// Render the chart well after any fixed requestAnimationFrame budget would
	// have elapsed at a high display refresh rate, with a fixed generated width
	// that only a successful resize can change.
	await page.waitForTimeout(400);
	await page.evaluate(() => {
		const cols = [['x'], ['A']];
		const base = Date.now();
		for (let i = 0; i < 20; i++) { cols[0].push(new Date(base - (20 - i) * 60000).toISOString()); cols[1].push(i); }
		window.panels.line_t = window.bb.generate({
			bindto: '#line_t',
			size: { height: 180, width: 150 },
			data: { type: 'line', x: 'x', columns: cols },
			axis: { x: { type: 'timeseries' } }
		});
	});

	// The MutationObserver must notice the late render and resize the chart to
	// its container (panel_wrapper width 600 - 34), not leave it at the
	// generated 150px width.
	await expect.poll(
		() => page.locator('#line_t svg').getAttribute('width'),
		{ timeout: 2000 }
	).toBe('566');
});

async function loadDashboard(page, markup) {
	await page.setContent('<!DOCTYPE html><div id="main" style="width:1200px">' + markup + '</div>');
	const css = 'http://chart-resize.test/plugin/css/common.css';
	await page.route(css, route => route.fulfill({ path: resolve(root, 'css/common.css') }));
	await page.addStyleTag({ url: css });
	await page.addScriptTag({ path: resolve(core, 'include/js/jquery.js') });
	await page.addScriptTag({ content: intropageSource });
}

test('graph images fit a dashboard card as its grid column shrinks', async ({ page }, info) => {
	await page.coverage.startCSSCoverage();
	await loadDashboard(page, '<ul id="panel_container"><li class="panel_1_1 grid_item" style="width:220px">' +
		'<table class="cactiTable"><tr><td class="center"><img class="intrograph" width="460" height="200" ' +
		'src="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22460%22 height=%22200%22/%3E">' +
		'</td></tr></table></li></ul>');

	for (const width of [220, 150]) {
		const size = await page.evaluate(width => {
			$('.grid_item').width(width);
			resizeGraphsPanel();
			return { width: $('.intrograph').width(), height: $('.intrograph').height() };
		}, width);

		expect(size.width).toBeGreaterThan(width / 2);
		expect(size.width).toBeLessThanOrEqual(width);
		expect(size.height).toBeCloseTo(size.width * 200 / 460, 0);
	}

	writeFileSync(info.outputPath('changed-coverage.json'), JSON.stringify({ js: [], css: await page.coverage.stopCSSCoverage() }));
});

test('a small graph switches to the matching panel class', async ({ page }) => {
	await loadDashboard(page, '<div class="grid_item half-panel" style="width:560px"><img class="intrograph" width="160"></div>');
	await page.evaluate(() => resizeGraphsPanel());
	await expect(page.locator('.grid_item')).toHaveClass('grid_item quarter-panel');
});

test('a failed refresh reports the URL used for the poller request', async ({ page }) => {
	await loadDashboard(page, '');
	const result = await page.evaluate(() => {
		window.urlPath = '/cacti/';
		const result = {};
		$.get = url => {
			result.sent = url;
			return $.Deferred().reject({ status: 503 }).promise();
		};
		window.getPresentHTTPErrorOrRedirect = (response, url) => {
			result.reported = url;
			result.status = response.status;
		};
		testPoller();
		return result;
	});
	expect(result.sent).toContain('action=autoreload');
	expect(result.reported).toBe(result.sent);
	expect(result.status).toBe(503);
});

test('a busiest graph click uses its own event and opens the selected graph', async ({ page }) => {
	await loadDashboard(page, '<a class="bus_graph" bus_id="57"></a><div id="overlay"><div id="overlay_detail"></div></div>');
	const prevented = await page.evaluate(() => {
		for (const fn of ['setPageRefresh', 'intropage_init_filters', 'intropage_init_palette', 'reload_all', 'setupHidden', 'applySkin']) {
			window[fn] = () => {};
		}
		for (const size of ['quarter', 'third', 'half']) {
			window['intropage_panel_' + size + '_width'] = 'auto';
		}
		window.urlPath = '/cacti/';
		window.intropage_text_close = 'Close';
		$.fn.dialog = function() { return this; };
		initPage();
		const click = $.Event('click');
		$('.bus_graph').trigger(click);
		return click.isDefaultPrevented();
	});
	expect(prevented).toBe(true);
	await expect(page.locator('#overlay_detail img')).toHaveAttribute('src', /local_graph_id=57$/);
});
