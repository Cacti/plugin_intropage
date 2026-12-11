/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';

/*
 * The Data Source Ticker in every theme. The fixture is the output of the real
 * panel function (tests/Unit/IntropagePulseTickerTest.php writes and checks
 * it), so these tests style exactly what the plugin renders.
 */

const { test, expect } = require('@playwright/test');
const { existsSync, mkdirSync, readFileSync } = require('node:fs');
const { dirname, resolve } = require('node:path');
const { addServedCss, elementContrast, preparePalette, serveFixtures } = require('./theme-helpers.cjs');

const root = resolve(__dirname, '../..');
const core = process.env.CACTI_ROOT || resolve(root, '../..');

const themes = ['cacti', 'carrot', 'dark', 'deepness', 'hollyberry', 'modern', 'paw', 'raspberry', 'sentinel', 'sunrise', 'paper-plane']
	.map(theme => ({ theme }))
	.concat([{ theme: 'midwinter', palette: 'dark' }, { theme: 'midwinter', palette: 'light' }])
	.filter(({ theme }) => existsSync(resolve(core, `include/themes/${theme}/main.css`)));

serveFixtures(test, 'pulse-ticker.test', root, core);

for (const { theme, palette } of themes) {
	const name = theme + (palette ? '-' + palette : '');

	test(`${name} data source ticker is legible and shows the direction of each change`, async ({ page }, info) => {
		await page.setViewportSize({ width: 1140, height: 600 });
		await page.setContent(readFileSync(resolve(root, 'tests/fixtures/Ui/pulse-ticker.html'), 'utf8'));
		await preparePalette(page, palette);
		for (const file of [
			resolve(core, `include/themes/${theme}/jquery-ui.css`), resolve(core, `include/themes/${theme}/main.css`),
			resolve(core, 'include/css/cards.css'), resolve(root, 'css/cards.css'), resolve(root, 'css/common.css'),
			resolve(root, `css/${theme}.css`),
		]) {
			await addServedCss(page, 'pulse-ticker.test', root, core, file);
		}
		if (palette) await expect(page.locator('body')).toHaveCSS('opacity', '1');

		const ticks = page.locator('.pulseTick');
		await expect(ticks).toHaveCount(5);

		// Names, values and changes stay readable on every tinted item.
		for (const text of await page.locator('.pulseTickName, .pulseTickDs, .pulseTickValue, .pulseTickDelta, .pulseEmpty').all()) {
			const contrast = await text.evaluate(elementContrast);
			expect.soft(contrast.ratio, `${await text.innerText()} (${contrast.foreground})`).toBeGreaterThanOrEqual(4.5);
		}

		// A rise and a fall are tinted apart, and the arrow says which is which without colour.
		const up = page.locator('.pulseTick--up').first();
		const down = page.locator('.pulseTick--down').first();
		expect(await up.evaluate(e => getComputedStyle(e).backgroundColor))
			.not.toBe(await down.evaluate(e => getComputedStyle(e).backgroundColor));
		await expect(up.locator('.pulseTickDelta')).toContainText('▲');
		await expect(down.locator('.pulseTickDelta')).toContainText('▼');
		await expect(page.locator('.pulseTicker')).toHaveCSS('font-variant-numeric', 'tabular-nums');

		// Each item stays on one line; a long name is cut with an ellipsis instead.
		const heights = await ticks.evaluateAll(items => items.map(e => e.getBoundingClientRect().height));
		expect(Math.max(...heights) - Math.min(...heights), 'items share one height').toBeLessThan(1);
		await expect(ticks.first()).toHaveCSS('white-space', 'nowrap');
		const long = page.locator('.pulseTickName').filter({ hasText: 'long-description' });
		await expect(long).toHaveCSS('text-overflow', 'ellipsis');
		expect(await long.evaluate(e => e.scrollWidth > e.clientWidth)).toBe(true);

		// The ticker panel spans the dashboard row; themes may give panels a margin.
		const span = await page.locator('#panel_container > li').first().evaluate(e => {
			const item = getComputedStyle(e);
			const row = getComputedStyle(e.parentElement);

			return {
				item: e.getBoundingClientRect().width + parseFloat(item.marginLeft) + parseFloat(item.marginRight),
				row: e.parentElement.clientWidth - parseFloat(row.paddingLeft) - parseFloat(row.paddingRight),
			};
		});
		expect(Math.abs(span.item - span.row), 'ticker spans the row').toBeLessThan(1.5);

		const path = process.env.UPDATE_THEME_SCREENSHOTS === '1'
			? resolve(root, `tests/images/${name}-theme-ticker.png`) : info.outputPath(`${name}-theme-ticker.png`);
		mkdirSync(dirname(path), { recursive: true });
		await page.screenshot({ path, fullPage: true });
		await info.attach(`${name}-theme-ticker`, { path, contentType: 'image/png' });
	});
}
