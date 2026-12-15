// D-123: the product pictures of the landing page, taken from the sample bar (landing-seed.php) on the THROWAWAY
// database. Writes WebP files (encoded by the browser) to public/landing.
//
//   node tests/Browser/landing-shots.mjs http://localhost:8001
import { chromium } from '@playwright/test';
import { mkdirSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const BASE = process.argv[2] || 'http://localhost:8001';
const OUT = fileURLToPath(new URL('../../public/landing', import.meta.url));
mkdirSync(OUT, { recursive: true });
const browser = await chromium.launch();

async function as(username, options) {
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, deviceScaleFactor: 1.5, reducedMotion: 'reduce', ...options });
    const page = await context.newPage();
    await page.goto(`${BASE}/login`);
    await page.fill('[name="login"]', username);
    await page.fill('[name="password"]', 'Browser-Test-1');
    await Promise.all([page.waitForURL((url) => !url.pathname.startsWith('/login')), page.click('button[type="submit"]')]);
    await page.waitForLoadState('networkidle');
    return page;
}
const encoder = await (await browser.newContext()).newPage();
// The menu and the top bar are cut away, so the part that matters is readable on a phone.
const CONTENT = { x: 240, y: 60, width: 1040, height: 700 };
async function shot(page, name, clip) {
    await page.waitForTimeout(600);
    const png = (await page.screenshot(clip ? { clip } : {})).toString('base64');
    const webp = await encoder.evaluate(async (data) => {
        const image = new Image();
        image.src = `data:image/png;base64,${data}`;
        await image.decode();
        const canvas = document.createElement('canvas');
        canvas.width = image.width;
        canvas.height = image.height;
        canvas.getContext('2d').drawImage(image, 0, 0);
        return canvas.toDataURL('image/webp', 0.8).split(',')[1];
    }, png);
    writeFileSync(`${OUT}/${name}.webp`, Buffer.from(webp, 'base64'));
    console.log(name, Math.round(webp.length * 0.75 / 1024), 'KB');
}

// Every picture in both themes; the page shows the one that fits (D-127).
for (const scheme of ['light', 'dark']) {
    const owner = await as('lp_owner', { colorScheme: scheme, viewport: { width: 1440, height: 900 } });
    const name = (n) => `${n}-${scheme}`;
    await owner.goto(`${BASE}/tables`, { waitUntil: 'networkidle' });
    await shot(owner, name('floor'));
    await owner.locator('a[href*="/tables/tabs/"]').first().click();
    await owner.waitForLoadState('networkidle');
    await owner.setViewportSize({ width: 1280, height: 760 });
    await shot(owner, name('tab'), CONTENT);

    await owner.setViewportSize({ width: 1280, height: 1060 });
    await owner.goto(`${BASE}/`, { waitUntil: 'networkidle' });
    await owner.getByRole('button', { name: 'Yesterday' }).click();
    await owner.waitForTimeout(2500);
    await shot(owner, name('morning'), { ...CONTENT, y: 356 });
    await owner.goto(`${BASE}/inventory`, { waitUntil: 'networkidle' });
    await owner.locator('input[type="search"], [name="q"], [name="search"]').first().fill('cl');
    await owner.waitForResponse((r) => r.url().includes('=cl')).catch(() => {});
    await owner.evaluate(() => document.activeElement.blur());
    await owner.waitForTimeout(1500);
    await shot(owner, name('stock'), { ...CONTENT, y: 220 });
    await owner.context().close();

    const waiter = await as('lp_claudine', { colorScheme: scheme, viewport: { width: 390, height: 780 }, deviceScaleFactor: 2, hasTouch: true, isMobile: true });
    await waiter.goto(`${BASE}/tables/order`, { waitUntil: 'networkidle' });
    await shot(waiter, name('order'));
    await waiter.context().close();
}
await browser.close();
