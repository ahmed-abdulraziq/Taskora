<?php

return [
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

    'errors' => [
        'key_taken' => 'Another project in this company already uses this key.',
        'guest_viewer_only' => 'Guests can only be viewers in a project.',
        'last_lead' => 'A project needs at least one lead.',
        'last_done_status' => 'A project needs at least one status in the Done category.',
        'status_has_tasks' => 'This status has tasks. Pick a status to move them to.',
        'archived' => 'This project is archived. Restore it to make changes.',
    ],
];
