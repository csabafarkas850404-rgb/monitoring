import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/sass/app.scss',
                'resources/js/app.js',
                'resources/js/legal-editor.js',
                'resources/sass/legal-document.scss',
                'resources/js/support.js',
                'resources/js/faq.js',
                'resources/js/payment-success.js',
                'resources/js/payment-choose.js',
                'resources/js/admin-transactions.js',
                'resources/js/admin-aws-advisor.js',
                'resources/js/monitoring-form.js',
            ],
            refresh: true,
        }),
    ],
    css: {
        preprocessorOptions: {
            scss: {
                api: 'modern-compiler', // Ensures you're using the latest Sass API
                silenceDeprecations: [
                    'import',
                    'global-builtin',
                    'color-functions',
                    'if-function',
                ], // Specifically hides the @import warnings
            },
        },
    },
});
