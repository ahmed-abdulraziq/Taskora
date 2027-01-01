<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Usage limits that are per person, not per company
    |--------------------------------------------------------------------------
    |
    | Company limits (members, projects, storage...) live in the plan_limits
    | table. This one caps how many companies a single person can own.
    |
    */

    'limits' => [
        'companies_per_user' => (int) env('TASKORA_MAX_COMPANIES_PER_USER', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | The freelancer marketplace
    |--------------------------------------------------------------------------
    |
    | Closed in production until TASKORA_MARKET=true, so the terms can be
    | reviewed first. While it's closed only platform admins see it.
    |
    */

    'market' => [
        'open' => (bool) env('TASKORA_MARKET', env('APP_ENV', 'production') !== 'production'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Abuse protection
    |--------------------------------------------------------------------------
    |
    | Requests allowed per minute (or per hour for invitations). Login and
    | two-factor limits are in FortifyServiceProvider.
    |
    */

    'rate_limits' => [
        'register_per_minute' => (int) env('TASKORA_REGISTER_PER_MINUTE', 5),
        'register_per_hour' => (int) env('TASKORA_REGISTER_PER_HOUR', 20),
        'invitations_per_hour' => (int) env('TASKORA_INVITATIONS_PER_HOUR', 50),
        'api_per_minute' => (int) env('TASKORA_API_PER_MINUTE', 120),
        'api_docs_per_minute' => (int) env('TASKORA_API_DOCS_PER_MINUTE', 30),
        'market_posts_per_hour' => (int) env('TASKORA_MARKET_POSTS_PER_HOUR', 20),
        'companies_per_hour' => (int) env('TASKORA_COMPANIES_PER_HOUR', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Security headers (H3)
    |--------------------------------------------------------------------------
    |
    | The Content Security Policy can be turned off while debugging a
    | browser extension or a third-party script. HSTS is only sent over
    | HTTPS.
    |
    */

    'security' => [
        'csp' => (bool) env('TASKORA_CSP', true),
        'hsts_seconds' => (int) env('TASKORA_HSTS_SECONDS', 31536000),
        // "*" when only the proxy (Cloudflare, nginx) can reach the app, or
        // a comma-separated list of proxy addresses.
        'trusted_proxies' => env('TRUSTED_PROXIES'),
        // How long sign-ins and other account events are kept (H10).
        'events_days' => (int) env('TASKORA_SECURITY_EVENTS_DAYS', 180),
        // The API reference at /docs/api (T-106): open to everyone, or
        // only on a local machine when false.
        'api_docs' => (bool) env('TASKORA_API_DOCS', true),
    ],

    'invitations' => [
        'valid_days' => 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Deletion and personal export (T-603)
    |--------------------------------------------------------------------------
    |
    | Deleting a company or an account closes it at once and erases it this
    | many days later; until then it can be restored. A personal export's
    | link works for export_link_hours.
    |
    */

    'deletion' => [
        'grace_days' => (int) env('TASKORA_DELETION_GRACE_DAYS', 14),
        'export_link_hours' => 48,
    ],

    /*
    |--------------------------------------------------------------------------
    | Terms and privacy (T-602)
    |--------------------------------------------------------------------------
    |
    | The texts are in resources/legal. Raise the version when they change:
    | each user's acceptance is stored with the version they accepted.
    |
    */

    'legal' => [
        'version' => '2026-12-24',
        'contact' => env('TASKORA_LEGAL_CONTACT'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Company domains (T-119)
    |--------------------------------------------------------------------------
    |
    | A company proves it owns its email domain with a DNS TXT record, then
    | people with that domain join by themselves or ask to. Domains anyone
    | can sign up on are never verified for one company.
    |
    */

    'domains' => [
        'txt_prefix' => 'taskora-verification=',
        'public' => [
            'gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com',
            'yahoo.com', 'ymail.com', 'icloud.com', 'me.com', 'mac.com', 'aol.com', 'proton.me',
            'protonmail.com', 'gmx.com', 'gmx.net', 'mail.com', 'zoho.com', 'yandex.com', 'yandex.ru',
            'hotmail.co.uk', 'yahoo.co.uk', 'outlook.sa', 'hotmail.fr', 'yahoo.fr', 'live.co.uk',
            'qq.com', '163.com', 'tutanota.com', 'fastmail.com', 'hey.com', 'example.com',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Time tracking
    |--------------------------------------------------------------------------
    |
    | A timer running longer than this many hours sends its owner an email.
    |
    */

    'time' => [
        'long_timer_hours' => (int) env('TASKORA_LONG_TIMER_HOURS', 12),
    ],

    /*
    |--------------------------------------------------------------------------
    | Reports
    |--------------------------------------------------------------------------
    |
    | A report export with more rows than this (projects, people and
    | departments together) is built in the background and emailed as a
    | link, instead of downloading straight away.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Online meetings (T-305)
    |--------------------------------------------------------------------------
    |
    | Each company connects its own Microsoft Teams app in Settings →
    | Integrations. MEETINGS_ENABLED=false turns that off for everyone at
    | once (meetings in a room or on a pasted link keep working). With
    | TASKORA_MEETINGS_FAKE=true no call leaves the server: a stand-in
    | answers instead, for trying Taskora without a Microsoft account.
    |
    */

    'meetings' => [
        'online' => (bool) env('MEETINGS_ENABLED', true),
        'fake' => (bool) env('TASKORA_MEETINGS_FAKE', false),
    ],

    'reports' => [
        'queue_after_rows' => (int) env('TASKORA_REPORT_QUEUE_AFTER_ROWS', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Files
    |--------------------------------------------------------------------------
    |
    | The disk that keeps uploaded files (private: "local" on Laragon, an
    | "r2" or "s3" disk in production), how long a download link works, and
    | how long deleted files wait in the trash before they're gone for good.
    |
    */

    'files' => [
        'disk' => env('TASKORA_FILES_DISK', 'local'),
        'link_minutes' => (int) env('TASKORA_FILE_LINK_MINUTES', 5),
        'trash_days' => (int) env('TASKORA_FILE_TRASH_DAYS', 30),

        // Scan every upload with ClamAV before it's stored: clamd's address,
        // such as tcp://127.0.0.1:3310 or unix:///run/clamav/clamd.ctl.
        // Empty turns the scan off. Set clamd's StreamMaxLength at least as
        // big as the largest file a plan allows.
        'clamav' => env('TASKORA_CLAMAV'),
        'clamav_timeout' => (int) env('TASKORA_CLAMAV_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Companies' own storage
    |--------------------------------------------------------------------------
    |
    | A company can keep its files in online storage of its own. These are
    | the platform's apps with the services people sign in to: until one has
    | its ID and secret it shows as "coming soon". Storage connected with a
    | key (S3, Azure, R2...) needs nothing here. See docs/storage.md.
    |
    */

    'storage' => [
        'apps' => [
            'google_drive' => ['client_id' => env('STORAGE_GOOGLE_CLIENT_ID'), 'client_secret' => env('STORAGE_GOOGLE_CLIENT_SECRET')],
            'onedrive' => ['client_id' => env('STORAGE_MICROSOFT_CLIENT_ID'), 'client_secret' => env('STORAGE_MICROSOFT_CLIENT_SECRET')],
            'dropbox' => ['client_id' => env('STORAGE_DROPBOX_CLIENT_ID'), 'client_secret' => env('STORAGE_DROPBOX_CLIENT_SECRET')],
            'box' => ['client_id' => env('STORAGE_BOX_CLIENT_ID'), 'client_secret' => env('STORAGE_BOX_CLIENT_SECRET')],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | In-app notifications still unread after digest_minutes are emailed
    | together, one email per person. Push goes to the mobile app when
    | TASKORA_PUSH is on (it needs the queue worker).
    |
    */

    'notifications' => [
        'digest_minutes' => (int) env('TASKORA_NOTIFICATION_DIGEST_MINUTES', 10),
        'due_soon_days' => (int) env('TASKORA_DUE_SOON_DAYS', 1),
    ],

    // T-506: a project's Microsoft Teams channel, through a Workflows
    // webhook. Only addresses on these hosts (or their subdomains) are
    // accepted, so a pasted address can't point the server elsewhere.
    'channels' => [
        'hosts' => ['logic.azure.com', 'api.powerplatform.com'],
        'timeout' => 10,
    ],

    // T-705: pushes to the mobile app go through Firebase Cloud Messaging,
    // which hands the iPhones' on to Apple. The credentials are the path of
    // the Firebase project's service account key file.
    'push' => [
        'enabled' => (bool) env('TASKORA_PUSH', false),
        'credentials' => env('FIREBASE_CREDENTIALS'),
        'url' => 'https://fcm.googleapis.com',
        'sign_in_url' => 'https://oauth2.googleapis.com/token',
        'timeout' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Health checks
    |--------------------------------------------------------------------------
    |
    | /up answers 500 when the database, the cache or the files disk fails.
    | With heartbeats on, it also fails when the scheduler or the queue
    | worker hasn't run for max_minutes: turn them on once both run.
    |
    */

    'health' => [
        'heartbeats' => (bool) env('TASKORA_HEALTH_HEARTBEATS', false),
        'max_minutes' => (int) env('TASKORA_HEALTH_MAX_MINUTES', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    |
    | A daily ZIP of the database and the stored files (on by default in
    | production), kept for keep_days on the backups disk. Point that disk
    | at another provider or region. A password encrypts each backup, file
    | names included; without it, a backup can't be restored, so keep it
    | somewhere other than this server.
    |
    */

    'backup' => [
        'enabled' => (bool) env('TASKORA_BACKUP_ENABLED', env('APP_ENV') === 'production'),
        'at' => env('TASKORA_BACKUP_AT', '01:30'),
        'disk' => env('TASKORA_BACKUP_DISK', 'backups'),
        'keep_days' => (int) env('TASKORA_BACKUP_KEEP_DAYS', 14),
        'password' => env('TASKORA_BACKUP_PASSWORD'),

        // The database connection to back up; empty means the default one.
        'connection' => env('TASKORA_BACKUP_CONNECTION'),

        // The MySQL tools, and extra mysqldump options (for example
        // --set-gtid-purged=OFF on a managed MySQL with GTIDs).
        'mysqldump' => env('TASKORA_BACKUP_MYSQLDUMP', 'mysqldump'),
        'mysqldump_options' => env('TASKORA_BACKUP_MYSQLDUMP_OPTIONS', ''),
        'mysql' => env('TASKORA_BACKUP_MYSQL', 'mysql'),
        'mysql_ssl_ca' => env('MYSQL_ATTR_SSL_CA'),
        'timeout' => (int) env('TASKORA_BACKUP_TIMEOUT', 3600),
    ],

    /*
    |--------------------------------------------------------------------------
    | Demo data
    |--------------------------------------------------------------------------
    |
    | How many companies the seeders make: DemoSeeder makes 3 unless this
    | is set, LoadTestSeeder 300. Everyone in them signs in with
    | SEED_PASSWORD, or "password" when it is empty. DemoSeeder refuses to
    | run in production without one of its own.
    |
    */

    'seed_companies' => env('SEED_COMPANIES'),
    'seed_password' => env('SEED_PASSWORD'),

];
