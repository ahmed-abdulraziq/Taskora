<?php

return [
    'sent' => 'Your request is sent.',
    'errors' => [
        'too_many' => 'You can have :max kinds at most.',
        'approver' => 'Choose someone who works in the company.',
        'closed' => 'People can’t ask for this now.',
        'decided' => 'This request has changed since. Refresh the page.',
    ],
    'starters' => [
        'device' => ['name' => 'Device or equipment', 'questions' => ['What do you need?', 'What do you need it for?']],
        'letter' => ['name' => 'Employment letter', 'questions' => ['Who is it addressed to?', 'What is it for?']],
        'training' => ['name' => 'Training or course', 'questions' => ['Course name', 'Cost and dates']],
        'details' => ['name' => 'Change my details', 'questions' => ['What should change?', 'The right details']],
    ],
    'mail' => [
        'waiting_subject' => ':name sent a request: :request',
        'waiting' => ':name asked for “:request”, and it’s waiting for you to decide.',
        'approved_subject' => 'Your request was approved: :request',
        'approved' => 'Your request “:request” was approved.',
        'rejected_subject' => 'Your request wasn’t approved: :request',
        'rejected' => 'Your request “:request” wasn’t approved.',
        'note' => 'Note: :note',
        'open' => 'Open requests',
    ],
];
