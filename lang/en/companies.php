<?php

return [
    'roles' => [
        'owner' => 'Owner',
        'admin' => 'Admin',
        'manager' => 'Manager',
        'member' => 'Member',
        'guest' => 'Guest',
    ],

    'verify_email_first' => 'Please verify your email address first.',
    'saved' => 'Company settings saved.',
    'member_updated' => 'Member updated.',
    'member_removed' => 'Member removed from the company.',
    'member_deactivated' => ':name was deactivated and signed out. :tasks open tasks were handed over.',
    'member_reactivated' => ':name can sign in to the company again.',
    'ownership_transferred' => 'Ownership transferred.',
    'invitation_sent' => 'Invitation sent to :email.',

    'limits' => [
        'members' => 'This company has reached its limit of :limit members (pending invitations included).',
        'departments' => 'This company has reached its limit of :limit departments.',
        'projects' => 'This company has reached its limit of :limit active projects. Archive one to free a place.',
        'companies' => 'You can own up to :limit companies.',
    ],

    'import' => [
        'too_many' => 'A file can have up to :max people. Split it into smaller files.',
        'empty' => 'The file has no rows to invite.',
        'sent' => ':sent invitations sent.',
        'sent_skipped' => ':sent invitations sent; :skipped rows skipped.',
        'errors' => [
            'email' => 'Not a valid email address.',
            'duplicate' => 'This email is in the file twice.',
            'member' => 'Already a member of the company.',
            'role' => 'Unknown role. Use Admin, Manager, Member or Guest.',
            'role_not_allowed' => 'You can’t give this role.',
            'department' => 'No department with this name.',
            'limit' => 'Over the company’s limit of :limit members.',
        ],
    ],

    'errors' => [
        'role_not_allowed' => 'You can’t give this role.',
        'already_member' => 'This person is already a member of the company.',
        'cannot_edit_member' => 'You can only change members whose role is below yours.',
        'last_owner' => 'A company needs at least one owner. Transfer ownership first.',
        'hand_over' => 'Pick an active member, other than this person, to take their open tasks.',
        'cannot_transfer' => 'Ownership can only go from the owner to another active member.',
        'unknown_department' => 'This department doesn’t exist in the company.',
        'unknown_member' => 'This person isn’t a member of the company.',
        'manager_self' => 'Someone can’t be their own manager.',
        'manager_cycle' => 'This would make a loop in the reporting line.',
        'department_cycle' => 'A department can’t be inside itself or one of its sub-departments.',
        'invitation_expired' => 'This invitation has expired. Ask for a new one.',
        'invitation_used' => 'This invitation has already been used.',
        'invitation_other_email' => 'This invitation was sent to a different email address.',
    ],

    'invitation_mail' => [
        'subject' => ':inviter invited you to :company on Taskora',
        'greeting' => 'Hello!',
        'body' => ':inviter invited you to join :company on Taskora as :role.',
        'action' => 'Accept invitation',
        'expiry' => 'This invitation expires in :days days. If you weren’t expecting it, you can ignore this email.',
    ],

    'delete' => [
        'name_mismatch' => 'Type the company’s name exactly as it is.',
        'done' => ':company and everything in it were deleted.',
    ],

    'export' => [
        'started' => 'We’re packing your company’s data. You’ll get an email with a link when it’s ready.',
        'mail' => [
            'subject' => 'Your :company export is ready',
            'body' => 'The data of :company is packed in a ZIP file: its projects, tasks, time, meetings, files and audit log.',
            'download' => 'Download the export',
            'expires' => 'The link works for 48 hours, for the company’s Owners.',
        ],
    ],
];
