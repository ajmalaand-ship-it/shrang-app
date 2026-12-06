import { defineConfig } from 'vite';

export default defineConfig({
    build: {
        outDir: 'public/js/analytics-build',
        copyPublicDir: false,
        manifest: 'manifest.json',
        rollupOptions: { input: 'resources/js/app.js' },
        target: 'es2022',
    },
});
