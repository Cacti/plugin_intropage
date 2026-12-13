/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';

/*
 * The panel palette adds a panel on click, on Enter and when dragged onto the
 * dashboard, and drops it where it was dropped; a card edge resizes the card,
 * snapping to quarter, half or full width and 1 to 3 rows, and saves through
 * the dashboard's width and height requests. The real js/cards.js,
 * js/intropage.js and css/common.css run against a scripted intropage.php.
 */

const { test, expect } = require('@playwright/test');
const { resolve } = require('node:path');
const { existsSync, writeFileSync } = require('node:fs');
const { routeSource } = require('./theme-helpers.cjs');

const root = resolve(__dirname, '../..');
const core = process.env.CACTI_ROOT || resolve(root, '../..');
const host = 'http://panel-palette.test';

const library = [
	{ value: '21', name: 'Core - Bottom Ping', desc: 'Devices with the worst ping', group: 'Top 5' },
	{ value: 'top5_availability', name: 'Core - Bottom Availability', desc: '', group: 'Top 5' },
	{ value: '23', name: 'Core - Host alerts', desc: 'Recent host alerts', group: 'Alerts' },
];

function paletteMarkup(placed, hidden = true) {
	const groups = {};

	library.filter(item => !placed.includes(item.value)).forEach(item => {
		(groups[item.group] = groups[item.group] || []).push(item);
	});

	const sections = Object.keys(groups).sort().map(group => `<section class='intropage_palette_group'><h3>${group}</h3>` +
		groups[group].map(item => `<button type='button' class='intropage_palette_item' draggable='true' data-panel='${item.value}'` +
			` data-search='${(item.name + ' ' + item.desc + ' ' + group).toLowerCase()}'><span class='intropage_palette_name'>${item.name}</span>` +
			(item.desc ? `<span class='intropage_palette_desc'>${item.desc}</span>` : '') + '</button>').join('') + '</section>').join('');

	return `<aside id='intropage_palette' class='intropage_palette' aria-labelledby='intropage_palette_title'${hidden ? " hidden='hidden'" : ''}>` +
		"<div class='intropage_palette_head'><h2 id='intropage_palette_title'>Add Panels</h2>" +
		"<button type='button' class='intropage_palette_close' aria-label='Close'>x</button></div>" +
		"<input type='search' id='intropage_palette_search' class='intropage_palette_search'>" +
		"<p class='intropage_palette_hint'>Click a panel or press Enter to add it, or drag it onto the dashboard.</p>" +
		`<div class='intropage_palette_groups'>${sections}</div>` +
		`<p class='intropage_palette_empty'${sections ? " hidden='hidden'" : ''}>No panels to add</p></aside>`;
}

function panelMarkup(id, tools) {
	return `<header class="ccCardHeader color_green"><button type="button" class="ccDrag"></button><h2 class="ccTitle">Panel ${id}</h2>` +
		'<span class="ccTools">' + (tools ? '<button type="button" class="ccTool heightmore" data-tool="grow">+</button>' +
		'<button type="button" class="ccTool heightless" data-tool="shrink">-</button>' : '') + '</span></header>' +
		`<div class="panel_data ccCardBody">data ${id}</div>`;
}

function cardMarkup(id, span, tools = true) {
	return `<li id="panel_${id}" class="panel_${span} grid_item" data-height-max="3"><div class="panel_wrapper">${panelMarkup(id, tools)}</div></li>`;
}

