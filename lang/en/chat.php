<?php

return [
    'folder' => 'Chat files',
    'just_you' => 'Just you',
    'someone' => 'Someone',
    'task_from_message' => 'Task from a chat message',
    'task_source' => 'From a chat message by :name.',
    'archived' => 'Room archived.',
    'restored' => 'Room restored.',
    'settings_saved' => 'Chat settings saved.',

    'errors' => [
        'not_a_member' => 'Someone on the list is not an active member of the company.',
        'guests_off' => 'Chat with guests is turned off for this company.',
        'guest_outside_projects' => 'Guests can only chat with people on their projects.',
        'not_yourself' => 'Pick someone other than yourself.',
        'pick_someone' => 'Pick at least one person.',
        'group_too_big' => 'A group chat can have up to :max people. Make a room instead.',
        'cannot_create_room' => 'You can\'t create rooms in this company.',
        'cannot_leave' => 'You can\'t leave this chat.',
        'not_in_chat' => 'That person is not in this chat.',
        'cannot_post' => 'You can\'t post in this chat.',
        'empty' => 'Write a message or attach a file.',
        'no_thread' => 'That message can\'t take replies.',
        'unknown_reaction' => 'That reaction isn\'t available.',
        'project_not_yours' => 'You can only add tasks to projects you can edit.',
    ],

    'mail' => [
        'digest_subject' => '{1} You have an unread chat message|[2,*] You have :count unread chat messages',
        'digest_intro' => 'Here is what you missed in chat:',
        'digest_more' => 'And :count more.',
        'open' => 'Open chat',
    ],
];
