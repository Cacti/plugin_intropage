/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';

/*
 * Full-width panels and the dense dashboard layout. The fixture is written
 * from the real class helpers (tests/Unit/IntropageDashboardLayoutTest.php
 * keeps it in step), so these tests lay out exactly what the plugin prints.
 */

const { test, expect } = require('@playwright/test');
const { existsSync, mkdirSync, readFileSync, writeFileSync } = require('node:fs');
const { dirname, relative, resolve } = require('node:path');
const { elementContrast, preparePalette } = require('./theme-helpers.cjs');

const root = resolve(__dirname, '../..');
const core = process.env.CACTI_ROOT || resolve(root, '../..');

const themes = ['cacti', 'dark', 'deepness', 'modern']
	.map(theme => ({ theme }))
	.concat([{ theme: 'midwinter', palette: 'dark' }, { theme: 'midwinter', palette: 'light' }])
	.filter(({ theme }) => existsSync(resolve(core, `include/themes/${theme}/main.css`)));

// Midwinter maps the Card API severity colours from its palette in the dense layout.
const severities = {
	dark: { up: '#4caf79', warn: '#ffcf4d', down: '#ff6b6b' },
	light: { up: '#1b5e20', warn: '#8b6500', down: '#b3261e' },
};

async function installCss(page, file) {
	if (!existsSync(file)) return;
	const path = file.startsWith(root + '/') ? 'plugin/' + relative(root, file) : relative(core, file);
	await page.addStyleTag({ url: 'http://dense-layout.test/' + path });
}

async function loadTheme(page, theme, palette) {
	await page.setContent(readFileSync(resolve(root, 'tests/fixtures/Ui/dense-layout.html'), 'utf8'));
	await preparePalette(page, palette);
	for (const file of [
		resolve(core, `include/themes/${theme}/jquery-ui.css`), resolve(core, `include/themes/${theme}/main.css`),
		resolve(core, 'include/css/cards.css'), resolve(root, 'css/cards.css'), resolve(root, 'css/common.css'),
		resolve(root, `css/${theme}.css`),
	]) {
		await installCss(page, file);
	}
}

async function box(page, id) {
	return page.locator('#' + id).evaluate(e => {
		const r = e.getBoundingClientRect();
		return { left: r.left, top: r.top, width: r.width, height: r.height };
	});
}

test.beforeEach(async ({ page }) => {
	await page.coverage.startCSSCoverage({ resetOnNavigation: false });
	await page.route('http://dense-layout.test/**', route => {
		const name = new URL(route.request().url()).pathname.slice(1);
		if (name === 'blank') return route.fulfill({ contentType: 'text/html', body: '<!DOCTYPE html>' });
		const base = name.startsWith('plugin/') ? root : core;
		const path = resolve(base, name.startsWith('plugin/') ? name.slice(7) : name);
		if (!path.startsWith(base + '/')) return route.abort();
		return route.fulfill({ path });
	});
	await page.goto('http://dense-layout.test/blank');
});

test.afterEach(async ({ page }, info) => {
	const coverage = { js: [], css: await page.coverage.stopCSSCoverage() };
	writeFileSync(info.outputPath('changed-coverage.json'), JSON.stringify(coverage));
});

