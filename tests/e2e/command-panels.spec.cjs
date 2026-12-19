/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';

/*
 * Network Command panels in every theme. The fixture is the output of the
 * real panel functions (tests/unit/intropage_command_fixture_test.php writes and
 * checks it), so these tests style exactly what the plugin renders.
 */

const { test, expect } = require('@playwright/test');
const { existsSync, mkdirSync, readFileSync, writeFileSync } = require('node:fs');
const { dirname, relative, resolve } = require('node:path');
const { elementContrast, preparePalette } = require('./theme-helpers.cjs');

const root = resolve(__dirname, '../..');
const core = process.env.CACTI_ROOT || resolve(root, '../..');

// Emerald is new in Cacti core; until the checked-out Cacti ships it, check this plugin's emerald.css
// on the Deepness core sheets, which define the same --dp-* variables.
function coreTheme(theme) {
	return theme === 'emerald' && !existsSync(resolve(core, 'include/themes/emerald/main.css')) ? 'deepness' : theme;
}

const themes = ['cacti', 'carrot', 'dark', 'deepness', 'emerald', 'hollyberry', 'modern', 'paw', 'raspberry', 'sentinel', 'sunrise', 'paper-plane']
	.map(theme => ({ theme }))
	.concat([{ theme: 'midwinter', palette: 'dark' }, { theme: 'midwinter', palette: 'light' }])
	// 1.2.x and develop ship different theme sets
	.filter(({ theme }) => existsSync(resolve(core, `include/themes/${coreTheme(theme)}/main.css`)));

async function installCss(page, file) {
	if (!existsSync(file)) return;
	const path = file.startsWith(root + '/') ? 'plugin/' + relative(root, file) : relative(core, file);
	await page.addStyleTag({ url: 'http://cacti-theme.test/' + path });
}

async function loadTheme(page, theme, palette) {
	await page.setContent(readFileSync(resolve(root, 'tests/fixtures/Ui/command-panels.html'), 'utf8'));
	await preparePalette(page, palette);
	for (const file of [
		resolve(core, `include/themes/${coreTheme(theme)}/jquery-ui.css`), resolve(core, `include/themes/${coreTheme(theme)}/main.css`),
		resolve(core, 'include/css/cards.css'), resolve(core, 'include/css/card-widgets.css'),
		resolve(root, 'css/cards.css'), resolve(root, 'css/common.css'), resolve(root, `css/${theme}.css`),
	]) {
		await installCss(page, file);
	}
}

