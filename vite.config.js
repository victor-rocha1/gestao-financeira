import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';

// CSS e JavaScript prontos em webroot/build (o Node não roda no servidor).
// O layout lê o manifesto pelo ViteHelper. Fontes e ícones são servidos pelo
// próprio sistema, nunca por CDN.
export default defineConfig({
    plugins: [tailwindcss()],
    base: '/build/',
    publicDir: false,
    build: {
        outDir: 'webroot/build',
        emptyOutDir: true,
        manifest: true,
        rollupOptions: {
            input: ['resources/css/app.css', 'resources/js/app.js'],
        },
    },
});
