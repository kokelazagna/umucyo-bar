import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// P-011: Vite + vanilla JS/CSS, no Tailwind. Assets are built only from F0 on.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/pages/pos.js', 'resources/js/pages/sales.js', 'resources/js/pages/tables.js', 'resources/js/pages/dashboard.js', 'resources/js/pages/products.js', 'resources/js/pages/suppliers.js', 'resources/js/pages/inventory.js', 'resources/js/pages/purchases.js', 'resources/js/pages/cash.js', 'resources/js/pages/expenses.js', 'resources/js/pages/customers.js', 'resources/js/pages/reports.js', 'resources/js/pages/admin.js', 'resources/js/pages/platform.js', 'resources/js/pages/my-orders.js', 'resources/js/pages/floor-setup.js', 'resources/js/pages/table-order.js', 'resources/js/pages/platform-console.js', 'resources/js/pages/platform-billing.js', 'resources/js/pages/platform-account.js', 'resources/css/landing.css', 'resources/js/pages/landing.js'],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
