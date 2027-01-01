<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    | Meeting summaries. Off until there's a key; then each company turns
    | them on for itself. Every summary costs money on this key's account.
    */
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-6'),
        'summaries_per_month' => (int) env('MEETING_SUMMARIES_PER_MONTH', 100),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sign in with Google and Microsoft
    |--------------------------------------------------------------------------
    |
    | Each button appears on the sign-in page only once its client ID and
    | secret are set. The redirect URL to register with Google / Microsoft
    | is APP_URL + /auth/{google|microsoft}/callback.
    |
    */

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
        // The mobile app's own client IDs (iOS, Android), comma-separated:
        // its ID tokens are accepted by POST /api/v1/auth/google.
        'mobile_client_ids' => env('GOOGLE_MOBILE_CLIENT_IDS'),
    ],

    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
        'redirect' => env('MICROSOFT_REDIRECT_URI', '/auth/microsoft/callback'),
        // "common" = work, school and personal accounts.
        'tenant' => env('MICROSOFT_TENANT', 'common'),
        // The mobile app's own client IDs, comma-separated, if it has its
        // own registration (POST /api/v1/auth/microsoft).
        'mobile_client_ids' => env('MICROSOFT_MOBILE_CLIENT_IDS'),
        // Microsoft doesn't always verify emails, so by default a Microsoft
        // sign-in never takes over an existing account with the same email.
        'trust_email' => (bool) env('MICROSOFT_TRUST_EMAIL', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloudflare Turnstile (CAPTCHA on the sign-up page)
    |--------------------------------------------------------------------------
    */

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

];
