<?php

return [
    'saved' => 'حُفظت إعدادات الربط.',
    'test_passed' => 'الاتصال يعمل.',
    'reset_done' => 'أُزيل الربط. الاجتماعات التي أُنشئت من قبل تحتفظ بروابطها.',
    'organizer_connected' => 'رُبط الـ Organizer account. يمكن الآن إنشاء الاجتماعات في :service.',
    'organizer_disconnected' => 'فُصل الـ Organizer account.',

    'services' => [
        'teams' => 'Microsoft Teams',
        'google_meet' => 'Google Meet',
        'github' => 'GitHub',
    ],

    'vendors' => [
        'teams' => 'Microsoft',
        'google_meet' => 'Google',
    ],

    'fields' => [
        'tenant_id' => 'Directory (tenant) ID',
        'client_id' => 'Client ID',
        'client_secret' => 'Client secret',
        'secret_expires_on' => 'تاريخ انتهاء الـ Client secret',
        'enabled' => 'التشغيل والإيقاف',
        'organizer_email' => 'Organizer account',
        'hook_id' => 'Webhook URL',
        'secret' => 'Webhook secret',
    ],

    'github' => [
        'enabled' => 'تم تفعيل GitHub. الصق الـ Webhook secret الظاهر بالأسفل في GitHub الآن، فلن يظهر مرة أخرى.',
        'resumed' => 'أُعيد تشغيل GitHub.',
        'rotated' => 'أُنشئ Webhook secret جديد. الصقه في GitHub الآن، فلن يظهر مرة أخرى، وقد توقّف القديم.',
        'paused' => 'أُوقف GitHub مؤقتًا. يُرفض ما يرسله حتى تعيد تشغيله.',
        'removed' => 'أُزيل GitHub. تبقى طلبات الدمج والـ commits المرتبطة بالمهام.',
        'merge_status' => 'اختر إحدى حالات هذا المشروع.',
    ],

    'reasons' => [
        'teams' => [
            'credentials' => 'لم تقبل Microsoft الـ Directory (tenant) ID أو الـ Application (client) ID أو الـ Client secret. راجعها، وتأكد أنك نسخت خانة Value وليس Secret ID، أو أنشئ Client secret جديدًا إن انتهى.',
            'organizer' => 'توقّف تسجيل دخول الـ Organizer account. اربطه مرة أخرى.',
            'permission' => 'ينقص التطبيقَ إذنٌ، أو لم يُمنح Admin consent. راجع API permissions في Azure.',
            'throttled' => 'Microsoft مشغولة بطلبات كثيرة. حاول بعد دقائق.',
            'unavailable' => 'تعذّر الوصول إلى Microsoft. حاول بعد دقائق.',
            'not_found' => 'لم يعثر Teams على هذا الاجتماع.',
            'rejected' => 'رفضت Microsoft الطلب.',
        ],
        'google_meet' => [
            'credentials' => 'لم تقبل Google الـ Client ID أو الـ Client secret. راجعهما في Google Cloud console.',
            'organizer' => 'توقّف تسجيل دخول الـ Organizer account. اربطه مرة أخرى.',
            'permission' => 'رفضت Google الطلب: إما أن إحدى الواجهات (API) غير مفعّلة في مشروع Google Cloud، أو أُلغي تحديد أحد الأذونات عند تسجيل الدخول.',
            'throttled' => 'Google مشغولة بطلبات كثيرة. حاول بعد دقائق.',
            'unavailable' => 'تعذّر الوصول إلى Google. حاول بعد دقائق.',
            'not_found' => 'لم يعثر Google Meet على هذا الاجتماع.',
            'rejected' => 'رفضت Google الطلب.',
        ],
    ],

    'errors' => [
        'not_set_up' => 'أدخل بيانات التطبيق أولًا.',
        'test_first' => 'احفظ بيانات تنجح في اختبار الاتصال أولًا.',
        'wrong_organizer' => 'سجّلت الدخول بحساب :actual، لكن الـ Organizer account هو :expected. سجّل الدخول بحساب :expected.',
        'sign_in_cancelled' => 'أُلغي تسجيل الدخول، ولم يتغيّر شيء.',
    ],

    'mail' => [
        'open' => 'افتح صفحة الربط',
        'fallback' => 'إلى أن يُصلح، تستخدم الاجتماعات الجديدة رابطًا يُلصق يدويًا، وتبقى الاجتماعات السابقة تعمل.',
        'organizer' => [
            'subject' => ':service يحتاج إلى ربط الـ Organizer account من جديد',
            'body' => 'يجب ربط الـ Organizer account الذي تنشئ به :company اجتماعات :service مرة أخرى.',
        ],
        'credentials' => [
            'subject' => 'توقّف :service عن العمل في :company',
            'body' => 'توقّفت :vendor عن قبول بيانات التطبيق التي حفظتها :company لـ :service. ربما انتهى الـ Client secret أو حُذف.',
        ],
        'secret_expiring' => [
            'subject' => 'الـ Client secret الخاص بـ :service ينتهي في :date',
            'body' => 'الـ Client secret الذي تستخدمه :company لـ :service ينتهي في :date. أنشئ Client secret جديدًا في Azure واحفظه في صفحة الربط قبل ذلك.',
        ],
    ],
];
