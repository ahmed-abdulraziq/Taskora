# Deploying Taskora

How to run Taskora on a Linux server: the processes it needs, how to know
it is up, and how to get it back from a backup. Commands assume the app
lives in `/var/www/taskora` and runs as `www-data`. For an online demo on
Railway, see [railway.md](railway.md).

## What the server needs

- PHP 8.3 or newer with `pdo_mysql`, `mbstring`, `intl`, `curl`, `zip`
  (company exports and backups) and `openssl`.
- MySQL 8 (or MariaDB 10.11+), and its `mysqldump` and `mysql` clients on
  the app server for backups.
- Node 22 to build the front end (or build it in CI and copy
  `public/build`).
- Supervisor and cron.
- Optional: ClamAV (`clamav-daemon`) to scan uploads, Redis for the cache
  and queue.

PHP and nginx limits must let the biggest allowed file through (25 MB on
the default plan, more if a plan allows it):

```ini
; php.ini
upload_max_filesize = 100M
post_max_size = 110M
```

```nginx
client_max_body_size 110M;
```

## First deploy

```bash
composer install --no-dev --optimize-autoloader
cp .env.production.example .env   # then fill it in
php artisan key:generate
php artisan migrate --force
php artisan storage:link
npm ci && npm run build
php artisan optimize
php artisan taskora:prod-check     # fails on unsafe settings
```

Then set up the queue worker and the scheduler (below), and an uptime
monitor on `/up`.

## Each deploy

```bash
php artisan down --retry=15
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart          # workers pick up the new code
php artisan reverb:restart         # only with Reverb
php artisan up
```

## Queue worker (Supervisor)

Emails, exports, file clean-up and notifications run on the queue. Copy
[`deploy/supervisor/taskora.conf`](../deploy/supervisor/taskora.conf) to
`/etc/supervisor/conf.d/`, change the path and user, then:

```bash
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl status
```

It runs two workers, and Reverb when live updates are on. A company export
can take up to 30 minutes, so the database queue waits 1900 seconds
(`DB_QUEUE_RETRY_AFTER`) before it gives a job to another worker. Keep
that above 1800 if you change it.

## Scheduler (cron)

One cron line runs every scheduled task: timesheet and meeting reminders,
long timer alerts, trash and token clean-up, the daily backup and the
heartbeats. Copy [`deploy/cron/taskora`](../deploy/cron/taskora) to
`/etc/cron.d/taskora`, or add this to `www-data`'s crontab:

```cron
* * * * * cd /var/www/taskora && php artisan schedule:run >> /dev/null 2>&1
```

`php artisan schedule:list` shows what runs when.

## Is it up?

`/up` answers 200 while the database, the cache and the files disk work,
and 500 when one fails. With `TASKORA_HEALTH_HEARTBEATS=true` it also
fails when the scheduler or a queue worker hasn't run for 5 minutes
(`TASKORA_HEALTH_MAX_MINUTES`): the scheduler records a heartbeat every
minute and sends one through the queue. Turn it on once both run, or `/up`
fails until they do.

Point an uptime monitor at `https://your-domain/up` every minute or two,
with an alert by email or chat (UptimeRobot, Better Stack, Oh Dear, or
Uptime Kuma on another server). `/up` doesn't say what failed;
`php artisan taskora:health` does, and shows the newest backup too.

## Errors (Sentry)

Set `SENTRY_LARAVEL_DSN` to a project's DSN from sentry.io or a
self-hosted Sentry, and every unhandled error, failed job and failed
scheduled command is sent there with its stack trace. Names, emails and
IP addresses are not sent (`SENTRY_SEND_DEFAULT_PII` stays false), nor the
values in SQL queries. `SENTRY_TRACES_SAMPLE_RATE=0.1` also records the
timing of one request in ten.

Without Sentry, errors stay in `storage/logs`. To hear about them in
Slack instead, add `slack` to `LOG_STACK` (`LOG_STACK=daily,slack`) and
set `LOG_SLACK_WEBHOOK_URL`; it posts what `LOG_LEVEL` lets through,
warnings and worse in production.

## Backups

`php artisan taskora:backup` writes one ZIP with:

- the database (`mysqldump --single-transaction`, so the app keeps
  running);
- the files of the files disk and the public disk (logos) when they are
  on this server. A bucket keeps its own copies: turn on versioning, or
  replicate it;
- `manifest.json`: when, the last migration, and each table's rows.

With `TASKORA_BACKUP_ENABLED=true` (the default in production) it runs
every day at 01:30 (`TASKORA_BACKUP_AT`) and deletes backups older than
`TASKORA_BACKUP_KEEP_DAYS` (14), always keeping the newest.

- **Where.** The `backups` disk is `storage/app/backups` on this server,
  which doesn't survive losing the server. Copy it elsewhere every day
  (rclone, restic, your host's snapshots), or point
  `TASKORA_BACKUP_DISK` at a bucket in another provider or region.
- **Encryption.** `TASKORA_BACKUP_PASSWORD` encrypts each backup with
  AES-256, file names included. Keep the password somewhere other than
  the server: without it a backup can't be restored.
- **Managed MySQL.** If mysqldump fails over GTIDs, set
  `TASKORA_BACKUP_MYSQLDUMP_OPTIONS=--set-gtid-purged=OFF`. The password
  is passed in a private options file, never on the command line. TLS
  uses `MYSQL_ATTR_SSL_CA`.

### Restoring

```bash
php artisan down
php artisan taskora:restore                   # the newest backup
php artisan taskora:restore taskora-backup-2026-12-22-013000.zip
php artisan taskora:restore --database-only   # leave the files alone
php artisan queue:restart
php artisan up
```

It asks first (`--force` skips that), replaces the whole database, puts
the files back, clears the cache, then compares each table's rows with
the backup's: a difference is printed, and `--strict` makes it fail.
Files stored after the backup stay on disk.

### Restore drill

The `backup` workflow in GitHub Actions does a full drill on MySQL every
Monday, on pull requests that change the backup code, and by hand: it
seeds demo companies with files, backs them up, wipes the database and
the files, restores, and fails if any table or file is missing.

Do the same on a spare server now and then: copy a real backup there,
restore it, and sign in.

## Uploads and ClamAV

With `TASKORA_CLAMAV` set (`tcp://127.0.0.1:3310` or
`unix:///run/clamav/clamd.ctl`), every upload is scanned before it is
stored: an infected file is refused, and so is every upload while ClamAV
is down. In `/etc/clamav/clamd.conf`:

```
TCPSocket 3310
TCPAddr 127.0.0.1
StreamMaxLength 110M
```

`StreamMaxLength` must be at least the biggest file a plan allows, or
clamd refuses big files.

## Files on R2 or S3

`TASKORA_FILES_DISK=s3` keeps files in a bucket (Cloudflare R2 or S3).
It needs the S3 driver, which isn't installed yet:

```bash
composer require league/flysystem-aws-s3-v3 "^3.0"
```

`php artisan taskora:prod-check` fails until it is.
