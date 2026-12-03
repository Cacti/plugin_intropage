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

module.exports = { elementContrast, preparePalette };
