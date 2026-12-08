// F0 browser review (acceptance criteria 5, 6, 7): axe (WCAG 2.2 AA tags), horizontal overflow,
// console/CSP errors and no theme flash, at 8 widths x 2 themes, on /_ui and /_ui/reference.
// Run against a local server:  node tests/Browser/f0-review.mjs http://localhost:8000 [screenshot-dir]
import { chromium } from '@playwright/test';
import { AxeBuilder } from '@axe-core/playwright';
import { mkdirSync, writeFileSync } from 'node:fs';

const BASE = process.argv[2] || 'http://localhost:8000';
const SHOTS = process.argv[3] || null;
const WIDTHS = [320, 375, 390, 768, 1024, 1280, 1440, 1920];
const THEMES = ['light', 'dark'];
const PAGES = { components: '/_ui', reference: '/_ui/reference' };
const SHOT_WIDTHS = new Set([375, 768, 1440]);

const browser = await chromium.launch();
const results = [];
let failed = false;
if (SHOTS) mkdirSync(SHOTS, { recursive: true });

for (const [pageName, path] of Object.entries(PAGES)) {
    for (const theme of THEMES) {
        for (const width of WIDTHS) {
            const context = await browser.newContext({ viewport: { width, height: 900 }, colorScheme: theme });
            await context.addInitScript((t) => localStorage.setItem('ub-theme', t), theme);
            const page = await context.newPage();
            const errors = [];
            page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
            page.on('pageerror', (e) => errors.push(String(e)));
            await page.goto(BASE + path, { waitUntil: 'networkidle' });

            const firstPaintTheme = await page.evaluate(() => document.documentElement.dataset.theme);
            const overflow = await page.evaluate(() => {
                const w = document.documentElement.clientWidth;
                const offenders = [...document.querySelectorAll('body *')].filter((el) => {
                    const r = el.getBoundingClientRect();
                    if (r.width === 0 || r.right <= w + 1) return false;
                    // Allowed: elements inside their own scroll container, hidden or off-canvas UI.
                    return !el.closest('.ub-table-wrap, .ub-chips, .ub-tabs__list, .ub-visually-hidden, dialog:not([open]), .ub-sidebar, [hidden]');
                }).slice(0, 5).map((el) => `${el.tagName.toLowerCase()}.${[...el.classList].join('.')}`);
                return { scrollWidth: document.documentElement.scrollWidth, width: w, offenders };
            });
            const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
            const serious = axe.violations.filter((v) => ['serious', 'critical'].includes(v.impact));

            const ok = firstPaintTheme === theme && overflow.scrollWidth <= overflow.width && overflow.offenders.length === 0
                && serious.length === 0 && errors.length === 0;
            failed ||= !ok;
            results.push({
                page: pageName, theme, width, ok, firstPaintTheme,
                scrollWidth: overflow.scrollWidth, offenders: overflow.offenders,
                axe: { violations: axe.violations.map((v) => `${v.impact}: ${v.id} (${v.nodes.length})`) },
                errors,
            });
            if (SHOTS && SHOT_WIDTHS.has(width)) {
                await page.screenshot({ path: `${SHOTS}/${pageName}-${width}-${theme}.jpg`, type: 'jpeg', quality: 70 });
            }
            await context.close();
        }
    }
}
await browser.close();

for (const r of results) {
    console.log(`${r.ok ? 'PASS' : 'FAIL'} ${r.page.padEnd(10)} ${r.theme.padEnd(5)} ${String(r.width).padStart(4)}px`
        + ` scroll=${r.scrollWidth} axe=[${r.axe.violations.join('; ')}]`
        + (r.offenders.length ? ` overflow=${r.offenders.join(',')}` : '') + (r.errors.length ? ` errors=${r.errors.length}: ${r.errors[0].slice(0, 160)}` : ''));
}
if (SHOTS) writeFileSync(`${SHOTS}/results.json`, JSON.stringify(results, null, 2));
console.log(`${results.filter((r) => r.ok).length}/${results.length} passed`);
process.exit(failed ? 1 : 0);
