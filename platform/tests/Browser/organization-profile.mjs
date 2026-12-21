// D-143 browser check: the owner fills in the bar's details and logo, and the receipt prints them. THROWAWAY database only.
//   node tests/Browser/organization-profile.mjs http://localhost:8001 [screenshot folder]
import { chromium } from '@playwright/test';
import { AxeBuilder } from '@axe-core/playwright';

const BASE = process.argv[2] || 'http://localhost:8001';
const SHOTS = process.argv[3];
let failed = 0;
const check = (name, ok, detail = '') => { console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}${ok ? '' : `  ${detail}`}`); if (!ok) failed += 1; };
const browser = await chromium.launch();
const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
const errors = [];
page.on('pageerror', (e) => errors.push(String(e)));
page.on('console', (m) => { if (m.type() === 'error' && !/status of 422/.test(m.text())) errors.push(m.text()); });
await page.goto(`${BASE}/login`);
await page.fill('[name="login"]', 'lp_owner'); // the sample bar of landing-seed.php
await page.fill('[name="password"]', 'Browser-Test-1');
await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login')), page.click('button[type="submit"]')]);

const open = async () => { await page.goto(`${BASE}/admin/organization`); await page.waitForFunction(() => document.querySelector('#org-name')?.value); };
await open();
await page.fill('#org-tin', '123');
await page.getByRole('button', { name: 'Save details' }).click();
await page.locator('#org-tin-error').waitFor();
check('a wrong TIN is explained at its field', (await page.locator('#org-tin-error').textContent()) === 'A TIN has 9 digits.');
const values = { tin: '100200300', phone: '+250 788 000 000', email: 'hello@yourbar.test', address: 'KG 7 Ave, Kimihurura, Kigali', 'receipt-note': 'Murakoze! See you soon.' };
for (const [id, value] of Object.entries(values)) await page.fill(`#org-${id}`, value);
await page.getByRole('button', { name: 'Save details' }).click();
await page.getByText('Business details saved.').waitFor();

const picture = await page.evaluate(() => {
    const c = Object.assign(document.createElement('canvas'), { width: 600, height: 240 });
    const g = c.getContext('2d');
    g.fillStyle = '#0f5132'; g.fillRect(0, 0, 600, 240);
    g.fillStyle = '#ffffff'; g.font = 'bold 110px serif'; g.textAlign = 'center'; g.fillText('YOUR BAR', 300, 155);
    return c.toDataURL('image/png').split(',')[1];
});
await page.setInputFiles('#org-logo-file', { name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('not a picture') });
await page.locator('[data-org-logo-error]').waitFor();
check('a file that is no picture is refused with a reason', (await page.locator('[data-org-logo-error]').textContent()).includes('PNG, JPG or WebP'));
await page.setInputFiles('#org-logo-file', { name: 'logo.png', mimeType: 'image/png', buffer: Buffer.from(picture, 'base64') });
await page.getByText('Logo saved.').waitFor();
await open();
check('details and logo are there after a reload', (await page.inputValue('#org-phone')) === values.phone && await page.locator('[data-org-logo-image]').isVisible());
for (const width of [320, 768, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    check(`no overflow at ${width}px`, await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth));
}
const axe = (await new AxeBuilder({ page }).analyze()).violations.filter((v) => ['serious', 'critical'].includes(v.impact));
check('no serious accessibility finding', axe.length === 0, axe.map((v) => v.id).join());
if (SHOTS) await page.screenshot({ path: `${SHOTS}/profile-form.png`, fullPage: true });

const sale = await page.evaluate(() => fetch('/api/v1/sales', { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((j) => j.data[0].id));
await page.setViewportSize({ width: 560, height: 900 });
await page.goto(`${BASE}/sales/${sale}/receipt`, { waitUntil: 'networkidle' });
const text = await page.locator('main').innerText();
check('the receipt prints contacts, TIN and message', [values.address, values.phone, 'TIN 100200300', values['receipt-note']].every((v) => text.includes(v)), text.slice(0, 300));
check('the receipt prints the logo', await page.locator('.ub-print__logo').evaluate((i) => i.naturalWidth === 480));
if (SHOTS) await page.screenshot({ path: `${SHOTS}/profile-receipt.png`, fullPage: true });
check('no page errors', errors.length === 0, errors[0]);
await browser.close();
console.log(failed ? `${failed} failed` : 'All passed');
process.exit(failed ? 1 : 0);
