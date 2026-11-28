import babel from '@rolldown/plugin-babel';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

// The dev server runs in the frontend container. /api is proxied to nginx, so the browser
// talks to one origin and never needs CORS.
export default defineConfig({
  plugins: [react(), babel({ presets: [reactCompilerPreset()] })],
  server: {
    host: true,
    port: 5173,
    strictPort: true,
    proxy: {
      '/api': { target: process.env.API_PROXY_TARGET ?? 'http://nginx', changeOrigin: true },
      // Sanctum's CSRF cookie route (GET /sanctum/csrf-cookie) lives outside /api.
      '/sanctum': { target: process.env.API_PROXY_TARGET ?? 'http://nginx', changeOrigin: true },
    },
  },
  test: {
    environment: 'jsdom',
    setupFiles: ['./src/test/setup.ts'],
    // Node's fetch needs an absolute URL; MSW answers it.
    env: { VITE_API_URL: 'http://api.test/api', VITE_API_KEY: 'test-key' },
    restoreMocks: true,
  },
});
