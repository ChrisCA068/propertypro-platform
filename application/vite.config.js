import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    server: {
        host: 'localhost',
        cors: true,
    },
    build: {
        rollupOptions: {
            // Treat Inertia client as external so it isn’t bundled by Rolldown/Vite
            external: ['@inertiajs/inertia', '@inertiajs/inertia-vue3'],
        },
    },
    plugins: [
        laravel({
            input: 'resources/js/app.js',
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
});
