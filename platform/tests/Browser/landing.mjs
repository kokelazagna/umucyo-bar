// D-123: the landing page and self sign-up in a real browser, against the THROWAWAY database only.
//   node tests/Browser/landing.mjs http://localhost:8001 [screenshot folder]
import { chromium } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

const BASE = process.argv[2] || 'http://localhost:8001';
const SHOTS = process.argv[3];
let failed = 0;
const check = (name, ok, detail = '') => { console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${ok ? '' : `  ${detail}`}`); if (!ok) failed += 1; };
const browser = await chromium.launch();

async function open(width, height, options = {}) {
    const context = await browser.newContext({ viewport: { width, height }, ...options });
    const page = await context.newPage();
    page.problems = [];
    page.on('console', (message) => message.type() === 'error' && page.problems.push(message.text()));
    page.on('pageerror', (error) => page.problems.push(String(error)));
    return page;
}

for (const width of [320, 375, 390, 768, 1024, 1280, 1440, 1920]) {
    for (const path of ['/', '/register']) {
        const page = await open(width, width < 768 ? 800 : 900);
        await page.goto(BASE + path, { waitUntil: 'networkidle' });
        const over = await page.evaluate(() => {
            const limit = document.documentElement.clientWidth + 1;
            return [...document.querySelectorAll('body *')].filter((e) => e.getBoundingClientRect().right > limit && !e.closest('.ub-visually-hidden')).map((e) => e.className || e.tagName).slice(0, 4);
        });
        check(`${path} fits ${width} px`, over.length === 0, over.join(', '));
        check(`${path} no console errors at ${width} px`, page.problems.length === 0, page.problems.join(' | '));
        if (SHOTS && path === '/register' && [320, 1280].includes(width)) await page.screenshot({ path: `${SHOTS}/register-${width}.png` });
        if (SHOTS && path === '/' && [390, 768, 1440].includes(width)) {
            for (const name of ['top', 'know', 'night-title', 'step3', 'step5', 'count-title', 'stock-title', 'who-title', 'price-title', 'faq-title', 'last-title']) {
                await page.evaluate((n) => {
                    if (n === 'top') return window.scrollTo(0, 0);
                    const target = n.startsWith('step') ? document.querySelector(`[data-lp-step="${n.slice(4)}"]`) : document.getElementById(n).closest('section');
                    const box = target.getBoundingClientRect();
                    window.scrollTo(0, window.scrollY + box.top + (n.startsWith('step') && window.innerWidth >= 1024 ? box.height / 2 - window.innerHeight / 2 : -68));
                }, name);
                await page.waitForTimeout(1100);
                await page.screenshot({ path: `${SHOTS}/${width}-${name}.jpg`, type: 'jpeg', quality: 70 });
            }
        }
        await page.context().close();
    }
}

for (const [path, scheme] of [['/', 'light'], ['/', 'dark'], ['/register', 'light'], ['/register', 'dark'], ['/login', 'light']]) {
    const page = await open(1280, 900, { colorScheme: scheme, reducedMotion: 'reduce' });
    await page.goto(BASE + path, { waitUntil: 'networkidle' });
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    check(`${path} (${scheme}) has no accessibility errors`, violations.length === 0, violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target).slice(0, 4)}`).join(' | '));
    await page.context().close();
}

const page = await open(1280, 900);
await page.goto(BASE, { waitUntil: 'networkidle' });
for (const [typed, answer] of [['365500', 'It matches'], ['360000', '5,500 RWF short'], ['366000', '500 RWF too much'], ['', 'Type an amount']]) {
    await page.fill('#lp-counted', typed);
    await page.waitForTimeout(600);
    const text = await page.textContent('[data-lp-answer]');
    check(`cash count "${typed}"`, text.includes(answer), text);
}
for (let i = 0; i < 6; i += 1) {
    await page.evaluate((n) => document.querySelector(`[data-lp-step="${n}"]`).scrollIntoView({ block: 'center' }), i);
    await page.waitForTimeout(250);
    const on = await page.evaluate(() => [...document.querySelectorAll('.lp-stage img')].findIndex((e) => e.classList.contains('is-on')));
    check(`story step ${i + 1} shows its screen`, on === i, String(on));
}
await page.click('.lp-hero .lp-btn:has-text("Start free trial")');
await page.waitForURL('**/register');
await page.click('button[type="submit"]');
await page.waitForSelector('[aria-invalid="true"]', { timeout: 8000 }).catch(() => {});
check('empty form shows field errors', await page.locator('[aria-invalid="true"]').count() >= 4);

const stamp = Date.now().toString(36);
await page.fill('[name="bar_name"]', `Test Bar ${stamp}`);
await page.fill('[name="full_name"]', 'Test Owner');
await page.fill('[name="phone"]', '0788000000');
await page.fill('[name="email"]', `owner-${stamp}@example.test`);
await page.fill('[name="password"]', 'Browser-Test-1');
await page.click('button[type="submit"]');
await page.waitForURL(`${BASE}/`, { timeout: 15000 }).catch(() => {});
await page.waitForLoadState('networkidle');
const body = await page.textContent('body');
check('sign-up opens the new bar’s home', body.includes(`Test Bar ${stamp}`) && !body.includes('See the whole night clearly'), page.url());
check('home has no errors after sign-up', !page.problems.some((p) => !p.includes('422')), page.problems.join(' | '));
if (SHOTS) await page.screenshot({ path: `${SHOTS}/after.png` });

const plain = await open(1280, 900, { javaScriptEnabled: false });
await plain.goto(BASE);
check('story pictures show without JavaScript', await plain.locator('.lp-step__shot').first().isVisible());

await browser.close();
console.log(failed ? `${failed} failed` : 'All passed');
process.exit(failed ? 1 : 0);
