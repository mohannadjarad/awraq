import { defineConfig, lazyPlugins } from 'vite-plus';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Cairo', {
                    alias: 'arabic',
                    weights: [400, 500, 600, 700, 800],
                    subsets: ['arabic', 'latin'],
                    preload: false,
                }),
                bunny('Instrument Sans', {
                    alias: 'instrument',
                    weights: [400, 500, 600],
                    subsets: ['latin'],
                    preload: false,
                }),
            ],
        }),
        tailwindcss(),
    ]),
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
