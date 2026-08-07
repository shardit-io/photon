import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from "@tailwindcss/vite";

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');

    return {
        plugins: [
            laravel({
                input: [
                    'resources/css/app.css',
                    'resources/js/app.js',
                    'resources/css/filament/admin/theme.css'
                ],
                refresh: true,
            }),
            tailwindcss(),
        ],
        server: {
            host: '0.0.0.0',
            port: Number(env.VITE_PORT) || 5173,
            hmr: {
                host: 'localhost',
            },
            cors: true,
            watch: {
                ignored: [
                    '**/.git/**',
                    '**/node_modules/**',
                    '**/bootstrap/cache/**',
                    '**/storage/**',
                    '**/vendor/!(init)/**',
                    '**/vendor/init/*/vendor/**',
                ],
            },
        },
    };
});
