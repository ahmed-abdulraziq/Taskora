<?php

return [
    'fields' => [
        'errors' => [
            'too_many' => 'A project has :max fields at most.',
            'options' => 'Write at least two choices.',
            'unknown' => 'That field isn’t in the project.',
            'text' => '“:name” takes up to 500 letters.',
            'number' => 'Write a number in “:name”.',
            'date' => 'Choose a date in “:name”.',
            'choice' => 'Choose one of the values of “:name”.',
        ],
    ],
    'default_statuses' => [
        'todo' => 'To do',
        'in_progress' => 'In progress',
        'review' => 'Under review',
        'done' => 'Done',
    ],

    'created' => 'Project created.',
    'saved' => 'Project saved.',
    'archived' => 'Project archived.',
    'restored' => 'Project restored.',
    'deleted' => 'Project deleted.',

    'milestones' => [
        'created' => 'Milestone added.',
        'deleted' => 'Milestone removed.',
    ],

    'templates' => [
        'saved' => 'Template saved. Pick it in the New project window.',
        'deleted' => 'Template deleted.',
        'errors' => [
            'gone' => 'This template is no longer there.',
            'too_many_tasks' => 'A template can hold up to :max tasks.',
            'too_many' => 'The company already has :max templates. Delete one first.',
        ],
    ],

    'errors' => [
        'key_taken' => 'Another project in this company already uses this key.',
        'guest_viewer_only' => 'Guests can only be viewers in a project.',
        'last_lead' => 'A project needs at least one lead.',
        'last_done_status' => 'A project needs at least one status in the Done category.',
        'status_has_tasks' => 'This status has tasks. Pick a status to move them to.',
        'archived' => 'This project is archived. Restore it to make changes.',
    ],

    // T-506: the project's Microsoft Teams channel.
    'budget' => [
        'saved' => 'Budget saved. Its leads get an email at 80% and at 100%.',
        'money_only' => 'This budget is in money, so only people who see what projects cost can set it.',
        'mail' => [
            'near_subject' => ':project has spent :percent% of its budget',
            'near' => ':project has spent :percent% of its budget. Have a look at what’s left before it runs out.',
            'over_subject' => ':project has spent its whole budget',
            'over' => ':project has spent its whole budget: it’s now at :percent%.',
            'open' => 'Open the project',
        ],
    ],
    'channel' => [
        'saved' => 'Teams channel saved.',
        'removed' => 'Teams channel disconnected.',
        'tested' => 'Sent a test message to the channel.',
        'errors' => [
            'address' => 'Paste the address exactly as the channel’s Workflows webhook gave it: only HTTPS addresses on Microsoft’s Workflows servers are accepted.',
            'address_needed' => 'Paste the channel’s webhook address first.',
            'unreachable' => 'Teams couldn’t be reached.',
            'status' => 'Teams answered with error :status.',
        ],
        'card' => [
            'headings' => [
                'created' => 'New task',
                'completed' => 'Task done',
                'due_soon' => 'Task due soon',
            ],
            'project' => 'Project',
            'status' => 'Status',
            'assignees' => 'Assigned to',
            'due' => 'Due',
            'open' => 'Open the task',
            'open_project' => 'Open the project',
            'test' => 'Taskora is connected: news from “:project” will show up here.',
        ],
        'mail' => [
            'subject' => 'The Teams channel of :project was turned off',
            'body' => 'Three messages in a row from :project (:company) to its Teams channel failed, so Taskora stopped sending them. Check the webhook address in the project settings and save it to turn the channel back on.',
            'action' => 'Open project settings',
        ],
    ],

    'repositories' => [
        'linked' => 'Repository linked. Its activity will show on the project’s GitHub tab.',
        'unlinked' => 'Repository unlinked. Its past activity stays.',
        'errors' => [
            'name' => 'Enter it as owner/name, such as acme/website, or paste its GitHub address.',
            'linked' => 'This repository is already linked to the project.',
            'limit' => 'A project can have at most :limit repositories.',
        ],
    ],
];
