<?php

return [
    'default_statuses' => [
        'todo' => 'للتنفيذ',
        'in_progress' => 'جاري التنفيذ',
        'review' => 'قيد المراجعة',
        'done' => 'تم',
    ],

    'created' => 'تم إنشاء المشروع.',
    'saved' => 'تم حفظ المشروع.',
    'archived' => 'تمت أرشفة المشروع.',
    'restored' => 'تمت استعادة المشروع.',
    'deleted' => 'تم حذف المشروع.',

    'milestones' => [
        'created' => 'أُضيفت المرحلة.',
        'deleted' => 'حُذفت المرحلة.',
    ],

    'errors' => [
        'key_taken' => 'هذا الرمز مستخدم لمشروع آخر في الشركة.',
        'guest_viewer_only' => 'الضيف يمكن أن يكون مشاهدًا فقط في المشروع.',
        'last_lead' => 'يجب أن يكون للمشروع قائد واحد على الأقل.',
        'last_done_status' => 'يجب أن يكون للمشروع حالة واحدة على الأقل من فئة "تم".',
        'status_has_tasks' => 'هذه الحالة فيها مهام. اختر حالة لنقلها إليها.',
        'archived' => 'هذا المشروع مؤرشف. استعده أولًا لتعديله.',
    ],

    // T-506: قناة Microsoft Teams الخاصة بالمشروع.
    'channel' => [
        'saved' => 'حُفظت قناة Teams.',
        'removed' => 'فُصلت قناة Teams.',
        'tested' => 'أُرسلت رسالة تجريبية إلى القناة.',
        'errors' => [
            'address' => 'الصق العنوان كما أعطاك إياه Workflows webhook الخاص بالقناة: لا يُقبل إلا عنوان HTTPS على خوادم Workflows من Microsoft.',
            'address_needed' => 'الصق عنوان webhook الخاص بالقناة أولًا.',
            'unreachable' => 'تعذّر الوصول إلى Teams.',
            'status' => 'ردّ Teams بالخطأ :status.',
        ],
        'card' => [
            'headings' => [
                'created' => 'مهمة جديدة',
                'completed' => 'اكتملت مهمة',
                'due_soon' => 'اقترب موعد مهمة',
            ],
            'project' => 'المشروع',
            'status' => 'الحالة',
            'assignees' => 'المسؤولون',
            'due' => 'الموعد',
            'open' => 'فتح المهمة',
            'open_project' => 'فتح المشروع',
            'test' => 'تم ربط Taskora: ستظهر هنا أخبار مشروع «:project».',
        ],
        'mail' => [
            'subject' => 'أُوقفت قناة Teams الخاصة بمشروع :project',
            'body' => 'فشلت ثلاث رسائل متتالية من مشروع :project (:company) إلى قناة Teams، فأوقف Taskora إرسالها. راجع عنوان webhook في إعدادات المشروع واحفظه لتشغيل القناة من جديد.',
            'action' => 'فتح إعدادات المشروع',
        ],
    ],

    'repositories' => [
        'linked' => 'تم ربط المستودع. سيظهر نشاطه في تبويب GitHub بالمشروع.',
        'unlinked' => 'أُلغي ربط المستودع. يبقى نشاطه السابق.',
        'errors' => [
            'name' => 'اكتبه بصيغة owner/name، مثل acme/website، أو الصق عنوانه على GitHub.',
            'linked' => 'هذا المستودع مرتبط بالمشروع بالفعل.',
            'limit' => 'يمكن ربط :limit مستودعًا بالمشروع كحد أقصى.',
        ],
    ],
];
