// D-123: the landing page and self sign-up in a real browser, against the THROWAWAY database only.
//   node tests/Browser/landing.mjs http://localhost:8001 [screenshot folder]
import { chromium } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { signUpCode } from './sign-up-code.mjs';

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
    for (const path of ['/', '/register', '/privacy', '/terms']) {
        const page = await open(width, width < 768 ? 800 : 900);
        await page.goto(BASE + path, { waitUntil: 'networkidle' });
        const over = await page.evaluate(() => {
            const limit = document.documentElement.clientWidth + 1;
            return [...document.querySelectorAll('body *')].filter((e) => e.getBoundingClientRect().right > limit && !e.closest('.ub-visually-hidden, .lp-table-wrap')).map((e) => e.className || e.tagName).slice(0, 4);
        });
        const sideways = await page.evaluate(() => { window.scrollTo(500, 0); const x = window.scrollX; window.scrollTo(0, 0); return x; });
        check(`${path} fits ${width} px`, over.length === 0 && sideways === 0, `${over.join(', ')} sideways ${sideways}`);
        check(`${path} no console errors at ${width} px`, page.problems.length === 0, page.problems.join(' | '));
        if (SHOTS && path === '/register' && [320, 1280].includes(width)) await page.screenshot({ path: `${SHOTS}/register-${width}.png` });
        if (SHOTS && path === '/' && [390, 768, 1440].includes(width)) {
            for (const scheme of ['light', 'dark']) {
                await page.evaluate((t) => { document.documentElement.dataset.theme = t; }, scheme);
                for (let y = 0, h = await page.evaluate(() => document.body.scrollHeight); y < h; y += 600) { await page.evaluate((to) => window.scrollTo(0, to), y); await page.waitForTimeout(80); }
                await page.evaluate(() => window.scrollTo(0, 0));
                await page.waitForTimeout(300);
                await page.screenshot({ path: `${SHOTS}/${width}-${scheme}.jpg`, type: 'jpeg', quality: 70, fullPage: true });
            }
        }
        if (SHOTS && path === '/privacy' && [390, 1280].includes(width)) await page.screenshot({ path: `${SHOTS}/privacy-${width}.png`, fullPage: width === 390 });
        await page.context().close();
    }
}