for (const { theme, palette } of themes) {
	const name = theme + (palette ? '-' + palette : '');

	test(`${name} dense layout lines panels up and full-width panels span the row`, async ({ page }, info) => {
		await page.setViewportSize({ width: 1140, height: 1200 });
		await loadTheme(page, theme, palette);
		if (palette) await expect(page.locator('body')).toHaveCSS('opacity', '1');

		const grid = page.locator('#panel_container');
		await expect(grid).toHaveCSS('column-gap', '8px');
		await expect(grid).toHaveCSS('row-gap', '8px');
		await expect(grid).toHaveCSS('font-variant-numeric', 'tabular-nums');
		await expect(page.locator('#panel_2')).toHaveCSS('margin-right', '0px');
		await expect(page.locator('#panel_2 .panel_data')).toHaveCSS('min-height', '0px');

		const width = await grid.evaluate(e => e.clientWidth);
		const column = (width - 3 * 8) / 4;

		// Full-width panels of every height span the whole row.
		for (const id of ['panel_1', 'panel_6', 'panel_7']) {
			expect((await box(page, id)).width, id).toBeCloseTo(width, 0);
		}

		// The panels of one row share its height, which is at least the row unit.
		const quarter = await box(page, 'panel_2');
		const tall = await box(page, 'panel_3');
		const half = await box(page, 'panel_4');
		expect(quarter.width).toBeCloseTo(column, 0);
		expect(half.width).toBeCloseTo(2 * column + 8, 0);
		expect(tall.top).toBeCloseTo(quarter.top, 0);
		expect(tall.height).toBeCloseTo(quarter.height, 0);
		expect(half.height).toBeCloseTo(quarter.height, 0);
		expect(quarter.height).toBeGreaterThanOrEqual(112);

		// Taller panels span whole rows of the unit plus the gaps between them.
		expect((await box(page, 'panel_5')).height).toBeGreaterThanOrEqual(2 * 112 + 8);
		expect((await box(page, 'panel_7')).height).toBeGreaterThanOrEqual(3 * 112 + 2 * 8);

		if (palette) {
			const tokens = await grid.evaluate(e => {
				const style = getComputedStyle(e);
				return Object.fromEntries(['up', 'warn', 'down'].map(s => [s, style.getPropertyValue('--cc-sev-' + s).trim()]));
			});
			expect(tokens).toEqual(severities[palette]);
			for (const token of ['--cc-card', '--cc-text', '--cc-border', '--cc-header-bg', '--cc-header-fg']) {
				expect(await grid.evaluate((e, token) => getComputedStyle(e).getPropertyValue(token).trim(), token), token).not.toBe('');
			}

			for (const text of await page.locator('.panel_data p').all()) {
				const contrast = await text.evaluate(elementContrast);
				expect.soft(contrast.ratio, `${await text.innerText()} (${contrast.foreground})`).toBeGreaterThanOrEqual(4.5);
			}
		}

		const path = process.env.UPDATE_THEME_SCREENSHOTS === '1'
			? resolve(root, `tests/images/${name}-theme-dense.png`) : info.outputPath(`${name}-theme-dense.png`);
		mkdirSync(dirname(path), { recursive: true });
		await page.screenshot({ path, fullPage: true });
		await info.attach(`${name}-theme-dense`, { path, contentType: 'image/png' });

		// More panels on a line gives the dense layout six columns.
		await grid.evaluate(e => { e.className = 'container_col_6 layout_dense'; });
		expect((await box(page, 'panel_2')).width).toBeCloseTo((width - 5 * 8) / 6, 0);
		expect((await box(page, 'panel_1')).width).toBeCloseTo(width, 0);

		// The standard layout keeps its gaps, and a full-width panel still spans the row.
		await grid.evaluate(e => { e.className = 'container_col_3'; });
		await expect(grid).toHaveCSS('column-gap', '2px');
		await expect(page.locator('#panel_2')).toHaveCSS('margin-right', '5px');
		expect((await box(page, 'panel_6')).width).toBeCloseTo(width - 5, 0);
	});
}

test('a full-width panel grows and shrinks a row at a time', async ({ page }) => {
	// Load the real resize helper from js/intropage.js without its ready block.
	const source = readFileSync(resolve(root, 'js/intropage.js'), 'utf8')
		.replace(/\$\(function\(\) \{[\s\S]*?\n\}\);/, '/* ready block removed for the isolated helper test */');

	await page.setContent('<!DOCTYPE html><ul id="panel_container" class="container_col_4 layout_dense">' +
		'<li id="panel_1" class="panel_1_full grid_item"></li><li id="panel_2" class="panel_3_full grid_item"></li></ul>');
	await page.addScriptTag({ url: 'http://dense-layout.test/include/js/jquery.js' });
	await page.evaluate(() => { window.panels = {}; });
	await page.addScriptTag({ content: source });

	const resize = (id, dir) => page.evaluate(([id, dir]) => window.intropage_resize_card(document.getElementById(id), dir), [id, dir]);

	expect(await resize('panel_1', 'grow')).toEqual({ from: 'panel_1_full', to: 'panel_2_full' });
	await expect(page.locator('#panel_1')).toHaveAttribute('data-height', '2');
	expect(await resize('panel_1', 'shrink')).toEqual({ from: 'panel_2_full', to: 'panel_1_full' });
	expect(await resize('panel_1', 'shrink')).toBeNull();
	expect(await resize('panel_2', 'grow')).toBeNull();
});
