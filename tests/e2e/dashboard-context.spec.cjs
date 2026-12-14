/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';

/*
 * The dashboard context: changing the Site saves it, refreshes the Device
 * list that follows it and reloads only the panels declaring the Site or the
 * Device; changing the Device reloads only the panels declaring the Device.
 * The real js/cards.js and js/intropage.js run against a scripted
 * intropage.php.
 */

const { test, expect } = require('@playwright/test');
const { resolve } = require('node:path');
const { existsSync } = require('node:fs');
const { routeSource } = require('./theme-helpers.cjs');

const root = resolve(__dirname, '../..');
const core = process.env.CACTI_ROOT || resolve(root, '../..');
const host = 'http://dashboard-context.test';

function filterBar(devices) {
	return "<span id='intropage_filterbar'>" +
		"<select id='intropage_filter_site' class='intropage_filter' multiple='multiple' data-filter='site'>" +
		"<option value='-1' selected='selected'>All Sites</option><option value='4'>Brno</option><option value='2'>Prague</option></select>" +
		"<select id='intropage_filter_device' class='intropage_filter' multiple='multiple' data-filter='device' data-depends='site'>" +
		"<option value='-1' selected='selected'>All Devices</option>" +
		devices.map(([id, name]) => `<option value='${id}'>${name}</option>`).join('') +
		"</select><input type='button' id='intropage_save_filters' value='Save'></span>";
}

async function openDashboard(page, state) {
	state.reloads = [];
	state.saves = [];
	state.filterbars = 0;
	state.log = [];

	await page.route(host + '/**', async route => {
		const source = routeSource(route, root, core);

		if (source) {
			return source;
		}

		const request = route.request();
		const url = new URL(request.url());
		const fields = new URLSearchParams(request.method() === 'POST' ? (request.postData() || '') : url.search);
		const action = fields.get('action') || fields.get('intropage_action') || '';

		if (action === 'reload') {
			state.reloads.push(fields.get('panel_id'));
			return route.fulfill({ contentType: 'text/html', body: `<div class="panel_data ccCardBody">data ${fields.get('panel_id')}</div>` });
		}

		if (action === 'filter') {
			expect(request.method()).toBe('POST');
			expect(fields.get('__csrf_magic')).toBe('token');
			state.saves.push(fields.get('name') + '=' + fields.get('value'));
			if (state.slowFilter) await new Promise(done => setTimeout(done, 400));
			state.log.push('filter');
			const body = state.refuse ? { success: false } : { success: true, value: fields.get('value') };
			return route.fulfill({ contentType: 'application/json', body: JSON.stringify(body) });
		}

		if (action === 'savefilters') {
			state.log.push('savefilters');
			return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true }) });
		}

		if (action === 'filterbar') {
			state.filterbars++;
			return route.fulfill({ contentType: 'text/html', body: filterBar([[7, 'edge-rtr']]) });
		}

		return route.fulfill({ contentType: 'text/html', body: '' });
	});

	await page.goto(host + '/plugins/intropage/intropage.php');
	await page.setContent('<!DOCTYPE html><div id="main"><div id="overlay"><div id="overlay_detail"></div></div>' +
		'<div id="intropage_main">' + filterBar([[3, 'core-sw'], [7, 'edge-rtr']]) + '</div>' +
		'<div id="main_container"><ul id="panel_container" class="container_col_3">' +
		'<li id="panel_1" class="panel_1_1 grid_item"><div class="panel_wrapper"></div></li>' +
		'<li id="panel_2" class="panel_1_1 grid_item" data-filters="site,device"><div class="panel_wrapper"></div></li>' +
		'<li id="panel_3" class="panel_1_1 grid_item" data-filters="site"><div class="panel_wrapper"></div></li>' +
		'<li id="panel_4" class="panel_1_1 grid_item" data-filters="device"><div class="panel_wrapper"></div></li>' +
		'</ul><ul class="cloned-slides"></ul></div></div>');

	await page.addScriptTag({ url: host + '/core/include/js/jquery.js' });
	await page.addScriptTag({ url: host + '/core/include/js/jquery-ui.js' });
	await page.evaluate(() => {
		Object.assign(window, {
			urlPath: '/', pageName: 'intropage.php', csrfMagicToken: 'token', dashboard_id: 1, panels: {},
			intropage_autorefresh: 0, intropage_drag: true, intropage_square: true, fullPage: false,
			intropage_panel_quarter_width: '25%', intropage_panel_third_width: '33%', intropage_panel_half_width: '50%',
			intropage_text_data_error: 'error', intropage_text_close: 'Close', intropage_text_panel_details: 'Details',
			intropage_text_saved: 'Saved', intropage_text_not_saved: 'Not saved',
			Pace: { stop() {} }, applySkin() {}, ajaxAnchors() {}, checkForRedirects() {}, clearAllTimeouts() {},
			getPresentHTTPErrorOrRedirect() {},
		});
		window.loadUrl = () => {};
		window.loadPageNoHeader = () => {};
	});
	await page.addScriptTag({ url: host + '/plugin/js/cards.js' });
	await page.addScriptTag({ url: host + '/plugin/js/intropage.js' });

	await expect.poll(() => state.reloads.length).toBe(4);
	state.reloads = [];
}

