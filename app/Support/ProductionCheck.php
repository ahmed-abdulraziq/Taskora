<?php

namespace App\Support;

/**
 * What `php artisan taskora:prod-check` looks at before going live (H4).
 * Each problem is a short sentence naming the setting to change. Warnings
 * are worth a look but don't fail the check.
 */
class ProductionCheck
{
    /**
     * @return array{errors: array<int, string>, warnings: array<int, string>}
     */
    public function run(): array
    {
        $errors = [];
        $warnings = [];

        if (config('app.env') !== 'production') {
            $errors[] = 'APP_ENV must be "production".';
        }

        if (config('app.debug')) {
            $errors[] = 'APP_DEBUG must be false: debug pages show secrets.';
        }

        if (! config('app.key')) {
            $errors[] = 'APP_KEY is empty: run php artisan key:generate.';
        }

        if (! str_starts_with((string) config('app.url'), 'https://')) {
            $errors[] = 'APP_URL must start with https://.';
        }

        if (! config('session.secure')) {
            $errors[] = 'SESSION_SECURE_COOKIE must be true so the session cookie is only sent over HTTPS.';
        }

        if (! config('session.http_only')) {
            $errors[] = 'The session cookie must be HTTP-only.';
        }

        if (in_array('debug', $this->logLevels(), true)) {
            $errors[] = 'LOG_LEVEL should be "warning" (or "error") in production.';
        }

        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            $errors[] = 'MAIL_MAILER is "'.config('mail.default').'": invites and reminders would not be sent.';
        }

        if (config('queue.default') === 'sync') {
            $warnings[] = 'QUEUE_CONNECTION is "sync": emails are sent during requests. Use database or redis with a worker.';
        }

        if (in_array(config('cache.default'), ['array', 'null'], true)) {
            $errors[] = 'CACHE_STORE must keep data between requests (database, redis...): rate limits depend on it.';
        }

        if (! config('sanctum.expiration')) {
            $errors[] = 'SANCTUM_TOKEN_EXPIRATION is empty: API tokens would never expire.';
        }

        if (! config('taskora.security.csp')) {
            $warnings[] = 'TASKORA_CSP is off: pages are sent without a Content Security Policy.';
        }

        if (config('taskora.files.disk') === 'local') {
            $warnings[] = 'TASKORA_FILES_DISK is "local": files stay on this server. Back them up, or use R2/S3.';
        }

        foreach (['TASKORA_FILES_DISK' => config('taskora.files.disk'), 'TASKORA_BACKUP_DISK' => config('taskora.backup.disk')] as $setting => $disk) {
            if (config('filesystems.disks.'.(string) $disk.'.driver') === 's3' && ! class_exists('League\\Flysystem\\AwsS3V3\\AwsS3V3Adapter')) {
                $errors[] = "{$setting} is on S3/R2, but its driver isn't installed: composer require league/flysystem-aws-s3-v3.";
            }
        }

        // H15: errors, uptime and backups.
        if (! config('sentry.dsn')) {
            $warnings[] = 'SENTRY_LARAVEL_DSN is empty: errors only go to the log file.';
        }

        if (! config('taskora.health.heartbeats')) {
            $warnings[] = 'TASKORA_HEALTH_HEARTBEATS is off: /up won\'t notice a stopped queue worker or scheduler.';
        }

        if (! config('taskora.backup.enabled')) {
            $warnings[] = 'TASKORA_BACKUP_ENABLED is off: nothing backs up the database and the files.';
        } else {
            if (config('filesystems.disks.'.(string) config('taskora.backup.disk').'.driver') === 'local') {
                $warnings[] = 'Backups stay on this server (TASKORA_BACKUP_DISK): copy them off it, or use a bucket elsewhere.';
            }

            if (! config('taskora.backup.password')) {
                $warnings[] = 'TASKORA_BACKUP_PASSWORD is empty: backups are not encrypted.';
            }
        }

        if (! config('taskora.security.trusted_proxies')) {
            $warnings[] = 'TRUSTED_PROXIES is empty: behind Cloudflare or a load balancer, set it so HTTPS and visitor IPs are seen.';
        } elseif (config('taskora.security.trusted_proxies') === '*') {
            $warnings[] = 'TRUSTED_PROXIES is "*": safe only when nothing but the proxy can reach the app (Railway, or a firewall that lets only Cloudflare in). Otherwise anyone can name their own IP, which sign-in limits, the audit log and clocking in from the company network rely on. List the proxy addresses instead.';
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * The levels of the default log channel, or of each channel in its stack.
     *
     * @return array<int, string>
     */
    private function logLevels(): array
    {
        $default = (string) config('logging.default');
        $channels = config("logging.channels.{$default}.driver") === 'stack'
            ? (array) config("logging.channels.{$default}.channels", [])
            : [$default];

        return array_values(array_map(
            fn ($channel) => (string) config('logging.channels.'.$channel.'.level', 'debug'),
            $channels,
        ));
    }
}
