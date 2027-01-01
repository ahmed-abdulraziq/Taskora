<?php

return [
    'scheduled' => 'Meeting scheduled. Invites are on their way.',
    'updated' => 'Meeting updated.',
    'cancelled' => '{1} Meeting cancelled.|[2,*] :count meetings cancelled.',
    'settings_saved' => 'Meeting settings saved.',
    'minutes_saved' => 'Minutes saved.',
    'minutes_sent' => 'Minutes sent to the attendees.',
    'join' => 'Join',
    'minutes' => 'Minutes',
    'decisions' => 'Decisions',
    'action_items' => 'Action items',
    'task_from_meeting' => 'From the meeting ":title".',
    'time_note' => 'Meeting: :title',

    'responses' => [
        'pending' => 'No answer yet',
        'accepted' => 'Going',
        'tentative' => 'Maybe',
        'declined' => 'Not going',
    ],

    'summary' => [
        'used' => 'Added to the minutes.',
        'errors' => [
            'off' => 'Meeting summaries are off for this company.',
            'short' => 'That\'s too short to summarize. Paste the meeting\'s text or your notes.',
            'long' => 'That\'s too long: up to 200,000 characters, about three hours of talk. Summarize it in parts.',
            'pending' => 'A summary of this meeting is already being written.',
            'limit' => 'The company has used all its summaries for this month.',
            'gone' => 'This draft isn\'t there any more. Reload the page.',
            'full' => 'The minutes would be too long. Shorten the draft first.',
        ],
    ],

    'errors' => [
        'guests_attend_only' => 'Guests can attend meetings but not organize them.',
        'project_not_yours' => 'You can only set meetings for projects you work on.',
        'project_needed' => 'Pick one of your projects for this meeting.',
        'not_a_member' => 'Someone on the list is not an active member of the company.',
        'outside_your_people' => 'You can\'t invite :names to this meeting. Invite people from the project or your department.',
        'provider_unavailable' => 'That meeting place isn\'t available for this company.',
        'location_needed' => 'Write where the meeting is.',
        'link_needed' => 'Paste the meeting link.',
        'bad_time' => 'That start time isn\'t valid.',
        'until_before_start' => 'The series must end after the first meeting.',
        'series_too_long' => 'A series can run for up to a year and 100 meetings.',
        'series_empty' => 'No meetings fall in that range.',
        'cancelled' => 'This meeting was cancelled.',
        'bad_response' => 'Choose going, maybe or not going.',
        'minutes_empty' => 'Write the minutes, a decision or an action item first.',
        'minutes_closed' => 'The minutes were already sent and can\'t change.',
        'already_a_task' => 'This action item is already a task.',
        'task_needs_project' => 'Only meetings in a project can turn action items into tasks.',
        'assignee_not_in_project' => 'That person isn\'t on the project.',
        'not_started' => 'Attendance can be taken once the meeting starts.',
        'no_time_to_log' => 'There is no meeting time to log.',
        'task_not_in_project' => 'Pick a task from the meeting\'s project.',
        'not_online_link' => 'Paste a meeting link from :services.',
        'nothing_to_retry' => 'This meeting already has its :service link.',
        'no_attendance_report' => 'Attendance is read from :service once the meeting has started.',
        'sync_wait' => '{1} Attendance was just read. Try again in a minute.|[2,*] Attendance was just read. Try again in :count minutes.',
    ],

    'online' => [
        'created' => 'The :service meeting was made and its link added.',
        'still_failing' => ':service still refused. Link a meeting made in :service, or use a pasted link.',
        'linked' => ':service meeting linked. Attendees got the new link.',
        'no_report_yet' => ':service has no attendance report for this meeting yet.',
        'synced' => '{0} Attendance read: nobody joined.|{1} Attendance read: one person joined.|[2,*] Attendance read: :count people joined.',
    ],

    'mail' => [
        'open' => 'Open the meeting',
        'when' => 'When: :when',
        'where' => 'Where: :where',
        'answer' => 'Will you come?',
        'series' => 'Repeats: :count meetings until :until.',
        'invited' => [
            'subject' => 'Invitation: :title',
            'body' => ':organizer invited you to ":title".',
        ],
        'updated' => [
            'subject' => 'Updated: :title',
            'body' => ':organizer changed ":title".',
        ],
        'cancelled' => [
            'subject' => 'Cancelled: :title',
            'body' => ':organizer cancelled ":title".',
        ],
        'reminder' => [
            'subject' => 'Starting soon: :title',
            'body' => '":title" starts in 15 minutes (:when).',
        ],
        'minutes' => [
            'subject' => 'Minutes: :title',
            'body' => 'The minutes of ":title" (:when).',
        ],
    ],
];
