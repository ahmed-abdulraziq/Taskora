<?php

return [
    'stopped' => 'Timer stopped: :minutes min logged.',
    'logged' => 'Time added.',
    'submitted' => 'Week sent for approval.',
    'approved' => 'Timesheet approved.',
    'rejected' => 'Timesheet sent back.',
    'reopened' => 'Week reopened.',

    'errors' => [
        'week_locked' => 'This week was submitted or approved, so its time can’t change. Ask your manager to send it back, or an admin to reopen it.',
        'running' => 'Stop the timer before changing its length or day.',
        'unknown_task' => 'Pick a task.',
        'cannot_log' => 'You can’t track time on this task.',
        'already_submitted' => 'This week was already submitted.',
        'stop_timer_first' => 'Stop your running timer before submitting the week.',
        'not_submitted' => 'Only submitted weeks can be approved or sent back.',
        'not_locked' => 'This week is already open.',
        'not_your_report' => 'You don’t review this person’s time.',
    ],

    'csv' => [
        'date' => 'Date',
        'member' => 'Member',
        'project' => 'Project',
        'task' => 'Task',
        'title' => 'Title',
        'hours' => 'Hours',
        'billable' => 'Billable',
        'note' => 'Note',
        'yes' => 'Yes',
        'no' => 'No',
    ],

    'mail' => [
        'open' => 'Open Time Tracker',
        'rejected' => [
            'subject' => ':reviewer sent back your timesheet for the week of :week',
            'body' => ':reviewer sent back your timesheet for the week of :week. Their note:',
        ],
        'long_timer' => [
            'subject' => 'Your timer on :task has been running for over :hours hours',
            'body' => 'Your timer on :task has been running for more than :hours hours. If you forgot it, stop it and fix the time.',
        ],
        'reminder' => [
            'subject' => 'Submit your timesheet for :company',
            'body' => 'Today is the last work day of the week starting :week. Please check your hours and submit your timesheet.',
        ],
    ],
];
