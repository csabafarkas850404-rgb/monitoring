import { defineConfig } from 'vitest/config';

// Külön a vite.config.js-től: a laravel-vite-plugin a build-bemenetekre és a
// public/build manifestre épül, egy unit-teszt futáshoz egyik sem kell.
export default defineConfig({
    test: {
        environment: 'jsdom',
        include: ['tests/js/**/*.test.js'],
        clearMocks: true,
        restoreMocks: true,
        unstubGlobals: true,
    },
});
