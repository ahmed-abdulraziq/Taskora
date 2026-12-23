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
        'role_beyond_yours' => 'You can’t give this role: it has permissions you don’t have.',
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
        'done' => ':company is closed. It’s erased for good in :days days; until then you can restore it here.',
        'restored' => ':company is back, with everything in it.',
        'mail' => [
            'subject' => ':company will be deleted on :date',
            'body' => ':by deleted :company. It’s closed for everyone now, and on :date it’s erased for good with every project, task, time entry, meeting, message and file in it.',
            'restore' => 'Restore the company',
            'after' => 'Until then, any Owner of :company can restore it from this link.',
        ],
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

    // Verified domain, joining by it, required sign-in (T-119, T-121).
    'security' => [
        'saved' => 'Security settings saved.',
        'verified' => ':domain is verified.',
        'join_policies' => [
            'off' => 'Off',
            'auto' => 'Join as Members',
            'request' => 'Ask to join',
        ],
        'providers' => [
            'none' => 'Any way',
            'google' => 'Google',
            'microsoft' => 'Microsoft',
        ],
        'errors' => [
            'no_domain' => 'Add the company’s email domain in the company settings first.',
            'public_domain' => ':domain is open to anyone, so it can’t be verified for one company.',
            'domain_taken' => ':domain is already verified by another company.',
            'record_missing' => 'The TXT record wasn’t found on :domain yet. DNS changes can take up to a few hours.',
            'verify_first' => 'Verify the company’s domain first.',
            'provider_off' => 'Signing in with :provider isn’t set up on this Taskora yet.',
            'two_factor_first' => 'Turn on two-factor sign-in for your own account first, in Settings → Security.',
            'link_first' => 'Link your own :provider account first, in Settings → Connected accounts, so you aren’t locked out.',
        ],
        'blocked' => [
            'sso' => ':company asks everyone to sign in with the company’s account.',
            'two_factor' => ':company asks everyone who signs in with a password to turn on two-factor sign-in.',
        ],
    ],

    'join' => [
        'requested' => 'Your request to join :company was sent.',
        'approved' => ':name joined the company.',
        'rejected' => 'The request from :name was turned down.',
        'errors' => [
            'not_allowed' => 'You can’t join this company with your email address.',
            'decided' => 'This request was already answered.',
        ],
        'mail' => [
            'requested' => [
                'subject' => ':name asked to join :company',
                'body' => ':name (:email) signed up with your company’s email domain and asked to join :company.',
                'action' => 'Review the request',
            ],
            'approved' => [
                'subject' => 'You joined :company on Taskora',
                'body' => 'Your request to join :company was approved.',
                'action' => 'Open :company',
            ],
        ],
    ],

    // The company's own roles (T-509).
    'custom_roles' => [
        'created' => 'The role “:name” was added.',
        'updated' => 'The role “:name” was saved.',
        'deleted' => 'The role “:name” was deleted. :n members went back to the Member role.',
        'errors' => [
            'beyond_yours' => 'You can only give permissions you have yourself.',
            'taken' => 'There is already a role with this name.',
            'limit' => 'A company can have up to :n roles.',
        ],
    ],

    'holidays' => [
        'added' => 'Added the holiday “:name”.',
        'removed' => 'Removed the holiday “:name”.',
        'errors' => [
            'ends_before_start' => 'The last day can’t be before the first.',
            'too_long' => 'A holiday can last :n days at most.',
        ],
    ],

    // Company settings, as the audit log names them.
    'fields' => [
        'name' => 'Name',
        'logo' => 'Logo',
        'domain' => 'Domain',
        'industry' => 'Industry',
        'size' => 'Size',
        'country' => 'Country',
        'timezone' => 'Time zone',
        'locale' => 'Language',
        'work_week' => 'Work week',
        'week_starts_on' => 'First day of the week',
        'work_hours' => 'Working day',
    ],
];
