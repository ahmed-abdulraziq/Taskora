import { defineConfig, devices } from '@playwright/test';
import { resolve } from 'node:path';
import { baseURL, env, port, root } from './e2e/support/server';

/**
 * Browser tests of the main path, in Arabic (right to left) and English
 * (H13). Build the front end first (npm run build), then: npm run e2e.
 */
export default defineConfig({
    testDir: './e2e',
    // One person at a time: the tests read their emails from one log.
    workers: 1,
    fullyParallel: false,
    retries: process.env.CI ? 1 : 0,
    timeout: 90_000,
    expect: { timeout: 10_000 },
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    globalSetup: './e2e/support/global-setup.ts',
    use: {
        baseURL,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        launchOptions: process.env.E2E_CHROMIUM
            ? { executablePath: process.env.E2E_CHROMIUM }
            : {},
    },
    projects: [
        {
            name: 'arabic',
            use: { ...devices['Desktop Chrome'], locale: 'ar-EG' },
        },
        {
            name: 'english',
            use: { ...devices['Desktop Chrome'], locale: 'en-US' },
        },
    ],
    webServer: {
        // PHP's own server, run from public/ like `php artisan serve`, but
        // with the environment above rather than the .env file's.
        command: `php -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        cwd: resolve(root, 'public'),
        url: `${baseURL}/up`,
        env,
        reuseExistingServer: false,
        timeout: 60_000,
        stdout: 'ignore',
        // PHP's server logs every request here; the app's own log is in
        // storage/logs.
        stderr: 'ignore',
    },
});
