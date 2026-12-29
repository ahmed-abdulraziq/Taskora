<?php

return [
    'no_email' => 'Your :provider account didn’t share an email address, so we can’t sign you in with it.',
    'link_required' => 'An account with this email already exists. Sign in with your password, then connect :provider from Settings > Connected accounts.',
    'already_linked_elsewhere' => 'This :provider account is already connected to another Taskora account.',
    'provider_already_linked' => 'You already have a :provider account connected. Disconnect it first.',
    'last_method' => 'You can’t disconnect :provider: it’s your only way to sign in. Set a password first.',
    'app_sign_in_expired' => 'This sign-in has expired. Try again from the app.',
    'id_token_invalid' => 'This :provider sign-in couldn’t be checked. Sign in again in the app.',
    'provider_error' => 'Signing in with :provider didn’t work. Please try again.',
    'linked' => ':provider account connected.',
    'unlinked' => ':provider account disconnected.',
    'captcha_failed' => 'Please complete the security check.',
    'device_signed_out' => 'Device signed out.',
    'devices_signed_out' => 'All devices signed out.',

    'deleted_user' => 'Deleted user',
    'delete_owned_companies' => 'You’re the only Owner of :companies, and other people work there. Make someone else Owner, or delete the company, first.',
    'list_separator' => ', ',

    'leaving' => [
        'scheduled' => 'Your account is closed and will be deleted in :days days. Sign in before then to keep it.',
        'kept' => 'Welcome back. Your account is no longer being deleted.',
        'blocked' => 'This account is being deleted. Sign in on the web to keep it.',
        'mail' => [
            'subject' => 'Your Taskora account will be deleted',
            'body' => 'You asked us to delete your Taskora account. We signed you out everywhere, and on :date we erase it for good.',
            'keep' => 'Sign in to keep it',
            'ignore' => 'Changed your mind? Sign in before then and choose to keep your account. If you meant to delete it, you don’t need to do anything.',
        ],
    ],

    'export' => [
        'started' => 'We’re packing your data. You’ll get an email with a link when it’s ready.',
        'mail' => [
            'subject' => 'Your Taskora data is ready',
            'body' => 'Your data is packed in a ZIP file: your profile, the companies you’re in, and the time, tasks, comments, meetings and messages you added there, as JSON and CSV.',
            'download' => 'Download your data',
            'expires' => 'The link works for :hours hours, only when you’re signed in.',
        ],
    ],
];
