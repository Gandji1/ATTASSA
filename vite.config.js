import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    build: {
        rollupOptions: {
            output: {
                manualChunks: {
                    alpine:  ['alpinejs','@alpinejs/persist','@alpinejs/collapse','@alpinejs/focus','@alpinejs/intersect','@alpinejs/morph'],
                    echo:    ['laravel-echo','pusher-js'],
                    swiper:  ['swiper'],
                    waves:   ['wavesurfer.js'],
                },
            },
        },
        chunkSizeWarningLimit: 1000,
    },
    resolve: {
        alias: { '@': '/resources/js' },
    },
    server: {
        host: '0.0.0.0',
    },
});
