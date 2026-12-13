/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';

/*
 * The panel grid steps down with the screen width: wide screens keep the
 * dashboard's column count, then 3, then 2 columns, and phones show one panel
 * per row. The fixture is the markup of the real class helpers (see
 * dense-layout.spec.cjs), mixing quarter, half and full-width panels of one,
 * two and three rows.
 */

const { test, expect } = require('@playwright/test');
const { existsSync, readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { addServedCss, preparePalette, serveFixtures } = require('./theme-helpers.cjs');

const root = resolve(__dirname, '../..');
const core = process.env.CACTI_ROOT || resolve(root, '../..');
const host = 'responsive-layout.test';

const themes = ['classic', 'cacti', 'modern', 'dark', 'paper-plane']
	.map(theme => ({ theme }))
	.concat([{ theme: 'midwinter', palette: 'dark' }, { theme: 'midwinter', palette: 'light' }])
	.filter(({ theme }) => existsSync(resolve(core, `include/themes/${theme}/main.css`)));

// The container classes intropage_panel_container_class() prints, with the
// columns each has on a wide screen.
const layouts = [
	{ name: 'standard', className: 'container_col_3', columns: 3 },
	{ name: 'standard wide', className: 'container_col_4', columns: 4 },
	{ name: 'dense', className: 'container_col_4 layout_dense', columns: 4 },
	{ name: 'dense wide', className: 'container_col_6 layout_dense', columns: 6 },
];

/**
 * Columns the grid should show at a viewport width.
 *
 * @param {number} width   Viewport width in px.
 * @param {number} columns Columns of the layout on a wide screen.
 *
 * @return {number}
 */
function expectedColumns(width, columns) {
	if (width <= 760) return 1;
	if (width <= 960) return 2;
	if (width <= 1200) return Math.min(columns, 3);
	return columns;
}

/**
 * Lays the fixture out in a theme and returns the panel grid.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string}                          theme
 * @param {string|undefined}                palette
 *
 * @return {Promise<import('@playwright/test').Locator>}
 */
async function loadTheme(page, theme, palette) {
	await page.setContent(readFileSync(resolve(root, 'tests/fixtures/Ui/dense-layout.html'), 'utf8'));
	await preparePalette(page, palette);
	for (const file of [
		resolve(core, `include/themes/${theme}/jquery-ui.css`), resolve(core, `include/themes/${theme}/main.css`),
		resolve(core, 'include/css/cards.css'), resolve(root, 'css/cards.css'), resolve(root, 'css/common.css'),
		resolve(root, `css/${theme}.css`),
	]) {
		await addServedCss(page, host, root, core, file);
	}

	return page.locator('#panel_container');
}

/**
 * Measures the grid: its tracks, its content box and the box of each panel.
 *
 * @param {import('@playwright/test').Locator} grid
 *
 * @return {Promise<object>}
 */
function measure(grid) {
	return grid.evaluate(e => {
		const style = getComputedStyle(e);
		const r = e.getBoundingClientRect();
		const left = r.left + parseFloat(style.borderLeftWidth) + parseFloat(style.paddingLeft);
		const right = r.right - parseFloat(style.borderRightWidth) - parseFloat(style.paddingRight);
		const panels = {};

		for (const item of e.children) {
			const b = item.getBoundingClientRect();
			const css = getComputedStyle(item);
			panels[item.id] = { left: b.left, right: b.right + parseFloat(css.marginRight), height: b.height, rows: css.gridRowStart };
		}

		return {
			tracks: style.gridTemplateColumns.split(' ').length,
			gap: parseFloat(style.columnGap),
			left, right, panels,
			overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
		};
	});
}

serveFixtures(test, host, root, core);

for (const { theme, palette } of themes) {
	const name = theme + (palette ? '-' + palette : '');

	test(`${name} panel grid steps down to one panel per row`, async ({ page }) => {
		const grid = await loadTheme(page, theme, palette);

		for (const width of [1600, 1280, 1201, 1200, 1024, 961, 960, 768, 761, 760, 640, 414, 375]) {
			await page.setViewportSize({ width, height: 900 });

			for (const { name: layout, className, columns } of layouts) {
				await grid.evaluate((e, className) => { e.className = className; }, className);

				const where = `${layout} at ${width}px`;
				const m = await measure(grid);
				const tracks = expectedColumns(width, columns);
				const span = m.right - m.left;
				const column = (span - (tracks - 1) * m.gap) / tracks;

				expect(m.tracks, where).toBe(tracks);
				expect(m.overflow, where).toBeLessThanOrEqual(0);

				for (const [id, box] of Object.entries(m.panels)) {
					expect(box.left, `${id} ${where}`).toBeGreaterThanOrEqual(m.left - 0.5);
					expect(box.right, `${id} ${where}`).toBeLessThanOrEqual(m.right + 0.5);
				}

				// Full-width panels of every height span the whole row.
				for (const id of ['panel_1', 'panel_6', 'panel_7']) {
					expect(m.panels[id].left, `${id} ${where}`).toBeCloseTo(m.left, 0);
					expect(m.panels[id].right, `${id} ${where}`).toBeCloseTo(m.right, 0);
				}

				// A quarter panel fills one track, a half panel two (or the only one).
				const quarter = m.panels.panel_2, half = m.panels.panel_4;
				expect(quarter.right - quarter.left, `quarter ${where}`).toBeCloseTo(column, 0);
				expect(half.right - half.left, `half ${where}`).toBeCloseTo(Math.min(2, tracks) * column + (Math.min(2, tracks) - 1) * m.gap, 0);

				// Panels keep their row spans at every width, so panels of
				// different heights pack the same way.
				for (const [id, rows] of Object.entries({ panel_2: 1, panel_5: 2, panel_6: 2, panel_7: 3 })) {
					expect(m.panels[id].rows, `${id} rows ${where}`).toBe(`span ${rows}`);
				}

				if (className.includes('layout_dense')) {
					expect(m.panels.panel_5.height, `dense double height ${where}`).toBeGreaterThanOrEqual(2 * 112 + m.gap);
					expect(m.panels.panel_7.height, `dense triple height ${where}`).toBeGreaterThanOrEqual(3 * 112 + 2 * m.gap);
				}
			}
		}
	});
}