test('changing the site refreshes the device list and reloads only the context panels', async ({ page }) => {
	test.skip(!existsSync(resolve(core, 'include/js/jquery.js')), 'the Cacti core scripts are not available');

	const state = {};

	await openDashboard(page, state);

	await page.locator('#intropage_filter_site').selectOption(['2']);

	await expect.poll(() => state.saves).toEqual(['site=2']);
	await expect.poll(() => state.filterbars).toBe(1);
	await expect(page.locator('#intropage_filter_device option')).toHaveText(['All Devices', 'edge-rtr']);
	await expect.poll(() => [...state.reloads].sort()).toEqual(['2', '3', '4']);

	// the refreshed Device list is wired: picking a device saves it and
	// reloads only the panels declaring the device
	state.reloads = [];

	await page.locator('#intropage_filter_device').selectOption(['7']);

	await expect.poll(() => state.saves).toEqual(['site=2', 'device=7']);
	await expect.poll(() => [...state.reloads].sort()).toEqual(['2', '4']);
	expect(state.filterbars).toBe(1);
});

test('a refused device shows the saved selection again and reloads no panel', async ({ page }) => {
	test.skip(!existsSync(resolve(core, 'include/js/jquery.js')), 'the Cacti core scripts are not available');

	const state = { refuse: true };

	await openDashboard(page, state);

	await page.locator('#intropage_filter_device').selectOption(['3']);

	await expect.poll(() => state.saves).toEqual(['device=3']);
	await expect.poll(() => state.filterbars).toBe(1);
	await expect(page.locator('#intropage_filter_device option:checked')).toHaveText(['All Devices']);
	await page.waitForTimeout(300);
	expect(state.reloads).toEqual([]);
});

test('save waits for a filter change still being sent', async ({ page }) => {
	test.skip(!existsSync(resolve(core, 'include/js/jquery.js')), 'the Cacti core scripts are not available');

	const state = { slowFilter: true };

	await openDashboard(page, state);

	await page.locator('#intropage_filter_site').selectOption(['2']);
	await page.locator('#intropage_save_filters').click();

	await expect.poll(() => state.log).toEqual(['filter', 'savefilters']);
});

test('a toolbar button is usable again as soon as it reports the result', async ({ page }) => {
	test.skip(!existsSync(resolve(core, 'include/js/jquery.js')), 'the Cacti core scripts are not available');

	await openDashboard(page, {});

	const button = page.locator('#intropage_save_filters');

	await button.click();

	await expect(button).toHaveValue('Saved');

	// a dashboard refresh clears every pending timeout
	await page.evaluate(() => {
		let id = setTimeout(() => {}, 0);

		while (id--) {
			clearTimeout(id);
		}
	});

	await expect(button).toBeEnabled();

	await page.mouse.move(0, 0);

	await expect(button).toHaveValue('Save');
});

test('panel details request the dashboard open in this tab', async ({ page }) => {
	test.skip(!existsSync(resolve(core, 'include/js/jquery.js')), 'the Cacti core scripts are not available');

	await openDashboard(page, {});
	const request = page.waitForRequest(req => new URL(req.url()).searchParams.get('action') === 'details');

	await page.evaluate(() => {
		window.dashboard_id = 4;
		window.intropage_open_details(2);
	});

	const params = new URL((await request).url()).searchParams;

	expect(params.get('panel_id')).toBe('2');
	expect(params.get('dashboard_id')).toBe('4');
});