async function openDashboard(page, state) {
	state.posts = [];
	state.placed = [];

	await page.route(host + '/**', async route => {
		const source = routeSource(route, root, core);

		if (source) {
			return source;
		}

		const request = route.request();
		const url = new URL(request.url());
		const fields = new URLSearchParams(request.method() === 'POST' ? (request.postData() || '') : url.search);
		const action = fields.get('action') || fields.get('intropage_action') || '';

		if (request.method() === 'POST') {
			state.posts.push(action + (fields.get('panel_id') ? ' ' + fields.get('panel_id') : '') + (fields.get('intropage_addpanel') ? ' ' + fields.get('intropage_addpanel') : ''));
		}

		if (action === 'reload') {
			return route.fulfill({ contentType: 'text/html', body: panelMarkup(fields.get('panel_id'), fields.get('panel_id') !== '3') });
		}

		if (action === 'addpanelcard') {
			const value = fields.get('intropage_addpanel');
			const id = 40 + state.placed.length;

			state.placed.push(value);

			return route.fulfill({ contentType: 'text/html', body: JSON.stringify({ success: true, id, html: cardMarkup(id, '1_1') }) });
		}

		if (action === 'palette') {
			state.paletteLoads = (state.paletteLoads || 0) + 1;
			return route.fulfill({ contentType: 'text/html', body: paletteMarkup(state.placed) });
		}

		if (action === 'filterbar') {
			return route.fulfill({ contentType: 'text/html', body: "<span id='intropage_filterbar'></span>" });
		}

		if (action === 'addpanelselect') {
			return route.fulfill({ contentType: 'text/html', body: "<select id='intropage_addpanel'><option value='0'>Panels ...</option></select>" });
		}

		return route.fulfill({ contentType: 'text/html', body: '' });
	});

	await page.goto(host + '/plugins/intropage/intropage.php');
	await page.setContent('<!DOCTYPE html><html><head>' +
		`<link rel="stylesheet" href="${host}/plugin/css/cards.css"><link rel="stylesheet" href="${host}/plugin/css/common.css">` +
		'</head><body><div class="breadCrumbBar" style="position: fixed; top: 0; left: 0; width: 100%; height: 40px"></div><div id="main" style="padding-top: 40px"><div id="overlay"><div id="overlay_detail"></div></div>' +
		'<div id="intropage_main"><span id="intropage_filterbar"></span>' +
		"<select id='intropage_addpanel'><option value='0'>Panels ...</option></select>" +
		"<a href='#' class='pic' id='intropage_palette_open' role='button' aria-controls='intropage_palette' aria-expanded='false'>add</a>" +
		paletteMarkup([]) + '</div>' +
		'<div id="main_container"><ul id="panel_container" class="container_col_3">' +
		'<li id="panel_1" class="panel_1_1 grid_item" data-height-max="3"><div class="panel_wrapper"></div></li>' +
		'<li id="panel_2" class="panel_1_1 grid_item" data-height-max="3"><div class="panel_wrapper"></div></li>' +
		'<li id="panel_3" class="panel_1_1 grid_item"><div class="panel_wrapper"></div></li>' +
		'</ul><ul class="cloned-slides"></ul></div></div></body></html>');

	await page.addScriptTag({ url: host + '/core/include/js/jquery.js' });
	await page.addScriptTag({ url: host + '/core/include/js/jquery-ui.js' });
	await page.evaluate(() => {
		Object.assign(window, {
			urlPath: '/', pageName: 'intropage.php', csrfMagicToken: 'token', dashboard_id: 1, panels: {},
			intropage_autorefresh: 0, intropage_drag: true, intropage_square: true, fullPage: false,
			intropage_panel_quarter_width: '25%', intropage_panel_third_width: '33%', intropage_panel_half_width: '50%',
			intropage_text_data_error: 'error', intropage_text_close: 'Close', intropage_text_panel_details: 'Details',
			intropage_text_resize: 'Drag to resize',
			Pace: { stop() {} }, applySkin() {}, ajaxAnchors() {}, checkForRedirects() {}, clearAllTimeouts() {},
			getPresentHTTPErrorOrRedirect() {}, loadUrl() {}, loadPageNoHeader() {},
		});
	});
	await page.addScriptTag({ url: host + '/plugin/js/cards.js' });
	await page.addScriptTag({ url: host + '/plugin/js/intropage.js' });

	await expect(page.locator('#panel_1 .panel_data')).toHaveText('data 1');
	await expect(page.locator('#panel_1 > .intropage_resize_edge')).toHaveCount(3);
}

