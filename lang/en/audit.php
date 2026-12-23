<?php

return [
    'actions' => [
        'member' => [
            'role_changed' => 'Changed a role',
            'removed' => 'Removed a member',
            'left' => 'Left the company',
            'deactivated' => 'Deactivated a member',
            'reactivated' => 'Reactivated a member',
            'joined' => 'Joined by the company’s domain',
            'join_approved' => 'Approved a request to join',
            'join_rejected' => 'Turned down a request to join',
        ],
        'company' => [
            'ownership_transferred' => 'Handed over the company',
            'exported' => 'Exported the company’s data',
            'deleted' => 'Deleted the company',
            'restored' => 'Restored the company',
            'domain_verified' => 'Verified the company’s domain',
            'sign_in_rules' => 'Changed joining and sign-in rules',
            'updated' => 'Changed the company settings',
        ],
        'holiday' => [
            'added' => 'Added a holiday',
            'removed' => 'Removed a holiday',
        ],
        'channel' => [
            'connected' => 'Connected a project to a Teams channel',
            'removed' => 'Disconnected a project’s Teams channel',
            'turned_off' => 'A Teams channel turned off after failed messages',
        ],
        'repository' => [
            'linked' => 'Linked a GitHub repository to a project',
            'unlinked' => 'Unlinked a GitHub repository from a project',
        ],
        'project' => [
            'deleted' => 'Deleted a project',
        ],
        'role' => [
            'created' => 'Added a role',
            'updated' => 'Changed a role’s permissions',
            'deleted' => 'Deleted a role',
        ],
        'files' => [
            'shared' => 'Shared a file or folder',
            'unshared' => 'Stopped sharing',
            'access_reclaimed' => 'Took back access',
            'external_sharing' => 'Sharing outside the company',
        ],
        'chat' => [
            'message_removed' => 'Removed a chat message',
            'room_updated' => 'Changed a room',
            'member_removed' => 'Removed someone from a room',
            'room_archived' => 'Archived a room',
            'room_restored' => 'Restored a room',
        ],
        'timesheet' => [
            'reopened' => 'Reopened a timesheet',
        ],
        'integration' => [
            'updated' => 'Changed an integration',
            'reset' => 'Removed an integration',
            'organizer_connected' => 'Connected an organizer account',
            'organizer_disconnected' => 'Disconnected an organizer account',
        ],
        'erp' => [
            'enabled' => 'Turned the ERP section on',
            'disabled' => 'Turned the ERP section off',
            'settings_updated' => 'Changed the ERP’s settings',
            'document_issued' => 'Issued a document',
            'document_sent' => 'Sent a document to a client',
            'document_voided' => 'Cancelled a document',
            'payment_recorded' => 'Recorded a payment',
            'payment_removed' => 'Removed a payment',
            'expense_approved' => 'Approved an expense',
            'expense_reopened' => 'Took back an expense’s approval',
            'expense_reimbursed' => 'Paid back an expense',
            'cost_rate_set' => 'Set an hour’s cost',
            'cost_rate_removed' => 'Removed an hour’s cost',
        ],
    ],

    'details' => [
        'member' => [
            'role_changed' => ':member: :from to :to',
            'removed' => ':member (:role)',
            'left' => ':member',
            'deactivated' => ':member: :tasks open tasks to :heir',
            'reactivated' => ':member',
            'joined' => ':member',
            'join_approved' => ':member',
            'join_rejected' => ':member',
        ],
        'company' => [
            'ownership_transferred' => 'From :from to :to',
            'domain_verified' => ':domain',
            'sign_in_rules' => 'Joining: :join. Sign-in: :sso. Two-factor: :state',
            'updated' => ':fields',
        ],
        'holiday' => [
            'added' => ':name, :starts_on to :ends_on',
            'removed' => ':name, :starts_on to :ends_on',
        ],
        'channel' => [
            'connected' => ':name (:host)',
            'removed' => ':name',
            'turned_off' => ':name',
        ],
        'repository' => [
            'linked' => ':repository (:name)',
            'unlinked' => ':repository (:name)',
        ],
        'project' => [
            'deleted' => ':name (:key)',
        ],
        'role' => [
            'created' => ':name: :permissions permissions',
            'updated' => ':name: :permissions permissions',
            'deleted' => ':name (:members members)',
        ],
        'files' => [
            'shared' => '“:name” with :with, :level',
            'unshared' => '“:name” with :with',
            'access_reclaimed' => '“:name”',
            'external_sharing' => ':state',
        ],
        'chat' => [
            'message_removed' => '#:room: “:excerpt”',
            'room_updated' => '#:room',
            'member_removed' => '#:room: :user',
            'room_archived' => '#:room',
            'room_restored' => '#:room',
        ],
        'timesheet' => [
            'reopened' => ':user, week of :week_start: :reason',
        ],
        'integration' => [
            'updated' => ':service: :fields',
            'reset' => ':service',
            'organizer_connected' => ':service: :account',
            'organizer_disconnected' => ':service',
        ],
        'erp' => [
            'settings_updated' => ':fields',
            'document_issued' => ':number, :client: :total :currency',
            'document_sent' => ':number to :email',
            'document_voided' => ':number: :reason',
            'payment_recorded' => ':number: :amount :currency',
            'payment_removed' => ':number: :amount :currency',
            'expense_approved' => ':user: :amount :currency',
            'expense_reopened' => ':user: :amount :currency',
            'expense_reimbursed' => ':user: :amount :currency',
            'cost_rate_set' => ':user from :from',
            'cost_rate_removed' => ':user from :from',
        ],
    ],

    'on' => 'Turned on',
    'off' => 'Turned off',

    'csv' => [
        'when' => 'When',
        'person' => 'Person',
        'action' => 'Action',
        'details' => 'Details',
        'ip' => 'IP',
    ],
];
