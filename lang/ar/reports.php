<?php

return [
    'title' => 'تقرير الشركة',
    'period' => 'من :from إلى :to',
    'whole_company' => 'الشركة كلها',
    'departments_scope' => 'الأقسام: :names',
    'generated' => 'أُعدّ في :date بواسطة :name',
    'no_department' => 'بدون قسم',
    'no_client' => 'بدون عميل',
    'none' => 'لا يوجد ما يُعرض في هذه الفترة.',
    'manager_note' => 'الساعات تشمل الأشخاص في أقسامك فقط.',

    'summary' => [
        'hours' => 'الساعات المسجلة',
        'billable' => 'الساعات المدفوعة',
        'utilization' => 'نسبة الاستغلال',
        'completed' => 'المهام المنجزة',
        'overdue' => 'المهام المتأخرة',
    ],

    'sections' => [
        'projects' => 'المشاريع',
        'members' => 'الأشخاص',
        'departments' => 'الأقسام',
        'clients' => 'العملاء',
    ],

    'columns' => [
        'key' => 'الرمز',
        'project' => 'المشروع',
        'status' => 'الحالة',
        'progress' => 'نسبة الإنجاز %',
        'tasks' => 'المهام',
        'open' => 'مفتوحة',
        'overdue' => 'متأخرة',
        'completed' => 'أُنجزت في الفترة',
        'hours' => 'الساعات',
        'billable' => 'الساعات المدفوعة',
        'capacity' => 'ساعات العمل',
        'utilization' => 'نسبة الاستغلال %',
        'due' => 'الاستحقاق',
        'member' => 'الشخص',
        'job_title' => 'المسمى الوظيفي',
        'department' => 'القسم',
        'people' => 'الأشخاص',
        'client' => 'العميل',
        'non_billable' => 'الساعات غير المدفوعة',
    ],

    'statuses' => [
        'active' => 'نشط',
        'on_hold' => 'متوقف مؤقتًا',
        'done' => 'مكتمل',
    ],

    'queued' => 'هذا التقرير كبير، لذلك نجهّزه الآن. سنرسل لك رابط تنزيله بالبريد خلال دقائق.',

    'mail' => [
        'subject' => 'تقريرك جاهز',
        'body' => 'التقرير الذي طلبته (:period) جاهز للتنزيل.',
        'download' => 'تنزيل التقرير',
        'expires' => 'يعمل الرابط لمدة يومين.',
    ],
];
