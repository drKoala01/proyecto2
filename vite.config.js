import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
     base: '/inf513/grupo12sc/proyecto2/public/build/',
    plugins: [
        laravel({
            input: ['resources/js/app.js'],
            refresh: false,
        }),

        vue(),
    ],

    server: {
        watch: {
            ignored: [
                '**/storage/framework/**',
                '**/bootstrap/cache/**',
                '**/public/build/**',
            ],
        },
    },
});
