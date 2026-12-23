<?php

return [
    'saved' => 'حُفظت إعدادات الربط.',
    'test_passed' => 'الاتصال يعمل.',
    'reset_done' => 'أُزيل الربط. الاجتماعات التي أُنشئت من قبل تحتفظ بروابطها.',
    'organizer_connected' => 'رُبط حساب المنظِّم. يمكن الآن إنشاء الاجتماعات في :service.',
    'organizer_disconnected' => 'فُصل حساب المنظِّم.',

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
        'tenant_id' => 'معرّف المستأجر',
        'client_id' => 'معرّف التطبيق',
        'client_secret' => 'السر',
        'secret_expires_on' => 'تاريخ انتهاء السر',
        'enabled' => 'التشغيل والإيقاف',
        'organizer_email' => 'حساب المنظِّم',
        'hook_id' => 'عنوان الـ webhook',
        'secret' => 'سر الـ webhook',
    ],

    'github' => [
        'enabled' => 'تم تفعيل GitHub. الصق السر الظاهر بالأسفل في GitHub الآن، فلن يظهر مرة أخرى.',
        'resumed' => 'أُعيد تشغيل GitHub.',
        'rotated' => 'أُنشئ سر جديد. الصقه في GitHub الآن، فلن يظهر مرة أخرى، وقد توقّف السر القديم.',
        'paused' => 'أُوقف GitHub مؤقتًا. يُرفض ما يرسله حتى تعيد تشغيله.',
        'removed' => 'أُزيل GitHub. تبقى طلبات الدمج والـ commits المرتبطة بالمهام.',
        'merge_status' => 'اختر إحدى حالات هذا المشروع.',
    ],

    'reasons' => [
        'teams' => [
            'credentials' => 'لم تقبل Microsoft معرّف المستأجر أو معرّف التطبيق أو السر. راجعها، أو أنشئ سرًّا جديدًا إن انتهى.',
            'organizer' => 'توقّف تسجيل دخول حساب المنظِّم. اربطه مرة أخرى.',
            'permission' => 'ينقص التطبيقَ إذنٌ، أو لم تُمنح موافقة المسؤول. راجع أذونات الـ API في Azure.',
            'throttled' => 'Microsoft مشغولة بطلبات كثيرة. حاول بعد دقائق.',
            'unavailable' => 'تعذّر الوصول إلى Microsoft. حاول بعد دقائق.',
            'not_found' => 'لم يعثر Teams على هذا الاجتماع.',
            'rejected' => 'رفضت Microsoft الطلب.',
        ],
        'google_meet' => [
            'credentials' => 'لم تقبل Google معرّف التطبيق أو السر. راجعهما في Google Cloud console.',
            'organizer' => 'توقّف تسجيل دخول حساب المنظِّم. اربطه مرة أخرى.',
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
        'wrong_organizer' => 'سجّلت الدخول بحساب :actual، لكن حساب المنظِّم هو :expected. سجّل الدخول بحساب :expected.',
        'sign_in_cancelled' => 'أُلغي تسجيل الدخول، ولم يتغيّر شيء.',
    ],

    'mail' => [
        'open' => 'افتح صفحة الربط',
        'fallback' => 'إلى أن يُصلح، تستخدم الاجتماعات الجديدة رابطًا يُلصق يدويًا، وتبقى الاجتماعات السابقة تعمل.',
        'organizer' => [
            'subject' => ':service يحتاج إلى ربط حساب المنظِّم من جديد',
            'body' => 'يجب ربط حساب المنظِّم الذي تنشئ به :company اجتماعات :service مرة أخرى.',
        ],
        'credentials' => [
            'subject' => 'توقّف :service عن العمل في :company',
            'body' => 'توقّفت :vendor عن قبول بيانات التطبيق التي حفظتها :company لـ :service. ربما انتهى السر أو حُذف.',
        ],
        'secret_expiring' => [
            'subject' => 'سر :service ينتهي في :date',
            'body' => 'السر الذي تستخدمه :company لـ :service ينتهي في :date. أنشئ سرًّا جديدًا في Azure واحفظه في صفحة الربط قبل ذلك.',
        ],
    ],
];
