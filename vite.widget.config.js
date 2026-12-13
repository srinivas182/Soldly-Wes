import brand from './vite.brand.js';
import { defineConfig } from 'vite';

// The website widget (Sprint 13.4): one small file at a fixed, versioned address.
export default defineConfig({
    plugins: [brand()],
    publicDir: false,
    build: {
        outDir: 'public/widget/v1',
        emptyOutDir: false,
        lib: { entry: 'resources/js/widget/soldly-widget.ts', name: 'SoldlyWidget', formats: ['iife'], fileName: () => 'soldly.js' },
        minify: 'esbuild',
        target: 'es2019',
    },
});
