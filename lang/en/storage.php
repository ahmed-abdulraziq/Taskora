<?php

// A company's own online storage (Settings → Storage).
return [
    'connected' => ':service is connected. New files go there from now on.',
    'works' => 'It works: a test file was stored, read back and deleted.',
    'used' => 'New files go to :service from now on.',
    'removed' => 'Removed.',
    'changed' => 'The company\'s storage changed during the upload. Upload the file again.',
    'move_started' => 'Moving files. It goes on in the background.',
    'upload_failed' => 'Couldn\'t store the file in your company\'s :service. :reason',
    'unreachable' => 'Couldn\'t reach your company\'s storage. Try again in a few minutes.',

    'fields' => [
        'bucket' => 'name',
        'region' => 'region',
        'account' => 'account',
        'key' => 'access key',
        'secret' => 'secret key',
    ],

    // Why a company's own storage refused (StorageException).
    'problems' => [
        'credentials' => 'It doesn\'t accept the key or the sign-in. Check them, or connect it again.',
        'permission' => 'It doesn\'t let Taskora read, write and delete files. Check the permissions of the key or the account.',
        'place' => 'The bucket, container or site wasn\'t found. Check its name.',
        'region' => 'The bucket is in another region. Check the region.',
        'full' => 'The storage is full.',
        'too_big' => 'The file is bigger than this service takes.',
        'throttled' => 'The service is busy with too many requests. Try again in a few minutes.',
        'unavailable' => 'The service couldn\'t be reached. Try again in a few minutes.',
        'not_found' => 'The file or folder wasn\'t found there.',
        'rejected' => 'The service refused the request.',
    ],

    'errors' => [
        'cancelled' => 'The sign-in was cancelled. Nothing was connected.',
        'site' => 'Enter the address of a SharePoint site, such as https://contoso.sharepoint.com/sites/files.',
        'has_files' => 'This storage is in use or still holds files. Pick another place for new files, and move its files there first.',
        'moving' => 'Files are being moved already.',
        'no_room' => 'Your plan\'s space on Taskora is too small for the files in your own storage.',
    ],

    'mail' => [
        'subject' => ':company: files can\'t be stored in :service',
        'body' => ':company keeps its files in its own :service, and it stopped working:',
        'fallback' => 'Uploads fail until it is fixed. You can also go back to Taskora\'s storage for new files.',
        'open' => 'Open storage settings',
    ],
];
