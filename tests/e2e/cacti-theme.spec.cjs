/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';
const { test, expect } = require('@playwright/test');
const { existsSync, mkdirSync, readFileSync, writeFileSync } = require('node:fs');
const { dirname, relative, resolve } = require('node:path');
const root = resolve(__dirname, '../..');
const core = process.env.CACTI_ROOT || resolve(root, '../..');
const { elementContrast, preparePalette } = require('./theme-helpers.cjs');

// Emerald is new in Cacti core; until the checked-out Cacti ships it, check this plugin's emerald.css
// on the Deepness core sheets, which define the same --dp-* variables.
function coreTheme(theme) {
	return theme === 'emerald' && !existsSync(resolve(core, 'include/themes/emerald/main.css')) ? 'deepness' : theme;
}

const themes = ['cacti', 'carrot', 'dark', 'deepness', 'emerald', 'hollyberry', 'modern', 'paw', 'raspberry', 'sentinel', 'sunrise', 'paper-plane']
	// Sentinel is only checked against a Cacti that ships it
	.filter(theme => theme !== 'sentinel' || existsSync(resolve(core, 'include/themes/sentinel/main.css')))
	.map(theme => ({ theme }));
themes.push({ theme: 'midwinter', palette: 'dark' }, { theme: 'midwinter', palette: 'light' });

async function installCss(page, file) {
	const path = file.startsWith(root + '/') ? 'plugin/' + relative(root, file) : relative(core, file);
	await page.addStyleTag({ url: 'http://cacti-theme.test/' + path });
}

for (const { theme, palette } of themes) {
	test(`${theme}${palette ? ' ' + palette : ''} seeded dashboard displays measurements and opens alert details`, async ({ page }, info) => {
		await page.setViewportSize({ width: 1140, height: 520 });
		await page.setContent(readFileSync(resolve(root, 'tests/fixtures/Ui/cacti-theme.html'), 'utf8').replaceAll('Cacti theme', `${theme[0].toUpperCase() + theme.slice(1)} theme`));
		await preparePalette(page, palette);
		if (['sunrise', 'paper-plane'].includes(theme)) await page.locator('h1').evaluate(element => element.style.color = 'lightgrey');
		for (const file of [resolve(core, `include/themes/${coreTheme(theme)}/jquery-ui.css`), resolve(core, `include/themes/${coreTheme(theme)}/main.css`), resolve(core, 'include/fa/css/all.css'), resolve(root, 'css/cards.css'), resolve(root, 'css/common.css'), resolve(root, `css/${theme}.css`)]) {
			await installCss(page, file);
		}
		if (palette) await expect(page.locator('body')).toHaveCSS('opacity', '1');
		if (palette || ['sunrise', 'paper-plane'].includes(theme)) {
			for (const text of await page.locator('.panel_data p, .panel_data h4').all()) {
				expect.soft((await text.evaluate(elementContrast)).ratio, 'panel text').toBeGreaterThanOrEqual(4.5);
			}
		}
		await page.addScriptTag({ path: resolve(core, 'include/js/jquery.js') });
		await page.addScriptTag({ path: resolve(core, 'include/js/jquery-ui.js') });
		await page.evaluate(() => {
			document.getElementById('open-details').addEventListener('click', () => {
				window.jQuery('#overlay').dialog({
					modal: true, width: 850, title: 'Alert details',
					buttons: [{ text: 'Close', click() { window.jQuery(this).dialog('destroy'); } }],
				});
			});
		});
		await expect(page.getByRole('table', { name: 'Device response times' }).locator('tbody tr')).toHaveCount(4);
		await expect(page.getByText('1.8 ms', { exact: true })).toBeVisible();
		const capture = async name => {
			const path = process.env.UPDATE_THEME_SCREENSHOTS === '1'
				? resolve(root, `tests/images/${name}.png`) : info.outputPath(`${name}.png`);
			mkdirSync(dirname(path), { recursive: true });
			await page.screenshot({ path, fullPage: true });
			await info.attach(name, { path, contentType: 'image/png' });
		};
		await capture(`${theme}${palette ? '-' + palette : ''}-theme-dashboard`);
		await page.getByRole('button', { name: 'Open alert details' }).click();
		await expect(page.getByRole('dialog')).toBeVisible();
		if (theme === 'modern') await expect(page.locator('#overlay_detail .color_red_bubble')).toHaveCSS('color', 'rgb(198, 40, 40)');
		if (palette) await expect(page.locator('#overlay_detail .color_red_bubble')).toHaveCSS('color', palette === 'light' ? 'rgb(179, 38, 30)' : 'rgb(255, 107, 107)');
		await expect(page.getByRole('table', { name: 'Alert details' }).getByText(/branch-firewall-03/)).toBeVisible();
		await capture(`${theme}${palette ? '-' + palette : ''}-theme-status`);
		await page.locator('.ui-dialog-buttonpane').getByRole('button', { name: 'Close', exact: true }).click();
		await expect(page.getByRole('dialog')).toHaveCount(0);
	});
}

