/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';

/*
 * Adding a panel appends only its card, and removing one only drops it: the
 * other panels keep their DOM nodes, the page does not navigate, and the
 * dashboard filter bar follows the panels that declare a filter. The real
 * js/cards.js and js/intropage.js run against a scripted intropage.php.
 */

const { test, expect } = require('@playwright/test');
const { resolve } = require('node:path');
const { existsSync, writeFileSync } = require('node:fs');

const root = resolve(__dirname, '../..');
const core = process.env.CACTI_ROOT || resolve(root, '../..');
const host = 'http://add-panel.test';

const siteCard = '<li id="panel_9" class="panel_1_1 grid_item" data-filters="site"><div class="panel_wrapper"></div></li>';
const siteFilter = "<select id='intropage_filter_site' class='intropage_filter select2-multi-count' multiple='multiple' data-filter='site'>" +
	"<option value='-1' selected='selected'>All Sites</option><option value='0'>No Site</option></select>&nbsp; &nbsp;";

function panelMarkup(id, suffix = '') {
	return '<header class="ccCardHeader color_green"><button type="button" class="ccDrag"></button>' +
		`<h2 class="ccTitle">Panel ${id}</h2><span class="ccTools">` +
		`<a href="#" data-panel="panel_${id}" class="ccTool droppanel" data-tool="remove">x</a></span></header>` +
		`<div class="panel_data ccCardBody">data ${id}${suffix}</div>`;
}

async function openDashboard(page, state) {
	state.reloads = [];
	state.actions = [];
	state.navigations = 0;

	await page.route(host + '/**', async route => {
		const request = route.request();
		const url = new URL(request.url());

		if (url.pathname.startsWith('/core/')) {
			const file = resolve(core, url.pathname.slice(6));
			return file.startsWith(core + '/') ? route.fulfill({ path: file }) : route.abort();
		}

		if (url.pathname.startsWith('/plugin/')) {
			const file = resolve(root, url.pathname.slice(8));
			return file.startsWith(root + '/') ? route.fulfill({ path: file }) : route.abort();
		}

		const fields = new URLSearchParams(request.method() === 'POST' ? (request.postData() || '') : url.search);
		const action = fields.get('action') || fields.get('intropage_action') || '';

		state.actions.push(request.method() + ' ' + action);

		if (action === 'reload') {
			const id = fields.get('panel_id');
			state.reloads.push(id);
			if (state.holdReload && state.holdReload(id, state.reloads.filter(r => r === id).length)) {
				// answered later by the test, after newer loads
				const count = state.reloads.filter(r => r === id).length;
				state.held = () => route.fulfill({ contentType: 'text/html', body: panelMarkup(id, state.reloadSuffix(id, count)) });
				return;
			}
			return route.fulfill({ contentType: 'text/html', body: panelMarkup(id, state.reloadSuffix ? state.reloadSuffix(id, state.reloads.filter(r => r === id).length) : '') });
		}

		if (action === 'addpanelcard') {
			expect(request.method()).toBe('POST');
			expect(fields.get('__csrf_magic')).toBe('token');
			expect(fields.get('intropage_addpanel')).toBe('site_panel');
			state.onDashboard = true;
			state.adds = (state.adds || 0) + 1;
			return route.fulfill({ contentType: 'text/html', body: state.addReply || JSON.stringify({ success: true, id: 9, html: siteCard }) });
		}

		if (action === 'droppanel') {
			expect(request.method()).toBe('POST');
			state.onDashboard = false;
			return route.fulfill({ contentType: 'text/html', body: '' });
		}

		if (action === 'filterbar') {
			return route.fulfill({ contentType: 'text/html', body: `<span id='intropage_filterbar'>${state.onDashboard ? siteFilter : ''}</span>` });
		}

		if (action === 'addpanelselect') {
			const option = state.onDashboard ? '' : "<option value='site_panel'>Site Panel</option>";
			return route.fulfill({ contentType: 'text/html', body: `<select id='intropage_addpanel'><option value='0'>Panels ...</option>${option}</select>&nbsp; &nbsp;` });
		}

		return route.fulfill({ contentType: 'text/html', body: '' });
	});

	page.on('framenavigated', frame => {
		if (frame === page.mainFrame()) state.navigations++;
	});

	await page.goto(host + '/plugins/intropage/intropage.php');
	await page.setContent('<!DOCTYPE html><div id="main"><div id="overlay"><div id="overlay_detail"></div></div>' +
		'<div id="intropage_main"><span id="intropage_filterbar"></span>' +
		"<select id='intropage_addpanel'><option value='0'>Panels ...</option><option value='site_panel'>Site Panel</option></select></div>" +
		'<div id="main_container"><ul id="panel_container" class="container_col_3">' +
		'<li id="panel_1" class="panel_1_1 grid_item"><div class="panel_wrapper"></div></li>' +
		'<li id="panel_2" class="panel_1_2 grid_item"><div class="panel_wrapper"></div></li>' +
		'</ul><ul class="cloned-slides"></ul></div></div>');
	state.navigations = 0;

	await page.addScriptTag({ url: host + '/core/include/js/jquery.js' });
	await page.addScriptTag({ url: host + '/core/include/js/jquery-ui.js' });
	await page.evaluate(() => {
		Object.assign(window, {
			urlPath: '/', pageName: 'intropage.php', csrfMagicToken: 'token', dashboard_id: 1, panels: {},
			intropage_autorefresh: 0, intropage_drag: true, intropage_square: true, fullPage: false,
			intropage_panel_quarter_width: '25%', intropage_panel_third_width: '33%', intropage_panel_half_width: '50%',
			intropage_text_data_error: 'error', intropage_text_close: 'Close', intropage_text_panel_details: 'Details',
			Pace: { stop() {} }, applySkin() {}, ajaxAnchors() {}, checkForRedirects() {}, clearAllTimeouts() {},
			getPresentHTTPErrorOrRedirect() {}, fullReloads: 0,
		});
		window.loadUrl = () => { window.fullReloads++; };
		window.loadPageNoHeader = () => { window.fullReloads++; };
		document.getElementById('main').marker = 'original';
	});
	await page.addScriptTag({ url: host + '/plugin/js/cards.js' });
	await page.addScriptTag({ url: host + '/plugin/js/intropage.js' });

	await expect(page.locator('#panel_1 .panel_data')).toHaveText(/data 1/);
	await expect(page.locator('#panel_2 .panel_data')).toHaveText(/data 2/);
}

