<?php

return [
    'saved' => 'Integration settings saved.',
    'test_passed' => 'Connection works.',
    'reset_done' => 'The connection was removed. Meetings already made keep their links.',
    'organizer_connected' => 'Organizer account connected. New meetings can be made in Teams.',
    'organizer_disconnected' => 'Organizer account disconnected.',

    'services' => [
        'teams' => 'Microsoft Teams',
    ],

    'fields' => [
        'tenant_id' => 'tenant ID',
        'client_id' => 'client ID',
        'client_secret' => 'client secret',
        'secret_expires_on' => 'secret expiry',
        'enabled' => 'on/off',
        'organizer_email' => 'organizer account',
    ],

    'reasons' => [
        'credentials' => 'Microsoft didn\'t accept the tenant ID, client ID or client secret. Check them, or make a new secret if it expired.',
        'organizer' => 'The organizer account\'s sign-in stopped working. Connect it again.',
        'permission' => 'The app is missing a permission, or admin consent wasn\'t granted. Check the API permissions in Azure.',
        'throttled' => 'Microsoft is busy with too many requests. Try again in a few minutes.',
        'unavailable' => 'Couldn\'t reach Microsoft. Try again in a few minutes.',
        'not_found' => 'Teams couldn\'t find that meeting.',
        'rejected' => 'Microsoft refused the request.',
    ],

    'errors' => [
        'not_set_up' => 'Fill in the tenant ID, client ID and client secret first.',
        'test_first' => 'Save details that pass the connection test first.',
        'wrong_organizer' => 'You signed in as :actual, but the organizer account is :expected. Sign in with :expected.',
        'sign_in_cancelled' => 'The sign-in was cancelled. Nothing changed.',
    ],

    'mail' => [
        'open' => 'Open Integrations',
        'fallback' => 'Until then, new meetings use a pasted link, and meetings already made keep working.',
        'organizer' => [
            'subject' => ':service needs its organizer account again',
            'body' => 'The organizer account :company uses to make :service meetings has to be connected again.',
        ],
        'credentials' => [
            'subject' => ':service stopped working for :company',
            'body' => 'Microsoft stopped accepting the app details :company saved for :service. The client secret may have expired.',
        ],
        'secret_expiring' => [
            'subject' => 'The :service client secret runs out on :date',
            'body' => 'The client secret :company uses for :service runs out on :date. Make a new one in Azure and save it in Integrations before then.',
        ],
    ],
];
