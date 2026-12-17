import { createHash } from 'node:crypto';
import { readFileSync, writeFileSync } from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// F7: writes public/sw.js from resources/js/offline/sw.js with a version and the built files to keep on the
// device. Left out: the platform console, the landing page and font files for other scripts than Latin.
const offlineWorker = () => ({
    name: 'umucyo-offline-worker',
    apply: 'build',
    writeBundle(_, bundle) {
        const files = Object.keys(bundle).filter((f) => /\.(js|css|woff2)$/.test(f) && !/\/(platform|landing)-|inter-(cyrillic|greek|vietnamese)/.test(f)).sort();
        const source = readFileSync('resources/js/offline/sw.js', 'utf8');
        const version = createHash('sha256').update(source + files.join()).digest('hex').slice(0, 12);
        writeFileSync('public/sw.js', source.replace('__VERSION__', version).replace('__ASSETS__', JSON.stringify(files.map((f) => `/build/${f}`))));
    },
});

// P-011: Vite + vanilla JS/CSS, no Tailwind. Assets are built only from F0 on.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/pages/pos.js', 'resources/js/pages/sales.js', 'resources/js/pages/tables.js', 'resources/js/pages/dashboard.js', 'resources/js/pages/products.js', 'resources/js/pages/suppliers.js', 'resources/js/pages/inventory.js', 'resources/js/pages/purchases.js', 'resources/js/pages/cash.js', 'resources/js/pages/expenses.js', 'resources/js/pages/customers.js', 'resources/js/pages/reports.js', 'resources/js/pages/admin.js', 'resources/js/pages/platform.js', 'resources/js/pages/my-orders.js', 'resources/js/pages/floor-setup.js', 'resources/js/pages/table-order.js', 'resources/js/pages/platform-console.js', 'resources/js/pages/platform-billing.js', 'resources/js/pages/platform-account.js', 'resources/css/landing.css', 'resources/js/pages/landing.js'],
            refresh: true,
        }),
        offlineWorker(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