/* Drag a card handle with the mouse to a point given relative to the grid. */
async function dragHandle(page, card, axis, to) {
	const handle = page.locator(`#${card} > .intropage_resize_${axis}`);
	const box = await handle.boundingBox();

	await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
	await page.mouse.down();
	await page.mouse.move(to.x, to.y, { steps: 4 });
	await expect(page.locator('#' + card)).toHaveClass(/intropage_resizing/);
	await page.mouse.up();
}

test.beforeEach(() => {
	test.skip(!existsSync(resolve(core, 'include/js/jquery.js')), 'the Cacti core scripts are not available');
});

test('the palette adds panels by click, Enter and drag, and resizing a card saves its size', async ({ page }, info) => {
	const state = {};

	await page.setViewportSize({ width: 1500, height: 1000 });
	await page.coverage.startCSSCoverage({ resetOnNavigation: false });
	await openDashboard(page, state);

	// open: the search box takes the focus, and the search narrows the list
	await page.locator('#intropage_palette_open').click();
	await expect(page.locator('#intropage_palette')).toBeVisible();
	await expect(page.locator('#intropage_palette_open')).toHaveAttribute('aria-expanded', 'true');
	await expect(page.locator('#intropage_palette_search')).toBeFocused();
	await expect(page.locator('#intropage_palette')).toHaveCSS('top', '40px');

	await page.locator('#intropage_palette_search').fill('ping');
	await expect(page.locator('.intropage_palette_item:visible')).toHaveCount(1);
	await expect(page.locator('.intropage_palette_group:visible h3')).toHaveText('Top 5');

	await page.locator('#intropage_palette_search').fill('nothing like this');
	await expect(page.locator('.intropage_palette_item:visible')).toHaveCount(0);
	await expect(page.locator('.intropage_palette_empty')).toBeVisible();

	await page.locator('#intropage_palette_search').fill('');
	await expect(page.locator('.intropage_palette_item:visible')).toHaveCount(3);

	// Enter on a focused panel adds it at the end, and the palette drops it
	await page.locator('.intropage_palette_item[data-panel="21"]').focus();
	await page.locator('.intropage_palette_item[data-panel="21"]').hover();
	await page.keyboard.press('Enter');

	await expect(page.locator('#panel_container > li.grid_item').last()).toHaveAttribute('id', 'panel_40');
	await expect(page.locator('.intropage_palette_item[data-panel="21"]')).toHaveCount(0);
	await expect(page.locator('#intropage_palette')).toBeVisible();
	await expect(page.locator('#panel_40 > .intropage_resize_edge')).toHaveCount(3);
	await expect(page.locator('#intropage_palette_search')).toBeFocused();
	await expect(page.locator('#intropage_palette')).toHaveCSS('top', '40px');
	expect(state.posts).toContain('addpanelcard 21');

	// a click adds the next one
	await page.locator('.intropage_palette_item[data-panel="23"]').click();
	await expect(page.locator('#panel_41')).toHaveCount(1);
	await expect(page.locator('.intropage_palette_item[data-panel="23"]')).toHaveCount(0);

	// dragging onto a card places the new panel in front of it
	await page.locator('.intropage_palette_item[data-panel="top5_availability"]').dragTo(page.locator('#panel_2'));
	await expect(page.locator('#panel_42')).toHaveCount(1);
	expect(await page.locator('#panel_container > li.grid_item').evaluateAll(cards => cards.map(card => card.id)))
		.toEqual(['panel_1', 'panel_42', 'panel_2', 'panel_3', 'panel_40', 'panel_41']);
	expect(state.posts).toContain('order');
	await expect(page.locator('#main_container')).not.toHaveClass(/intropage_drop_target/);
	await expect(page.locator('.intropage_palette_empty')).toBeVisible();

	// Escape closes the drawer, wherever the focus is, and gives the focus back to its button
	await page.locator('#panel_1').click();
	await page.keyboard.press('Escape');
	await expect(page.locator('#intropage_palette')).toBeHidden();
	await expect(page.locator('#intropage_palette_open')).toBeFocused();

	// widen panel 1 to the whole row by its right edge
	const grid = await page.locator('#panel_container').boundingBox();
	const card = await page.locator('#panel_1').boundingBox();

	await page.locator('#panel_1').hover();
	state.posts = [];
	await dragHandle(page, 'panel_1', 'e', { x: grid.x + grid.width - 4, y: card.y + 20 });
	await expect(page.locator('#panel_1')).toHaveClass(/panel_1_full/);
	await expect.poll(() => state.posts).toEqual(['width_full 1']);

	// then make it two rows and half width by its corner
	state.posts = [];
	await dragHandle(page, 'panel_1', 'se', { x: card.x + card.width * 2, y: card.y + card.height * 2 });
	await expect(page.locator('#panel_1')).toHaveClass(/panel_2_2/);
	await expect.poll(() => state.posts).toEqual(['width_half 1', 'heightmore 1']);

	// a card with a fixed height (no grow or shrink tool) does not take rows
	const fixed = await page.locator('#panel_3').boundingBox();

	state.posts = [];
	await page.locator('#panel_3 > .intropage_resize_s').hover();
	await page.mouse.down();
	await page.mouse.move(fixed.x + 20, fixed.y + fixed.height * 3, { steps: 4 });
	await page.mouse.up();
	await expect(page.locator('#panel_3')).toHaveClass(/panel_1_1/);
	expect(state.posts).toEqual([]);

	// a drag the browser cancels puts the card back and saves nothing
	const cancelled = await page.locator('#panel_2').boundingBox();

	await page.locator('#panel_2 > .intropage_resize_s').dispatchEvent('pointerdown', { button: 0, clientX: cancelled.x + 20, clientY: cancelled.y + cancelled.height - 2, bubbles: true });
	await page.evaluate(([x, y]) => {
		document.dispatchEvent(new PointerEvent('pointermove', { clientX: x, clientY: y }));
	}, [cancelled.x + 20, cancelled.y + cancelled.height * 3]);
	await expect(page.locator('#panel_2')).not.toHaveClass(/panel_1_1\b/);
	await page.evaluate(() => document.dispatchEvent(new PointerEvent('pointercancel')));
	await expect(page.locator('#panel_2')).toHaveClass(/panel_1_1/);
	await expect(page.locator('#panel_2')).not.toHaveClass(/intropage_resizing/);
	expect(state.posts).toEqual([]);

	writeFileSync(info.outputPath('changed-coverage.json'), JSON.stringify({ js: [], css: await page.coverage.stopCSSCoverage() }));
});

test('a refused width puts the card back at its size', async ({ page }) => {
	const state = {};

	await page.setViewportSize({ width: 1500, height: 1000 });
	await openDashboard(page, state);
	await page.route(host + '/plugins/intropage/intropage.php', route => {
		const fields = new URLSearchParams(route.request().postData() || '');

		return String(fields.get('intropage_action')).startsWith('width_') ? route.fulfill({ status: 500, body: '' }) : route.fallback();
	});

	const grid = await page.locator('#panel_container').boundingBox();
	const card = await page.locator('#panel_2').boundingBox();

	await dragHandle(page, 'panel_2', 'e', { x: grid.x + grid.width - 4, y: card.y + 20 });
	await expect(page.locator('#panel_2')).toHaveClass(/panel_1_1/);
});

test('a dashboard without the palette skips refreshing it', async ({ page }) => {
	const state = {};

	await openDashboard(page, state);
	await page.evaluate(() => document.getElementById('intropage_palette').remove());

	await expect(page.evaluate(() => intropage_refresh_palette().then(() => 'done'))).resolves.toBe('done');
	expect(state.paletteLoads || 0).toBe(0);
});
