<?php

return [
    'uploaded' => '{1} File uploaded.|[2,*] :count files uploaded.',
    'trashed' => 'Moved to the trash. It stays there for 30 days.',
    'restored' => 'Restored.',
    'purged' => 'Deleted for good.',
    'version_restored' => 'Version :number is the current version again.',
    'shared' => 'Shared.',
    'reclaimed' => 'You have access again. This was recorded in the audit log.',
    'request_sent' => 'Request sent. You’ll get an email when someone answers.',
    'request_approved' => 'Request approved.',
    'request_rejected' => 'Request rejected.',
    'settings_saved' => 'File settings saved.',
    'handed_over_folder' => 'Files from :name',

    'roots' => [
        'company' => 'Company files',
        'department' => 'Department',
        'project' => 'Project',
        'mine' => 'My files',
        'personal_of' => 'Files of :name',
    ],

    'levels' => [
        'view' => 'Can view',
        'comment' => 'Can comment',
        'edit' => 'Can edit',
        'manage' => 'Can manage',
    ],

    'types' => [
        'folder' => 'Folder',
        'file' => 'File',
    ],

    'actions' => [
        'viewed' => 'Opened',
        'downloaded' => 'Downloaded',
        'uploaded' => 'Uploaded',
        'new_version' => 'Uploaded a new version',
        'version_restored' => 'Restored an older version',
        'created' => 'Created',
        'renamed' => 'Renamed',
        'moved' => 'Moved',
        'deleted' => 'Moved to the trash',
        'restored' => 'Restored from the trash',
        'purged' => 'Deleted for good',
        'shared' => 'Shared',
        'unshared' => 'Removed a share',
        'restricted' => 'Locked',
        'unrestricted' => 'Unlocked',
        'access_requested' => 'Asked for access',
        'request_approved' => 'Approved an access request',
        'request_rejected' => 'Rejected an access request',
        'access_reclaimed' => 'Owner took back access',
        'handed_over' => 'Received the files of someone who left',
    ],

    'csv' => [
        'when' => 'When',
        'person' => 'Person',
        'action' => 'Action',
        'item' => 'File or folder',
        'type' => 'Type',
        'details' => 'Details',
        'ip' => 'IP address',
    ],

    'errors' => [
        'too_big' => 'This file is too big. The limit is :limit MB per file.',
        'storage_full' => 'Your company’s storage (:limit MB) is full. Empty the trash or delete files to make room.',
        'file_too_big' => '“:name” is too big. The limit is :limit MB per file.',
        'infected' => '“:name” has a virus, so it wasn’t uploaded.',
        'scan_failed' => 'Files can’t be checked for viruses right now, so nothing was uploaded. Try again in a few minutes.',
        'bad_name' => 'Enter a name.',
        'in_trash' => 'This is in the trash. Restore it first.',
        'name_taken' => 'Something in this folder already has that name.',
        'bad_target' => 'Pick a folder to move it to.',
        'into_itself' => 'A folder can’t move into itself.',
        'root_fixed' => 'Main folders can’t be renamed, moved, locked or deleted.',
        'parent_in_trash' => 'The folder “:name” it was in is in the trash. Restore that first.',
        'unknown_version' => 'That version doesn’t belong to this file.',
        'expiry_past' => 'The end date must be today or later.',
        'guest_level' => 'Guests and people outside the company can only view or comment.',
        'share_self' => 'You already have access.',
        'external_off' => 'Sharing with people outside the company is turned off. An admin can turn it on.',
        'who' => 'Pick a person or enter an email.',
        'already_have' => 'You already have this access.',
        'request_closed' => 'This request was already answered.',
    ],

    'mail' => [
        'open' => 'Open',
        'review' => 'Review the request',
        'shared' => [
            'subject' => ':sharer shared “:name” with you',
            'body' => ':sharer shared “:name” with you on Taskora.',
            'expires' => 'Your access ends on :date.',
        ],
        'requested' => [
            'subject' => ':name asks for access to “:item”',
            'body' => ':name asks for “:level” access to “:item”.',
        ],
        'approved' => [
            'subject' => 'You have access to “:item”',
            'body' => ':reviewer approved your request for “:item”.',
        ],
        'rejected' => [
            'subject' => 'Your request for “:item” was declined',
            'body' => ':reviewer declined your request for access to “:item”.',
        ],
    ],
];
