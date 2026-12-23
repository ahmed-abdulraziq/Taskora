<?php

return [
    'saved' => 'حُفظت إعدادات الربط.',
    'test_passed' => 'الاتصال يعمل.',
    'reset_done' => 'أُزيل الربط. الاجتماعات التي أُنشئت من قبل تحتفظ بروابطها.',
    'organizer_connected' => 'رُبط حساب المنظِّم. يمكن الآن إنشاء الاجتماعات في Teams.',
    'organizer_disconnected' => 'فُصل حساب المنظِّم.',

    'services' => [
        'teams' => 'Microsoft Teams',
    ],

    'fields' => [
        'tenant_id' => 'معرّف المستأجر',
        'client_id' => 'معرّف التطبيق',
        'client_secret' => 'السر',
        'secret_expires_on' => 'تاريخ انتهاء السر',
        'enabled' => 'التشغيل والإيقاف',
        'organizer_email' => 'حساب المنظِّم',
    ],

    'reasons' => [
        'credentials' => 'لم تقبل Microsoft معرّف المستأجر أو معرّف التطبيق أو السر. راجعها، أو أنشئ سرًّا جديدًا إن انتهى.',
        'organizer' => 'توقّف تسجيل دخول حساب المنظِّم. اربطه مرة أخرى.',
        'permission' => 'ينقص التطبيقَ إذنٌ، أو لم تُمنح موافقة المسؤول. راجع أذونات الـ API في Azure.',
        'throttled' => 'Microsoft مشغولة بطلبات كثيرة. حاول بعد دقائق.',
        'unavailable' => 'تعذّر الوصول إلى Microsoft. حاول بعد دقائق.',
        'not_found' => 'لم يعثر Teams على هذا الاجتماع.',
        'rejected' => 'رفضت Microsoft الطلب.',
    ],

    'errors' => [
        'not_set_up' => 'أدخل معرّف المستأجر ومعرّف التطبيق والسر أولًا.',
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
            'body' => 'توقّفت Microsoft عن قبول بيانات التطبيق التي حفظتها :company لـ :service. ربما انتهى السر.',
        ],
        'secret_expiring' => [
            'subject' => 'سر :service ينتهي في :date',
            'body' => 'السر الذي تستخدمه :company لـ :service ينتهي في :date. أنشئ سرًّا جديدًا في Azure واحفظه في صفحة الربط قبل ذلك.',
        ],
    ],
];
