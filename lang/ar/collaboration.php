<?php

return [
    'someone' => 'شخص ما',
    'preferences_saved' => 'تم حفظ إعدادات الإشعارات.',

    'errors' => [
        'empty' => 'اكتب تعليقًا أو أرفق ملفًا.',
    ],

    'mail' => [
        'subject' => '{1} لديك إشعار جديد في Taskora|[2,*] لديك :count إشعارات جديدة في Taskora',
        'intro' => 'إليك ما حدث أثناء غيابك:',
        'more' => 'و:count غيرها.',
        'open' => 'فتح الإشعارات',
        // By type: task.assigned is under task, then assigned.
        'lines' => [
            'task' => [
                'assigned' => 'أسند :by إليك المهمة :ref: :title',
                'assigned_many' => 'أسند :by إليك :count مهام في :title',
                'due_soon' => 'موعد تسليم :ref هو :date: :title',
            ],
            'comment' => [
                'mentioned' => 'أشار :by إليك في :ref: :title',
            ],
            'meeting' => [
                'invited' => 'تمت دعوتك إلى :title',
            ],
            'github' => [
                'activity' => ':by في :repository (:ref): :title',
            ],
        ],
    ],

    // Notifications on the phone (T-705); the rest use mail.lines.
    'push' => [
        'meeting_reminder' => 'يبدأ خلال :minutes دقيقة',
        'sent_files' => 'أرسل ملفًا',
    ],
];
