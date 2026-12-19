/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';

/*
 * The Data Source Ticker in every theme. The fixture is the output of the real
 * panel function (tests/unit/intropage_pulse_ticker_test.php writes and checks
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
		await expect(ticks).toHaveCount(6);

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

		// A pin marked lower is better that fell is good news: green like a rise, with the real
		// arrow. The same fall of an unmarked pin is bad news and tinted like the other falls.
		const good = page.locator('.pulseTick--good').filter({ hasText: 'Polling Time' });
		await expect(good).toHaveCount(1);
		await expect(good).toHaveClass(/pulseTick--down/);
		await expect(good.locator('.pulseTickDelta')).toContainText('▼');
		expect(await good.evaluate(e => getComputedStyle(e).backgroundColor))
			.toBe(await up.evaluate(e => getComputedStyle(e).backgroundColor));
		expect(await good.evaluate(e => getComputedStyle(e).backgroundColor))
			.not.toBe(await down.evaluate(e => getComputedStyle(e).backgroundColor));
		await expect(down).toHaveClass(/pulseTick--bad/);

		// Labels show in full in every theme: none is cut with an ellipsis, and a
		// label wider than its item wraps inside it, so the item never overflows.
		const long = page.locator('.pulseTickName').filter({ hasText: 'long-description' });
		await expect(long).not.toHaveCSS('text-overflow', 'ellipsis');
		for (const width of [1140, 360]) {
			await page.setViewportSize({ width, height: 600 });
			for (const name of await page.locator('.pulseTickName').all()) {
				expect(await name.evaluate(e => e.scrollWidth <= e.clientWidth), `${await name.innerText()} at ${width}px`).toBe(true);
			}
			for (const tick of await ticks.all()) {
				expect(await tick.evaluate(e => e.scrollWidth <= e.clientWidth + 1), `${await tick.innerText()} fits at ${width}px`).toBe(true);
			}
		}
		await page.setViewportSize({ width: 1140, height: 600 });

		// The grey header of the empty panel keeps its title readable.
		const greyTitle = await page.locator('.ccCardHeader.color_grey .ccTitle').evaluate(elementContrast);
		expect(greyTitle.ratio, `empty panel title (${greyTitle.foreground})`).toBeGreaterThanOrEqual(4.5);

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
