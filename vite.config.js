import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/sass/app.scss',
                'resources/js/app.js',
                'resources/sass/chat.scss',
                'resources/js/chat.js',
                'resources/sass/matches.scss',
                'resources/js/matches.js',
                'resources/sass/discover.scss',
                'resources/js/discover.js',
                'resources/js/legal-editor.js',
                'resources/sass/legal-document.scss',
                'resources/js/support.js',
                'resources/js/faq.js',
                'resources/js/payment-success.js',
                'resources/js/payment-choose.js',
                'resources/js/admin-transactions.js',
                'resources/js/admin-aws-advisor.js',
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
