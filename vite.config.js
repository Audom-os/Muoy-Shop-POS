import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({ input: 'resources/js/app.js', refresh: true }),
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
        tailwindcss(),
    ],
    // Watch only the code. Following the thousands of files in vendor and uploads kept
    // this process busy all the time and made the shop itself stall.
    server: { watch: { ignored: ['vendor', 'storage', 'database', 'public', 'bootstrap', 'tests'].map((dir) => `**/${dir}/**`) } },
});
