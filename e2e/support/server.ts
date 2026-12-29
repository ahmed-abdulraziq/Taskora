import { randomBytes } from 'node:crypto';
import { resolve } from 'node:path';

/**
 * The app as the browser tests run it: its own SQLite database, mail
 * written to the log (the tests read links from it), and everything that
 * would reach out to other services turned off.
 */
export const root = resolve(import.meta.dirname, '../..');
export const port = Number(process.env.E2E_PORT ?? 8123);
export const baseURL = `http://127.0.0.1:${port}`;
export const database = resolve(root, 'database/e2e.sqlite');
export const mailLog = resolve(root, 'storage/logs/laravel.log');

process.env.E2E_APP_KEY ??= `base64:${randomBytes(32).toString('base64')}`;

export const env: Record<string, string> = {
    APP_ENV: 'local',
    APP_DEBUG: 'true',
    APP_KEY: process.env.E2E_APP_KEY,
    APP_URL: baseURL,
    APP_LOCALE: 'ar',
    APP_FALLBACK_LOCALE: 'en',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: database,
    DB_URL: '',
    SESSION_DRIVER: 'file',
    CACHE_STORE: 'file',
    QUEUE_CONNECTION: 'sync',
    BROADCAST_CONNECTION: 'null',
    MAIL_MAILER: 'log',
    LOG_CHANNEL: 'single',
    LOG_LEVEL: 'debug',
    TASKORA_FILES_DISK: 'local',
    TASKORA_CLAMAV: '',
    TASKORA_CSP: 'true',
    TURNSTILE_SITE_KEY: '',
    TURNSTILE_SECRET_KEY: '',
    SENTRY_LARAVEL_DSN: '',
    SENTRY_AGENT_HINTS: '0',
    PHP_CLI_SERVER_WORKERS: '4',
};
