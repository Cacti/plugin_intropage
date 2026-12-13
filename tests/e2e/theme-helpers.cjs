/* Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later. */
'use strict';

/*
 * Helpers shared by the theme specs.
 */

/*
 * Contrast of an element's text (or, for an .inpa_sq square, its fill)
 * against every surface it can sit on: the element's ancestors composited over
 * white, with gradient stops sampled. Runs in the page through evaluate(), so
 * it must not use anything outside its own body.
 */
function elementContrast(element) {
	const square = element.classList.contains('inpa_sq');
	const rgba = (value) => {
		const parts = value.match(/[\d.]+/g).map(Number);
		// color-mix() computes to color(srgb r g b / a) with 0-1 channels
		const scale = value.startsWith('color(') ? 255 : 1;
		return [parts[0] * scale, parts[1] * scale, parts[2] * scale, parts[3] ?? 1];
	};
	const over = (fg, bg) => bg.map((v, i) => fg[i] * fg[3] + v * (1 - fg[3]));
	let surfaces = [[255, 255, 255]];
	const ancestors = [];
	for (let e = square ? element.parentElement : element; e; e = e.parentElement) ancestors.unshift(e);
	for (const e of ancestors) {
		const c = rgba(getComputedStyle(e).backgroundColor);
		surfaces = surfaces.map(bg => over(c, bg));
		// Sample stops and intermediate sRGB colors; raster textures use their fallback color.
		const image = getComputedStyle(e).backgroundImage;
		if (image.startsWith('linear-gradient(') || image.startsWith('-webkit-linear-gradient(')) {
			const stops = (image.match(/rgba?\([^)]+\)/g) || []).map(rgba);
			const samples = stops.flatMap((stop, index) => index === 0 ? [stop] :
				[.25, .5, .75, 1].map(t => stop.map((v, channel) => stops[index - 1][channel] * (1 - t) + v * t)));
			surfaces = surfaces.flatMap(bg => samples.map(stop => over(stop, bg)));
		}
	}
	const lum = (c) => c.slice(0, 3).map(v => {
		v /= 255;
		return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4;
	}).reduce((sum, v, i) => sum + v * [.2126, .7152, .0722][i], 0);
	const style = getComputedStyle(element), foreground = square ? style.backgroundColor : style.color;
	const color = rgba(foreground);
	return { id: element.id, foreground, ratio: Math.min(...surfaces.map(bg => {
		const fg = lum(over(color, bg)), surface = lum(bg);
		return (Math.max(fg, surface) + .05) / (Math.min(fg, surface) + .05);
	})) };
}

/* Midwinter reads its light or dark palette from attributes its script sets. */
async function preparePalette(page, palette) {
	if (!palette) return;
	await page.evaluate(palette => {
		document.documentElement.setAttribute('data-theme-color', palette);
		document.documentElement.setAttribute('data-theme-state', 'ready');
		document.documentElement.setAttribute('data-animations', 'off');
		document.body.style.backgroundColor = 'var(--background-content)';
	}, palette);
}

/*
 * Serves the plugin and the Cacti core to a fixture page under a fake host and
 * records CSS coverage for the changed-line gate. root is the plugin
 * directory and core the Cacti directory; plugin files are served under
 * plugin/. Call once at the top level of a spec.
 */
function serveFixtures(test, host, root, core) {
	const { resolve } = require('node:path');
	const { writeFileSync } = require('node:fs');

	test.beforeEach(async ({ page }) => {
		await page.coverage.startCSSCoverage({ resetOnNavigation: false });
		await page.route(`http://${host}/**`, route => {
			const name = new URL(route.request().url()).pathname.slice(1);
			if (name === 'blank') return route.fulfill({ contentType: 'text/html', body: '<!DOCTYPE html>' });
			const base = name.startsWith('plugin/') ? root : core;
			const path = resolve(base, name.startsWith('plugin/') ? name.slice(7) : name);
			if (!path.startsWith(base + '/')) return route.abort();
			return route.fulfill({ path });
		});
		await page.goto(`http://${host}/blank`);
	});

	test.afterEach(async ({ page }, info) => {
		const coverage = { js: [], css: await page.coverage.stopCSSCoverage() };
		writeFileSync(info.outputPath('changed-coverage.json'), JSON.stringify(coverage));
	});
}

/*
 * Adds a stylesheet served by serveFixtures(), skipping a file the Cacti
 * release under test does not ship.
 */
async function addServedCss(page, host, root, core, file) {
	const { existsSync } = require('node:fs');
	const { relative } = require('node:path');

	if (!existsSync(file)) return;
	const path = file.startsWith(root + '/') ? 'plugin/' + relative(root, file) : relative(core, file);
	await page.addStyleTag({ url: `http://${host}/` + path });
}

/*
 * Answers a fixture request for a Cacti core file (under /core/) or a plugin
 * file (under /plugin/), refusing paths outside either directory. Returns
 * null for any other request, which the spec answers itself.
 */
function routeSource(route, root, core) {
	const { resolve } = require('node:path');
	const name = new URL(route.request().url()).pathname;

	for (const [prefix, base] of [['/core/', core], ['/plugin/', root]]) {
		if (name.startsWith(prefix)) {
			const file = resolve(base, name.slice(prefix.length));
			return file.startsWith(base + '/') ? route.fulfill({ path: file }) : route.abort();
		}
	}

	return null;
}

module.exports = { addServedCss, elementContrast, preparePalette, routeSource, serveFixtures };
