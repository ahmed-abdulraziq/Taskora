<?php

return [
    'scheduled' => 'الاجتماع اتحدد، والدعوات في الطريق.',
    'updated' => 'الاجتماع اتعدل.',
    'cancelled' => '{1} الاجتماع اتلغى.|[2,*] اتلغى :count اجتماعات.',
    'settings_saved' => 'إعدادات الاجتماعات اتحفظت.',
    'minutes_saved' => 'المحضر اتحفظ.',
    'minutes_sent' => 'المحضر اتبعت للحضور.',
    'join' => 'انضم',
    'minutes' => 'المحضر',
    'decisions' => 'القرارات',
    'action_items' => 'المطلوب تنفيذه',
    'task_from_meeting' => 'من اجتماع ":title".',
    'time_note' => 'اجتماع: :title',

    'responses' => [
        'pending' => 'لسه مردش',
        'accepted' => 'هحضر',
        'tentative' => 'يمكن',
        'declined' => 'مش هحضر',
    ],

    'errors' => [
        'guests_attend_only' => 'الضيوف بيحضروا الاجتماعات بس، ومبيعملوهاش.',
        'project_not_yours' => 'تقدر تعمل اجتماعات للمشاريع اللي انت شغال فيها بس.',
        'project_needed' => 'اختار مشروع من مشاريعك للاجتماع ده.',
        'not_a_member' => 'في حد في القايمة مش عضو نشط في الشركة.',
        'outside_your_people' => 'مينفعش تدعي :names للاجتماع ده. ادعي ناس من المشروع أو من قسمك.',
        'provider_unavailable' => 'مكان الاجتماع ده مش متاح للشركة.',
        'location_needed' => 'اكتب مكان الاجتماع.',
        'link_needed' => 'حط لينك الاجتماع.',
        'bad_time' => 'معاد البداية مش صحيح.',
        'until_before_start' => 'السلسلة لازم تخلص بعد أول اجتماع.',
        'series_too_long' => 'السلسلة أقصاها سنة و100 اجتماع.',
        'series_empty' => 'مفيش اجتماعات في الفترة دي.',
        'cancelled' => 'الاجتماع ده اتلغى.',
        'bad_response' => 'اختار هحضر أو يمكن أو مش هحضر.',
        'minutes_empty' => 'اكتب المحضر أو قرار أو مهمة الأول.',
        'minutes_closed' => 'المحضر اتبعت خلاص ومينفعش يتغير.',
        'already_a_task' => 'البند ده اتحول لمهمة قبل كده.',
        'task_needs_project' => 'الاجتماعات اللي في مشروع بس هي اللي بنودها تتحول لمهام.',
        'assignee_not_in_project' => 'الشخص ده مش في المشروع.',
        'not_started' => 'الحضور بيتسجل لما الاجتماع يبدأ.',
        'no_time_to_log' => 'مفيش وقت اجتماع يتسجل.',
        'task_not_in_project' => 'اختار مهمة من مشروع الاجتماع.',
    ],

    'mail' => [
        'open' => 'افتح الاجتماع',
        'when' => 'المعاد: :when',
        'where' => 'المكان: :where',
        'answer' => 'هتحضر؟',
        'series' => 'بيتكرر: :count اجتماعات لحد :until.',
        'invited' => [
            'subject' => 'دعوة: :title',
            'body' => ':organizer دعاك لاجتماع ":title".',
        ],
        'updated' => [
            'subject' => 'تعديل: :title',
            'body' => ':organizer عدّل اجتماع ":title".',
        ],
        'cancelled' => [
            'subject' => 'اتلغى: :title',
            'body' => ':organizer لغى اجتماع ":title".',
        ],
        'reminder' => [
            'subject' => 'قرب يبدأ: :title',
            'body' => 'اجتماع ":title" هيبدأ كمان 15 دقيقة (:when).',
        ],
        'minutes' => [
            'subject' => 'المحضر: :title',
            'body' => 'محضر اجتماع ":title" (:when).',
        ],
    ],
];