test('a panel is added and removed without reloading the dashboard', async ({ page }, info) => {
	test.skip(!existsSync(resolve(core, 'include/js/jquery.js')), 'the Cacti core scripts are not available');

	const state = { onDashboard: false };

	await page.coverage.startCSSCoverage();
	await openDashboard(page, state);

	await page.evaluate(() => { window.before = [document.getElementById('panel_1'), document.getElementById('panel_2')]; });
	state.reloads = [];

	// add the site-aware panel
	await page.locator('#intropage_addpanel').selectOption('site_panel');

	await expect(page.locator('#panel_container > li.grid_item').last()).toHaveAttribute('id', 'panel_9');
	await expect(page.locator('#panel_9 .panel_data')).toHaveText('data 9');
	await expect(page.locator('#intropage_filterbar select#intropage_filter_site')).toHaveCount(1);
	await expect(page.locator('#intropage_addpanel option[value="site_panel"]')).toHaveCount(0);

	expect(await page.evaluate(() => [
		document.getElementById('panel_1') === window.before[0],
		document.getElementById('panel_2') === window.before[1],
		document.getElementById('main').marker,
		window.fullReloads,
	])).toEqual([true, true, 'original', 0]);
	expect(state.reloads).toEqual(['9']);
	expect(state.actions).toContain('POST order');

	// remove it again with the card's remove tool
	await page.locator('#panel_9 [data-tool="remove"]').click();

	await expect(page.locator('#panel_9')).toHaveCount(0);
	await expect(page.locator('#intropage_filterbar')).toBeEmpty();
	await expect(page.locator('#intropage_addpanel option[value="site_panel"]')).toHaveCount(1);

	expect(await page.evaluate(() => [
		document.getElementById('panel_1') === window.before[0],
		document.getElementById('panel_2') === window.before[1],
		document.getElementById('main').marker,
		window.fullReloads,
	])).toEqual([true, true, 'original', 0]);
	expect(state.reloads).toEqual(['9']);
	expect(state.navigations).toBe(0);

	writeFileSync(info.outputPath('changed-coverage.json'), JSON.stringify({ js: [], css: await page.coverage.stopCSSCoverage() }));
});

test('a lost add reply reloads the dashboard instead of adding the panel again', async ({ page }) => {
	test.skip(!existsSync(resolve(core, 'include/js/jquery.js')), 'the Cacti core scripts are not available');

	const state = { onDashboard: false, addReply: '<html>login</html>' };

	await openDashboard(page, state);
	await page.locator('#intropage_addpanel').selectOption('site_panel');

	await expect.poll(() => page.evaluate(() => window.fullReloads)).toBe(1);
	expect(state.adds).toBe(1);
	expect(state.actions.filter(action => action === 'POST ')).toEqual([]);
	await expect(page.locator('#panel_9')).toHaveCount(0);
});

test('a slower earlier load of a panel does not overwrite a newer one', async ({ page }) => {
	test.skip(!existsSync(resolve(core, 'include/js/jquery.js')), 'the Cacti core scripts are not available');

	const state = {
		onDashboard: false,
		holdReload: (id, count) => id === '1' && count === 2,
		reloadSuffix: (id, count) => ` load ${count}`,
	};

	await openDashboard(page, state);

	// the first of these (say the automatic reload) answers after the second (a filter change)
	await page.evaluate(() => { reload_panel('1', false, true); reload_panel('1', true, false); });

	await expect(page.locator('#panel_1 .panel_data')).toHaveText('data 1 load 3');
	await expect.poll(() => typeof state.held).toBe('function');
	await state.held();
	await page.waitForTimeout(300);
	await expect(page.locator('#panel_1 .panel_data')).toHaveText('data 1 load 3');
	expect(state.reloads.filter(id => id === '1')).toHaveLength(3);
});
