// D-142: writes the ServeGrid brand files from the mark in components/ui/logo.blade.php (one source): the SVG mark, the
// logo as PNG for light and dark backgrounds, the PWA icons and favicon.ico.
//
//   node tests/Browser/brand-assets.mjs
import { chromium } from '@playwright/test';
import { mkdirSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const ROOT = fileURLToPath(new URL('../../', import.meta.url));
const PUBLIC = `${ROOT}public`;
mkdirSync(`${PUBLIC}/brand`, { recursive: true });
const blade = readFileSync(`${ROOT}resources/views/components/ui/logo.blade.php`, 'utf8');
const [top, bottom] = [...blade.matchAll(/<path d="([^"]+)"/g)].map((m) => m[1]);
const r = blade.match(/<circle [^>]*r="([\d.]+)"/)[1];
const [VIOLET, VIOLET_DARK, ORANGE, INK] = ['#6a4ae6', '#a78bfa', '#ff9a3c', '#1f1d2b']; // tokens.css
const shapes = (piece, table) => `<g fill="${piece}"><path d="${top}"/><path d="${bottom}"/></g><circle cx="18" cy="18" r="${r}" fill="${table}"/>`;
const mark = (piece, table) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 36 36">${shapes(piece, table)}</svg>\n`;
// The icon: white mark on violet. `share` is how much of the tile the mark fills (a mask may cut the outer 10%).
const tile = (share, radius) => {
    const scale = share;
    const move = 18 * (1 - scale);
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 36 36"><rect width="36" height="36" rx="${radius}" fill="${VIOLET}"/><g transform="translate(${move} ${move}) scale(${scale})">${shapes('#ffffff', ORANGE)}</g></svg>\n`;
};
writeFileSync(`${PUBLIC}/brand/servegrid-mark.svg`, tile(0.72, 8));
writeFileSync(`${PUBLIC}/brand/servegrid-mark-color.svg`, mark(VIOLET, ORANGE));

const browser = await chromium.launch();
const page = await browser.newPage();
async function png(html, width, height) {
    await page.setViewportSize({ width, height });
    await page.setContent(`<style>html,body{margin:0;background:transparent}svg{display:block}</style>${html}`);
    await page.evaluate(() => document.fonts.ready);
    return page.screenshot({ omitBackground: true });
}
const icon = (svg, size) => png(svg.replace('<svg ', `<svg width="${size}" height="${size}" `), size, size);
writeFileSync(`${PUBLIC}/icons/icon-192.png`, await icon(tile(0.72, 8), 192));
writeFileSync(`${PUBLIC}/icons/icon-512.png`, await icon(tile(0.72, 8), 512));
writeFileSync(`${PUBLIC}/icons/icon-512-maskable.png`, await icon(tile(0.58, 0), 512));

// favicon.ico: PNG images inside the ICO container.
const sizes = [16, 32, 48];
const images = [];
for (const size of sizes) images.push(await icon(tile(0.78, 7), size));
const head = Buffer.alloc(6 + 16 * sizes.length);
head.writeUInt16LE(1, 2);
head.writeUInt16LE(sizes.length, 4);
let offset = head.length;
sizes.forEach((size, i) => {
    const at = 6 + 16 * i;
    head.writeUInt8(size, at);
    head.writeUInt8(size, at + 1);
    head.writeUInt16LE(1, at + 4);
    head.writeUInt16LE(32, at + 6);
    head.writeUInt32LE(images[i].length, at + 8);
    head.writeUInt32LE(offset, at + 12);
    offset += images[i].length;
});
writeFileSync(`${PUBLIC}/favicon.ico`, Buffer.concat([head, ...images]));

// The logo with its word, in the app's own font.
const font = readdirSync(`${PUBLIC}/build/assets`).find((f) => /^inter-latin-(wght|\d|standard|variable|[A-Za-z0-9_-]+)[^/]*\.woff2$/.test(f) && !/latin-ext/.test(f));
const face = font ? `@font-face{font-family:B;font-weight:100 900;src:url(data:font/woff2;base64,${readFileSync(`${PUBLIC}/build/assets/${font}`).toString('base64')})}` : '';
if (!font) console.log('Inter not found: run npm run build first');
for (const [name, piece, ink] of [['light', VIOLET, INK], ['dark', VIOLET_DARK, '#ffffff']]) {
    const html = `<style>${face}.l{display:flex;align-items:center;gap:32px;padding:24px;font:700 112px B;letter-spacing:-.02em;color:${ink}}</style><div class="l">${mark(piece, ORANGE).replace('<svg ', '<svg width="144" height="144" ')}ServeGrid</div>`;
    writeFileSync(`${PUBLIC}/brand/servegrid-logo-${name}.png`, await png(html, 800, 192));
}
await browser.close();
console.log('brand files written');
