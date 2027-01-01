<?php

return [
    'sent' => 'أرسلنا طلبك.',
    'errors' => [
        'too_many' => 'الحد الأقصى :max نوعًا.',
        'approver' => 'اختر أحد موظفي الشركة.',
        'closed' => 'هذا النوع غير متاح للطلب الآن.',
        'decided' => 'تغيّرت حالة هذا الطلب. حدّث الصفحة.',
    ],
    'starters' => [
        'device' => ['name' => 'جهاز أو أدوات عمل', 'questions' => ['ماذا تحتاج؟', 'لماذا تحتاجه؟']],
        'letter' => ['name' => 'خطاب تعريف', 'questions' => ['الجهة الموجه إليها الخطاب', 'الغرض منه']],
        'training' => ['name' => 'تدريب أو دورة', 'questions' => ['اسم الدورة', 'التكلفة والموعد']],
        'details' => ['name' => 'تعديل بياناتي', 'questions' => ['ما الذي تريد تعديله؟', 'البيانات الصحيحة']],
    ],
    'mail' => [
        'waiting_subject' => 'طلب جديد من :name: :request',
        'waiting' => 'وصلك طلب «:request» من :name، وهو في انتظار قرارك.',
        'approved_subject' => 'تمت الموافقة على طلبك: :request',
        'approved' => 'تمت الموافقة على طلبك «:request».',
        'rejected_subject' => 'لم تتم الموافقة على طلبك: :request',
        'rejected' => 'لم تتم الموافقة على طلبك «:request».',
        'note' => 'ملاحظة: :note',
        'open' => 'افتح الطلبات',
    ],
];