test.beforeEach(async ({ page }) => {
	await page.coverage.startCSSCoverage({ resetOnNavigation: false });
	await page.route('http://cacti-theme.test/**', route => {
		// the panels link the country sprite as Cacti serves it, under url_path /cacti/
		const name = new URL(route.request().url()).pathname.slice(1).replace(/^cacti\/plugins\/intropage\//, 'plugin/');
		if (name === 'blank') return route.fulfill({ contentType: 'text/html', body: '<!DOCTYPE html>' });
		const base = name.startsWith('plugin/') ? root : core;
		const path = resolve(base, name.startsWith('plugin/') ? name.slice(7) : name);
		if (!path.startsWith(base + '/')) return route.abort();
		return route.fulfill({ path });
	});
	await page.goto('http://cacti-theme.test/blank');
});

test.afterEach(async ({ page }, info) => {
	const coverage = { js: [], css: await page.coverage.stopCSSCoverage() };
	writeFileSync(info.outputPath('changed-coverage.json'), JSON.stringify(coverage));
});

for (const { theme, palette } of themes) {
	const name = theme + (palette ? '-' + palette : '');

	test(`${name} network command panels are legible and coloured by severity`, async ({ page }, info) => {
		await page.setViewportSize({ width: 1140, height: 1500 });
		await loadTheme(page, theme, palette);
		if (palette) await expect(page.locator('body')).toHaveCSS('opacity', '1');

		// Values, captions, pills, badges and legend text stay readable.
		for (const text of await page.locator('.cmdKpiValue, .cmdKpiCaption, .cmdKpiNote, .cmdBadge, .cmdMapLegend > span, .cmdEmpty').all()) {
			const contrast = await text.evaluate(elementContrast);
			expect.soft(contrast.ratio, `${await text.innerText()} (${contrast.foreground})`).toBeGreaterThanOrEqual(4.5);
		}

		// Paper-plane's core theme colours device links dark green in odd and even rows;
		// the plugin keeps them readable, idle and hovered. Other themes' own link
		// colours come from their core stylesheets and vary by Cacti release.
		if (theme === 'paper-plane') {
			const links = await page.locator('.panel_data tr a.linkEditMain').all();
			expect(links.length, 'device links in the fixture').toBeGreaterThan(0);
			for (const link of links) {
				const contrast = await link.evaluate(elementContrast);
				expect.soft(contrast.ratio, `${await link.innerText()} link (${contrast.foreground})`).toBeGreaterThanOrEqual(4.5);
				await link.hover();
				const hovered = await link.evaluate(elementContrast);
				expect.soft(hovered.ratio, `${await link.innerText()} hovered link (${hovered.foreground})`).toBeGreaterThanOrEqual(4.5);
			}
		}

		// Each severity has its own colour on the map and in the sparklines.
		const fills = await page.locator('.cmdMapPin circle').evaluateAll(circles => circles.map(c => getComputedStyle(c).fill));
		expect(new Set(fills).size, 'distinct pin colours').toBe(4);

		const strokes = await page.locator('.cmdMapArc').evaluateAll(arcs => arcs.map(a => getComputedStyle(a).stroke));
		expect(new Set(strokes).size, 'distinct arc colours').toBe(4);

		const lines = await page.locator('.ccSparkLine').evaluateAll(lines => lines.map(l => getComputedStyle(l).stroke));
		expect(new Set(lines).size, 'distinct sparkline colours').toBe(3);

		// A sparkline keeps its height whether or not it has data.
		for (const spark of await page.locator('.ccSpark').all()) {
			const box = await spark.evaluate(e => e.getBoundingClientRect().height + parseFloat(getComputedStyle(e).marginBottom));
			expect(box).toBeCloseTo(28, 0);
		}

		// The world and country maps keep the land outline's 5:2 shape.
		for (const svg of await page.locator('.cmdMapSvg').all()) {
			const map = await svg.boundingBox();
			expect(map.width / map.height).toBeCloseTo(360 / 144, 1);
		}

		// A country view draws the chosen country and its neighbours from the sprite.
		const focus = page.locator('use.cmdMapLand--focus');
		await expect(focus).toHaveCount(1);
		expect((await focus.boundingBox()).width, 'country outline drawn').toBeGreaterThan(100);
		const land = await page.locator('use.cmdMapLand--country').evaluateAll(uses => uses.map(u => {
			const style = getComputedStyle(u);
			return { focus: u.classList.contains('cmdMapLand--focus'), fill: style.fill, stroke: style.stroke };
		}));
		expect(land.length, 'neighbours drawn').toBeGreaterThan(2);
		expect(land.find(l => l.focus).fill, 'chosen country stands out').not.toBe(land.find(l => !l.focus).fill);
		expect(land[0].stroke, 'borders drawn').not.toBe('none');

		// A linked pin shows that it is a link.
		const pin = page.locator('.cmdMap a').first();
		await pin.hover();
		await expect(pin.locator('circle')).not.toHaveCSS('stroke-width', '0px');

		const path = process.env.UPDATE_THEME_SCREENSHOTS === '1'
			? resolve(root, `tests/images/${name}-theme-command.png`) : info.outputPath(`${name}-theme-command.png`);
		mkdirSync(dirname(path), { recursive: true });
		await page.screenshot({ path, fullPage: true });
		await info.attach(`${name}-theme-command`, { path, contentType: 'image/png' });
	});
}

test('sentinel takes the severity colours from its theme tokens', async ({ page }) => {
	test.skip(!themes.some(({ theme }) => theme === 'sentinel'), 'the core Sentinel theme is not installed');
	await loadTheme(page, 'sentinel');

	await expect(page.locator('.cmdMapPin--down circle').first()).toHaveCSS('fill', 'rgb(248, 113, 113)');
	await expect(page.locator('.cmdMapPin--up circle').first()).toHaveCSS('fill', 'rgb(74, 222, 128)');
	await expect(page.locator('.cmdMapPin--warn circle').first()).toHaveCSS('fill', 'rgb(251, 191, 36)');
	await expect(page.locator('.ccCardHeader.color_red').first()).toHaveCSS('box-shadow', 'rgb(248, 113, 113) 3px 0px 0px 0px inset');
	await expect(page.locator('.ccCardHeader.color_grey').first()).toHaveCSS('box-shadow', 'rgb(154, 167, 184) 3px 0px 0px 0px inset');
	await expect(page.locator('.grid_item').first()).toHaveCSS('border-radius', '10px');

	// the header intropage prints for a panel whose data row is missing
	await page.locator('#panel_container').evaluate(list => list.insertAdjacentHTML('beforeend',
		'<li class="grid_item"><div class="panel_header color_grey">Missing panel</div></li>'));
	await expect(page.locator('.panel_header')).toHaveCSS('height', '22px');
});

test('emerald panel titlebars keep the core Emerald titlebar height and white text on red', async ({ page }) => {
	await loadTheme(page, 'emerald');

	// the header intropage prints for a panel whose data row is missing
	await page.locator('#panel_container').evaluate(list => list.insertAdjacentHTML('beforeend',
		'<li class="grid_item"><div class="panel_header color_red">Missing panel</div></li>'));
	await expect(page.locator('.panel_header')).toHaveCSS('height', '28px');
	await expect(page.locator('.panel_header')).toHaveCSS('color', 'rgb(255, 255, 255)');
});