for (const [path, scheme] of [['/', 'light'], ['/', 'dark'], ['/register', 'light'], ['/register', 'dark'], ['/login', 'light'], ['/login', 'dark'], ['/privacy', 'light'], ['/privacy', 'dark'], ['/terms', 'light'], ['/terms', 'dark']]) {
    const page = await open(1280, 900, { colorScheme: scheme, reducedMotion: 'reduce' });
    await page.addInitScript((t) => localStorage.setItem('ub-theme', t), scheme);
    await page.goto(BASE + path, { waitUntil: 'networkidle' });
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    check(`${path} (${scheme}) has no accessibility errors`, violations.length === 0, violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target).slice(0, 4)}`).join(' | '));
    await page.context().close();
}

const page = await open(1280, 900);
await page.goto(BASE, { waitUntil: 'networkidle' });
for (const [typed, answer] of [['365500', 'The count matches'], ['360000', '5,500 RWF short'], ['366000', '500 RWF too much'], ['', 'The difference appears']]) {
    await page.fill('#lp-counted', typed);
    await page.waitForTimeout(600);
    const text = await page.textContent('[data-lp-answer]');
    check(`cash count "${typed}"`, text.includes(answer), text);
}
const shown = () => page.evaluate(() => [...document.querySelectorAll('.lp-shot')].filter((e) => getComputedStyle(e).display !== 'none').map((e) => (e.src.includes('-dark.') ? 'dark' : 'light')));
check('light theme: only light pictures', new Set(await shown()).size === 1 && (await shown())[0] === 'light');
await page.click('.lp-top [aria-haspopup]');
await page.click('[data-ub-theme-set="dark"]');
check('dark theme: only dark pictures', new Set(await shown()).size === 1 && (await shown())[0] === 'dark');
await page.reload({ waitUntil: 'networkidle' });
check('the theme is remembered', await page.evaluate(() => document.documentElement.dataset.theme) === 'dark');
check('no gradient anywhere on the page', await page.evaluate(() => [...document.querySelectorAll('body, body *')].every((e) => !getComputedStyle(e).backgroundImage.includes('gradient'))));
await page.click('.lp-hero a:has-text("Start free trial")');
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
await page.waitForFunction(() => document.querySelector('#accept-terms').getAttribute('aria-invalid') === 'true', null, { timeout: 8000 }).catch(() => {});
const refusal = await page.locator('#accept-terms-error').textContent().catch(() => '');
check('sign-up without accepting the terms is refused next to the box', refusal.includes('Accept the terms') && page.url().endsWith('/register'), refusal);
if (SHOTS) await page.screenshot({ path: `${SHOTS}/register-refused.png`, fullPage: true });
const [termsTab] = await Promise.all([page.context().waitForEvent('page'), page.click('label[for="accept-terms"] a[href$="/terms"]')]);
await termsTab.waitForLoadState();
check('the terms open in a new tab and the form keeps its text', (await termsTab.textContent('h1')) === 'Terms of service' && (await page.inputValue('[name="full_name"]')) === 'Test Owner' && !(await page.isChecked('#accept-terms')));
await termsTab.close();
await page.focus('#accept-terms');
await page.keyboard.press('Space');
await page.click('button[type="submit"]');
await page.waitForURL('**/register/confirm');
const address = `owner-${stamp}@example.test`;
check('the code page names the address', (await page.textContent('main')).includes(address));
for (const scheme of ['light', 'dark']) {
    await page.evaluate((t) => { document.documentElement.dataset.theme = t; }, scheme);
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    check(`/register/confirm (${scheme}) has no accessibility errors`, violations.length === 0, violations.map((v) => v.id).join(' | '));
}
for (const width of [320, 375, 390, 768, 1024, 1440, 1920, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    check(`/register/confirm fits ${width} px`, await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth));
    if (SHOTS && [390, 1280].includes(width)) await page.screenshot({ path: `${SHOTS}/confirm-${width}.png` });
}
const first = signUpCode(address);
await page.fill('[name="code"]', first === '000000' ? '111111' : '000000');
await page.keyboard.press('Enter');
await page.waitForSelector('#f-code-error');
check('a wrong code is refused next to the field', (await page.textContent('#f-code-error')).includes('not right'));
await page.click('button:has-text("Send a new code")');
await page.waitForSelector('.ub-toast');
check('a new code is sent', /^\d{6}$/.test(signUpCode(address)));
await page.goto(`${BASE}/register`, { waitUntil: 'networkidle' });
check('going back keeps what was typed, without the password', (await page.inputValue('[name="email"]')) === address && (await page.inputValue('[name="password"]')) === '');
await page.goto(`${BASE}/register/confirm`, { waitUntil: 'networkidle' });
const code = signUpCode(address);
await page.fill('[name="code"]', `${code.slice(0, 3)} ${code.slice(3)}`);
await page.click('button[type="submit"]');
await page.waitForURL(`${BASE}/`, { timeout: 15000 }).catch(() => {});
await page.waitForLoadState('networkidle');
const body = await page.textContent('body');
check('sign-up opens the new bar’s home', body.includes(`Test Bar ${stamp}`) && !body.includes('Run Your Hospitality Business Smarter'), page.url());
check('home has no errors after sign-up', !page.problems.some((p) => !p.includes('422')), page.problems.join(' | '));
if (SHOTS) await page.screenshot({ path: `${SHOTS}/after.png` });

const plain = await open(1280, 900, { javaScriptEnabled: false });
await plain.goto(BASE);
check('the page reads without JavaScript', await plain.locator('.lp-shot--light').first().isVisible());

await browser.close();
console.log(failed ? `${failed} failed` : 'All passed');
process.exit(failed ? 1 : 0);
