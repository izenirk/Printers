import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    const vitePort = Number(env.VITE_PORT) || 5173;
    /** IP или имя хоста, с которого открывают приложение в браузере (для `php artisan serve --host …` по сети). */
    const publicHost = env.VITE_DEV_PUBLIC_HOST?.trim() || '';

    // Автоматически определяем протокол на основе хоста или переменной в .env
    const isHttps = publicHost.includes('irkat.ru') || env.VITE_DEV_HTTPS === 'true';
    const protocol = isHttps ? 'https' : 'http';
    const hmrProtocol = isHttps ? 'wss' : 'ws';

    return {
        resolve: {
            alias: {
                '@': path.resolve(__dirname, 'resources/js'),
                '@inertiajs/vue3': path.resolve(__dirname, 'resources/js/spa/inertiaShim.js'),
            },
        },
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.js'],
                refresh: true,
            }),
            vue({
                template: {
                    transformAssetUrls: {
                        base: null,
                        includeAbsolute: false,
                    },
                },
            }),
            tailwindcss(),
        ],
        server: {
            watch: {
                ignored: ['**/storage/framework/views/**'],
            },
            ...(publicHost
                ? {
                      host: '0.0.0.0',
                      port: vitePort,
                      strictPort: true,
                      // Динамический протокол: подставит https:// для внешнего прокси
                      origin: `${protocol}://${publicHost}:${vitePort}`,
                      cors: {
                          origin: '*', // Разрешаем запросы со всех источников, чтобы избежать CORS на HTTPS
                          credentials: true,
                      },
                      hmr: { 
                          host: publicHost, 
                          clientPort: vitePort,
                          protocol: hmrProtocol // wss:// для горячей перезагрузки через SSL
                      },
                  }
                : {}),
        },
    };
});
