/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';
const { test, expect } = require('@playwright/test');
const { resolve } = require('node:path');
const { readFileSync } = require('node:fs');

const root = resolve(__dirname, '../..');
const core = process.env.CACTI_ROOT || resolve(root, '../..');

/* The real Card API (js/cards.js) and the intropage resize hook, without the
 * jQuery ready block of js/intropage.js that bootstraps the whole dashboard. */
const intropageSource = readFileSync(resolve(root, 'js/intropage.js'), 'utf8')
	.replace(/\$\(function\(\) \{[\s\S]*?\n\}\);/, '/* ready block removed for the isolated resize test */');

const card = '<li id="panel_7" class="panel_1_1 grid_item"><div class="panel_wrapper">' +
	'<header class="ccCardHeader"><h2 class="ccTitle">Old</h2><span class="ccTools">' +
	'<button type="button" class="ccTool heightmore" data-tool="grow">grow</button></span></header>' +
	'<div class="panel_data ccCardBody">old body</div></div></li>';

/* What action=reload returns: the header and body of the panel, not its card. */
const fragment = '<header class="ccCardHeader"><h2 class="ccTitle">New</h2></header>' +
	'<div class="panel_data ccCardBody">new body</div>';

test('growing a panel reloads its body and keeps the card in the grid', async ({ page }) => {
	const posts = [];

	await page.route('http://card-resize.test/**', route => {
		const request = route.request();
		const url = new URL(request.url());

		if (url.pathname === '/index.html') {
			return route.fulfill({ contentType: 'text/html', body: `<!DOCTYPE html><ul id="panel_container">${card}</ul>` });
		}

		if (url.pathname === '/plugins/intropage/intropage.php') {
			if (request.method() === 'POST') {
				posts.push(new URLSearchParams(request.postData() || ''));

				return route.fulfill({ contentType: 'text/html', body: '' });
			}

			return route.fulfill({ contentType: 'text/html', body: fragment });
		}

		const file = url.pathname.startsWith('/plugin/') ? resolve(root, url.pathname.slice(8)) : resolve(core, url.pathname.slice(1));
		return file.startsWith(core + '/') || file.startsWith(root + '/') ? route.fulfill({ path: file }) : route.abort();
	});

	await page.goto('http://card-resize.test/index.html');
	await page.addScriptTag({ url: 'http://card-resize.test/include/js/jquery.js' });
	await page.addScriptTag({ url: 'http://card-resize.test/plugin/js/cards.js' });
	await page.evaluate(() => {
		window.panels = {};
		window.urlPath = 'http://card-resize.test/';
		window.dashboard_id = 2;
		window.csrfMagicToken = 'token';
		window.checkForRedirects = window.ajaxAnchors = window.getPresentHTTPErrorOrRedirect = function() {};
	});
	await page.addScriptTag({ content: intropageSource });

	const reload = page.waitForResponse(response => response.url().includes('action=reload'));

	await page.evaluate(() => {
		window.CactiCards.init(document.getElementById('panel_container'), {
			cardSelector: '.grid_item',
			idAttr: 'id',
			onResize: window.intropage_card_resize
		});
	});

	await page.click('#panel_7 .ccTool[data-tool="grow"]');
	await reload;

	// The reloaded body lands inside the existing card ...
	await expect(page.locator('#panel_container > li#panel_7.grid_item .panel_wrapper .panel_data')).toHaveText('new body');

	// ... and once the Card API has settled the resize, the card is still the
	// grown grid item rather than the bare fragment the reload returned.
	await page.waitForTimeout(200);
	await expect(page.locator('#panel_container > li#panel_7')).toHaveClass(/panel_2_1/);
	await expect(page.locator('#panel_container > header, #panel_container > .panel_data')).toHaveCount(0);

	expect(posts).toHaveLength(1);
	expect(posts[0].get('intropage_action')).toBe('heightmore');
	expect(posts[0].get('panel_id')).toBe('7');
	expect(posts[0].get('dashboard_id')).toBe('2');
});
