/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';

/*
 * The cog opens the dashboard settings in a non-modal dialog, so it stays
 * usable while the dialog is open. Clicking it again must bring back the open
 * dialog, keeping its edits and any pending save, and a late reply to an
 * earlier click must not replace it. The real js/intropage.js runs against a
 * scripted intropage.php.
 */

const { test, expect } = require('@playwright/test');
const { resolve } = require('node:path');
const { existsSync } = require('node:fs');
const { routeSource } = require('./theme-helpers.cjs');

const root = resolve(__dirname, '../..');
const core = process.env.CACTI_ROOT || resolve(root, '../..');
const host = 'http://settings-dialog.test';

const settingsForm = "<div><form id='intropage_settings_form' method='post'>" +
	"<input type='text' name='name_1' value='Default'>" +
	"<input type='hidden' name='save_settings' value='1'><input type='hidden' name='action' value='save'>" +
	'</form></div>';

async function openDashboard(page, state) {
	state.loads = 0;
	state.saves = 0;

	await page.route(host + '/**', async route => {
		const source = routeSource(route, root, core);

		if (source) {
			return source;
		}

		const request = route.request();
		const fields = new URLSearchParams(request.method() === 'POST' ? (request.postData() || '') : new URL(request.url()).search);

		if (request.method() === 'GET' && fields.get('action') === 'configure') {
			state.loads++;
			await new Promise(done => setTimeout(done, state.loadDelay || 0));

			return route.fulfill({ contentType: 'text/html', body: settingsForm });
		}

		if (request.method() === 'POST' && fields.get('save_settings') === '1') {
			state.saves++;
			await new Promise(done => setTimeout(done, state.saveDelay || 0));

			return route.fulfill({ status: state.saveStatus || 200, contentType: 'text/html', body: '' });
		}

		return route.fulfill({ contentType: 'text/html', body: '' });
	});

	await page.goto(host + '/plugins/intropage/intropage.php');
	await page.setContent('<!DOCTYPE html><html><body><div id="main">' +
		"<select id='intropage_dashboard'><option value='1' selected>Default</option></select>" +
		"<a href='#' class='pic' id='intropage_settings'>settings</a>" +
		'<div id="overlay"><div id="overlay_detail"></div></div>' +
		'<div id="main_container"><ul id="panel_container"></ul></div></div></body></html>');

	await page.addScriptTag({ url: host + '/core/include/js/jquery.js' });
	await page.addScriptTag({ url: host + '/core/include/js/jquery-ui.js' });
	await page.evaluate(() => {
		Object.assign(window, {
			urlPath: '/', pageName: 'intropage.php', csrfMagicToken: 'token', dashboard_id: 1, panels: {},
			intropage_autorefresh: 0, intropage_drag: true, intropage_square: true, fullPage: false,
			intropage_text_settings: 'Dashboard Settings', intropage_text_save: 'Save', intropage_text_cancel: 'Cancel',
			Pace: { stop() {} }, applySkin() {}, checkForRedirects() {}, clearAllTimeouts() {},
			getPresentHTTPErrorOrRedirect() { window.saveErrors = (window.saveErrors || 0) + 1; },
			loadUrl() { window.reloads = (window.reloads || 0) + 1; }, loadPageNoHeader() {},
		});
	});
	await page.addScriptTag({ url: host + '/plugin/js/intropage.js' });
}

test.beforeEach(() => {
	test.skip(!existsSync(resolve(core, 'include/js/jquery.js')), 'the Cacti core scripts are not available');
});

test('the cog brings back the open dialog, so a failed save keeps the edits', async ({ page }) => {
	const state = { saveDelay: 800, saveStatus: 500 };
	const dialog = page.locator('#intropage_settings_dialog');

	await openDashboard(page, state);

	await page.locator('#intropage_settings').click();
	await expect(dialog).toBeVisible();
	await dialog.locator('input[name="name_1"]').fill('Network Ops');
	await page.locator('.ui-dialog-buttonpane').getByRole('button', { name: 'Save' }).click();

	// while the save is pending: the cog, Escape and the close button leave the one dialog open
	await page.locator('#intropage_settings').click();
	await page.keyboard.press('Escape');
	await page.locator('.ui-dialog-titlebar-close').click();
	await expect(page.locator('.ui-dialog')).toHaveCount(1);
	expect(state.loads, 'the cog loads no second form').toBe(1);

	// the save fails: the same dialog keeps the edit and can be saved again
	await expect.poll(() => page.evaluate(() => window.saveErrors || 0)).toBe(1);
	await expect(page.locator('.ui-dialog')).toHaveCount(1);
	await expect(dialog.locator('input[name="name_1"]')).toHaveValue('Network Ops');
	await expect(page.locator('.ui-dialog-buttonpane').getByRole('button', { name: 'Save' })).toBeEnabled();
	expect(state.saves).toBe(1);

	// once nothing is pending, the cog still brings back the open dialog
	await page.locator('#intropage_settings').click();
	await expect(page.locator('.ui-dialog')).toHaveCount(1);
	await expect(dialog.locator('input[name="name_1"]')).toHaveValue('Network Ops');
	expect(state.loads).toBe(1);

	state.saveStatus = 200;
	state.saveDelay = 0;
	await page.locator('.ui-dialog-buttonpane').getByRole('button', { name: 'Save' }).click();
	await expect(dialog).toHaveCount(0);
	expect(state.saves).toBe(2);
	expect(await page.evaluate(() => window.reloads)).toBe(1);
});

test('clicking the cog again while the form loads opens one dialog', async ({ page }) => {
	const state = { loadDelay: 600 };

	await openDashboard(page, state);

	await page.locator('#intropage_settings').click();
	await page.locator('#intropage_settings').click();
	await expect(page.locator('#intropage_settings_dialog')).toBeVisible();
	await page.waitForTimeout(800);

	await expect(page.locator('.ui-dialog')).toHaveCount(1);
	expect(state.loads, 'one form request').toBe(1);
});