test.beforeEach(async ({ page }) => {
	await page.coverage.startCSSCoverage({ resetOnNavigation: false });
	await page.route('http://cacti-theme.test/**', route => {
		const name = new URL(route.request().url()).pathname.slice(1);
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

// The bundled css/card-widgets.css loads only on a Cacti without
// include/css/card-widgets.css, so the core-backed dashboard never applies it.
test('bundled card widget stylesheet lays out every chart widget', async ({ page }) => {
	await page.setContent(readFileSync(resolve(root, 'tests/fixtures/Ui/card-widgets.html'), 'utf8'));
	await installCss(page, resolve(root, 'css/card-widgets.css'));
	await expect(page.locator('.ccGauge')).toHaveCSS('display', 'flex');
	await expect(page.locator('.ccRing')).toHaveCSS('width', '96px');
	await expect(page.locator('.ccRing')).toHaveCSS('height', '96px');
	expect(await page.locator('.ccRing').evaluate(element => getComputedStyle(element, '::before').backgroundImage)).toContain('conic-gradient');
	await expect(page.locator('.ccDonutText')).toHaveCSS('position', 'absolute');
	await expect(page.locator('#series-line')).toHaveCSS('stroke', 'rgb(213, 94, 0)');
	await expect(page.locator('.ccColsBase')).toHaveCSS('stroke-width', '1px');
	expect(await page.locator('.ccWaffle').evaluate(element => getComputedStyle(element).gridTemplateColumns.split(' ').length)).toBe(10);
	await expect(page.locator('.ccTile .ccTileValue')).toHaveCSS('color', 'rgb(204, 0, 0)');
});

// Most Cacti cores do not ship the Sentinel theme, so check the plugin's
// Sentinel pill rules on their own against the Sentinel surface colour.
test('sentinel status pills stay legible and follow the theme tokens', async ({ page }) => {
	await page.setContent('<!DOCTYPE html><body style="background-color: #111a2b">' +
		'<span id="pill-enabled" class="intropage_status_pill enabled">Enabled</span>' +
		'<span id="pill-disabled" class="intropage_status_pill disabled">Disabled</span></body>');
	for (const file of ['css/common.css', 'css/sentinel.css']) await installCss(page, resolve(root, file));
	await expect(page.locator('#pill-enabled')).toHaveCSS('color', 'rgb(74, 222, 128)');
	await expect(page.locator('#pill-disabled')).toHaveCSS('color', 'rgb(154, 167, 184)');
	for (const pill of await page.locator('.intropage_status_pill').all()) {
		const contrast = await pill.evaluate(elementContrast);
		expect(contrast.ratio, contrast.id).toBeGreaterThanOrEqual(4.5);
	}
	await page.locator('body').evaluate(body => {
		body.style.setProperty('--sentinel-ok', '#22c55e');
		body.style.setProperty('--sentinel-text-muted', '#cbd5e1');
	});
	await expect(page.locator('#pill-enabled')).toHaveCSS('color', 'rgb(34, 197, 94)');
	await expect(page.locator('#pill-disabled')).toHaveCSS('color', 'rgb(203, 213, 225)');
});

// Inside a dialog, jQuery UI's .ui-widget-content .ui-state-default outranks
// the Deepness and Emerald flat input.ui-state-default rule, so the settings
// dialog restates it; the dialog's scrolling form must also clear its title.
for (const theme of ['deepness', 'emerald']) {
	test(`${theme} settings dialog scrolls its form and keeps the flat text boxes`, async ({ page }) => {
		await page.setViewportSize({ width: 900, height: 400 });
		await page.setContent('<!DOCTYPE html><body><input type="text" id="reference" class="ui-state-default ui-corner-all" value="Page">' +
			'<span id="accent" style="border: 1px solid var(--dp-accent)"></span>' +
			'<div id="intropage_settings_dialog"><form>' +
			Array.from({ length: 30 }, (_, i) => `<div class="formRow"><input type="text" id="name_${i + 1}" class="ui-state-default ui-corner-all" value="Dashboard ${i + 1}"></div>`).join('') +
			'</form></div></body>');
		for (const file of [resolve(core, `include/themes/${coreTheme(theme)}/jquery-ui.css`), resolve(core, `include/themes/${coreTheme(theme)}/main.css`), resolve(root, 'css/common.css'), resolve(root, `css/${theme}.css`)]) {
			await installCss(page, file);
		}
		await page.addScriptTag({ path: resolve(core, 'include/js/jquery.js') });
		await page.addScriptTag({ path: resolve(core, 'include/js/jquery-ui.js') });
		await page.evaluate(() => window.jQuery('#intropage_settings_dialog').dialog({ title: 'Dashboard Settings', width: 400, maxHeight: 300 }));

		const content = page.locator('#intropage_settings_dialog');
		await expect(content).toHaveCSS('overflow-y', 'auto');
		await expect(content).toHaveCSS('clear', 'both');
		expect(await content.evaluate(element => element.scrollHeight > element.clientHeight), 'form scrolls inside the dialog').toBe(true);
		const [box, title] = await Promise.all([content.boundingBox(), page.locator('.ui-dialog-titlebar').boundingBox()]);
		expect(box.y, 'form sits below the title').toBeGreaterThanOrEqual(title.y + title.height - 1);
		expect(box.width, 'form spans the dialog').toBeGreaterThan(300);

		const look = element => {
			const style = getComputedStyle(element);
			return [style.backgroundColor, style.backgroundImage, style.borderTopColor, style.color].join(' ');
		};
		// the dialog focuses the first text box when it opens, so check the second
		const input = page.locator('#name_2');
		expect(await input.evaluate(look)).toBe(await page.locator('#reference').evaluate(look));
		await input.focus();
		await expect(input).toHaveCSS('border-top-color', await page.locator('#accent').evaluate(element => getComputedStyle(element).borderTopColor));
	});
}

for (const palette of ['dark', 'light']) {
	test(`midwinter ${palette} breadcrumb is legible`, async ({ page }) => {
		await page.setContent('<!DOCTYPE html><div id="breadCrumbBar"><div id="navTitle"><div class="rubric"><a id="crumb" class="hyperLink" href="#">Console</a></div></div></div>' +
			'<div id="intropage_main"></div>');
		await preparePalette(page, palette);
		await installCss(page, resolve(core, 'include/themes/midwinter/main.css'));
		// Cacti 1.2.x Midwinter's pale link blue in both palettes, which the pinned core may not ship.
		await page.addStyleTag({ content: '.hyperLink { color: var(--text-color-highlight-a); } html[data-theme-color] { --text-color-highlight-a: hsl(202, 64%, 60%); }' });
		for (const file of [resolve(root, 'css/common.css'), resolve(root, 'css/midwinter.css')]) {
			await installCss(page, file);
		}
		await expect(page.locator('body')).toHaveCSS('opacity', '1');
		for (const element of await page.locator('#crumb').all()) {
			const contrast = await element.evaluate(elementContrast);
			expect(contrast.ratio, contrast.id).toBeGreaterThanOrEqual(4.5);
		}
	});
}

for (const { theme, palette } of themes) {
	for (const row of ['odd', 'even', '']) {
		test(`${theme}${palette ? ' ' + palette : ''} severity indicators contrast with titlebars and ${row || 'white'} rows`, async ({ page }) => {
			await page.setContent(`<!DOCTYPE html><div id="overlay_detail" class="${palette ? 'ui-widget-content' : ''}">` + ['green', 'red', 'yellow', 'grey'].map(color =>
				`<div class="cactiTableTitleRow"><div class="cactiTableTitle">Panel Details</div>` +
				`<div class="cactiTableButton"><i id="bubble-${color}" class="color_${color}_bubble">●</i></div></div>` +
				`<div${palette ? ' class="grid_item"' : theme === 'paper-plane' ? ' class="panel_data"' : ''}><table class="cactiTable"><tr class="${row}"><td><span id="square-${color}" class="inpa_sq color_${color}"></span>Device status</td></tr></table></div>`
			).join('') + '</div>' +
				// The Panel Library prints its pills in form_alternate_row rows,
				// which are always odd or, as it passes $light, even-alternate.
				(row ? `<table class="cactiTable"><tr class="${row === 'even' ? 'even-alternate' : row} tableRow selectable"><td>` +
				`<span id="pill-enabled" class="intropage_status_pill enabled">Enabled</span><span id="pill-disabled" class="intropage_status_pill disabled">Disabled</span>` +
				'</td></tr></table>' : ''));
			await preparePalette(page, palette);
			for (const file of [resolve(core, `include/themes/${coreTheme(theme)}/main.css`), resolve(root, 'css/common.css'), resolve(root, `css/${theme}.css`)]) {
				await installCss(page, file);
			}
			const indicators = [];
			for (const indicator of await page.locator('[id^="bubble-"], [id^="square-"]').all()) {
				indicators.push(await indicator.evaluate(elementContrast));
			}
			expect(indicators).toHaveLength(8);
			if (palette) expect(new Set(indicators.filter(item => item.id.startsWith('bubble-')).map(item => item.foreground)).size, 'distinct severity colors').toBe(4);
			for (const indicator of indicators) expect(indicator.ratio, indicator.id).toBeGreaterThanOrEqual(3);
			// The Enabled/Disabled status pills tint the row behind them, so their
			// label must stay legible against it on every theme.
			await expect(page.locator('.intropage_status_pill')).toHaveCount(row ? 2 : 0);
			for (const pill of await page.locator('.intropage_status_pill').all()) {
				const contrast = await pill.evaluate(elementContrast);
				expect(contrast.ratio, contrast.id).toBeGreaterThanOrEqual(4.5);
			}
		});
	}
}
