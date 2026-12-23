<?php

return [
    'title' => 'Company report',
    'period' => ':from to :to',
    'whole_company' => 'Whole company',
    'departments_scope' => 'Departments: :names',
    'generated' => 'Made on :date by :name',
    'no_department' => 'No department',
    'no_client' => 'No client',
    'none' => 'Nothing to show for this period.',
    'manager_note' => 'Hours count only the people in your departments.',

    'summary' => [
        'hours' => 'Hours logged',
        'billable' => 'Billable hours',
        'utilization' => 'Utilization',
        'completed' => 'Tasks finished',
        'overdue' => 'Overdue tasks',
    ],

    'sections' => [
        'projects' => 'Projects',
        'members' => 'People',
        'departments' => 'Departments',
        'clients' => 'Clients',
    ],

    'columns' => [
        'key' => 'Key',
        'project' => 'Project',
        'status' => 'Status',
        'progress' => 'Progress %',
        'tasks' => 'Tasks',
        'open' => 'Open',
        'overdue' => 'Overdue',
        'completed' => 'Finished in period',
        'hours' => 'Hours',
        'billable' => 'Billable hours',
        'capacity' => 'Working hours',
        'utilization' => 'Utilization %',
        'due' => 'Due',
        'member' => 'Person',
        'job_title' => 'Job title',
        'department' => 'Department',
        'people' => 'People',
        'client' => 'Client',
        'non_billable' => 'Non-billable hours',
    ],

    'statuses' => [
        'active' => 'Active',
        'on_hold' => 'On hold',
        'done' => 'Done',
    ],

    'queued' => 'This report is large, so we are preparing it. We will email you a link to download it in a few minutes.',

    'mail' => [
        'subject' => 'Your report is ready',
        'body' => 'The report you asked for (:period) is ready to download.',
        'download' => 'Download the report',
        'expires' => 'The link works for 2 days.',
    ],
];
