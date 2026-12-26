import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import path from 'path';
import fs from 'fs';

/**
 * Turns each lang/*.json into a content-hashed classic script that sets
 * window.YAFFA.config.translations (manifest key "translations/<lang>.js"). template/master.blade.php
 * loads it with `defer` before app.js, so pages don't embed the translations and browsers cache them.
 */
function translations() {
    const langDir = path.resolve(import.meta.dirname, 'lang');
    const script = (lang) => {
        const json = JSON.stringify(
            JSON.parse(fs.readFileSync(`${langDir}/${lang}.json`, 'utf8')),
        );
        // JSON.parse of a string literal is faster for the browser to parse than an object literal
        return `window.YAFFA.config.translations=JSON.parse(${JSON.stringify(json)});\n`;
    };

    return {
        name: 'yaffa-translations',
        generateBundle() {
            for (const file of fs.readdirSync(langDir)) {
                if (!file.endsWith('.json')) continue;
                const lang = file.slice(0, -'.json'.length);
                this.emitFile({
                    type: 'asset',
                    name: `translations-${lang}.js`,
                    originalFileName: `translations/${lang}.js`,
                    source: script(lang),
                });
            }
        },
        configureServer(server) {
            server.middlewares.use((req, res, next) => {
                const lang = req.url.match(/^\/translations\/([\w-]+)\.js$/)?.[1];
                if (!lang || !fs.existsSync(`${langDir}/${lang}.json`)) {
                    return next();
                }
                res.setHeader('Content-Type', 'text/javascript');
                res.end(script(lang));
            });
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/js/app.js',
                'resources/sass/theme-modern.scss',
                'resources/sass/theme-classic.scss',
            ],
            refresh: true,
        }),
        translations(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
    resolve: {
        alias: [
            // Use the full build of Vue that includes the template compiler
            { find: 'vue', replacement: 'vue/dist/vue.esm-bundler.js' },
            // Define aliases for easier imports
            { find: '@', replacement: path.resolve(import.meta.dirname, 'resources/js') },
            // Prevent bundling optional amCharts PDF/XLSX export dependencies (unused - no export menu in this app)
            {
                find: /^pdfmake\/build\/pdfmake\.js$/,
                replacement: path.resolve(
                    import.meta.dirname,
                    'resources/js/shims/noop-module.js',
                ),
            },
            {
                find: /^(\.\.\/)+pdfmake\/vfs_fonts(\.js)?$/,
                replacement: path.resolve(
                    import.meta.dirname,
                    'resources/js/shims/noop-module.js',
                ),
            },
            {
                find: /^(\.\.\/)+bundled\/xlsx$/,
                replacement: path.resolve(
                    import.meta.dirname,
                    'resources/js/shims/noop-module.js',
                ),
            },
            {
                find: /^(\.\.\/)+canvg\/index\.js$/,
                replacement: path.resolve(
                    import.meta.dirname,
                    'resources/js/shims/noop-module.js',
                ),
            },
        ],
    },
    optimizeDeps: {
        exclude: ['pdfmake', 'pdfmake/build/pdfmake.js'],
    },
    define: {
        // Define Vue feature flags for better tree-shaking
        __VUE_OPTIONS_API__: true,
        __VUE_PROD_DEVTOOLS__: false,
        __VUE_PROD_HYDRATION_MISMATCH_DETAILS__: false,
    },
    css: {
        preprocessorOptions: {
            scss: {
                // Suppress deprecation warnings from node_modules only.
                // Our own @import warnings remain visible as a reminder to migrate to @use.
                quietDeps: true,
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
        host: '0.0.0.0',
        port: Number(process.env.VITE_PORT) || 5173,
        strictPort: true,
        hmr: {
            host: 'localhost',
        },
    },
});
