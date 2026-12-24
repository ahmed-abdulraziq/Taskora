<?php

return [
    'someone' => 'Someone',
    'preferences_saved' => 'Notification settings saved.',

    'errors' => [
        'empty' => 'Write something or attach a file.',
    ],

    'mail' => [
        'subject' => '{1} You have :count new notification in Taskora|[2,*] You have :count new notifications in Taskora',
        'intro' => 'Here’s what happened while you were away:',
        'more' => 'And :count more.',
        'open' => 'Open notifications',
        // By type: task.assigned is under task, then assigned.
        'lines' => [
            'task' => [
                'assigned' => ':by assigned you to :ref: :title',
                'assigned_many' => ':by assigned you to :count tasks in :title',
                'due_soon' => ':ref is due on :date: :title',
            ],
            'comment' => [
                'mentioned' => ':by mentioned you on :ref: :title',
            ],
            'meeting' => [
                'invited' => 'You’re invited to :title',
            ],
            'github' => [
                'activity' => ':by in :repository (:ref): :title',
            ],
        ],
    ],

    // Notifications on the phone (T-705); the rest use mail.lines.
    'push' => [
        'meeting_reminder' => 'Starts in :minutes minutes',
        'sent_files' => 'Sent a file',
    ],
];
