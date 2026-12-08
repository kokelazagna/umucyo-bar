import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// P-011: Vite + vanilla JS/CSS, no Tailwind. Assets are built only from F0 on.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/pages/pos.js', 'resources/js/pages/sales.js', 'resources/js/pages/tables.js', 'resources/js/pages/dashboard.js'],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
