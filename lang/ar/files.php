<?php

return [
    'uploaded' => '{1} اترفع الملف.|[2,*] اترفع :count ملفات.',
    'trashed' => 'اتنقل لسلة المحذوفات، وهيفضل فيها 30 يوم.',
    'restored' => 'اترجّع.',
    'purged' => 'اتمسح نهائيًا.',
    'version_restored' => 'النسخة :number بقت النسخة الحالية تاني.',
    'shared' => 'اتشارك.',
    'reclaimed' => 'رجعتلك الصلاحية، والعملية اتسجلت في سجل المراجعة.',
    'request_sent' => 'الطلب اتبعت، وهيوصلك إيميل لما حد يرد.',
    'request_approved' => 'اتوافق على الطلب.',
    'request_rejected' => 'اترفض الطلب.',
    'settings_saved' => 'إعدادات الملفات اتحفظت.',
    'handed_over_folder' => 'ملفات :name',

    'roots' => [
        'company' => 'ملفات الشركة',
        'department' => 'القسم',
        'project' => 'المشروع',
        'mine' => 'ملفاتي',
        'personal_of' => 'ملفات :name',
    ],

    'levels' => [
        'view' => 'عرض',
        'comment' => 'تعليق',
        'edit' => 'تعديل',
        'manage' => 'إدارة',
    ],

    'types' => [
        'folder' => 'فولدر',
        'file' => 'ملف',
    ],

    'actions' => [
        'viewed' => 'فتح',
        'downloaded' => 'حمّل',
        'uploaded' => 'رفع',
        'new_version' => 'رفع نسخة جديدة',
        'version_restored' => 'رجّع نسخة قديمة',
        'created' => 'عمل',
        'renamed' => 'غيّر الاسم',
        'moved' => 'نقل',
        'deleted' => 'نقل لسلة المحذوفات',
        'restored' => 'رجّع من سلة المحذوفات',
        'purged' => 'مسح نهائيًا',
        'shared' => 'شارك',
        'unshared' => 'شال مشاركة',
        'restricted' => 'قفل',
        'unrestricted' => 'فتح القفل',
        'access_requested' => 'طلب صلاحية',
        'request_approved' => 'وافق على طلب صلاحية',
        'request_rejected' => 'رفض طلب صلاحية',
        'access_reclaimed' => 'المالك رجّع صلاحيته',
        'handed_over' => 'استلم ملفات حد ساب الشركة',
    ],

    'csv' => [
        'when' => 'الوقت',
        'person' => 'الشخص',
        'action' => 'العملية',
        'item' => 'الملف أو الفولدر',
        'type' => 'النوع',
        'details' => 'تفاصيل',
        'ip' => 'عنوان IP',
    ],

    'errors' => [
        'too_big' => 'الملف ده كبير. الحد :limit ميجا للملف.',
        'storage_full' => 'مساحة الشركة (:limit ميجا) خلصت. فضّي سلة المحذوفات أو امسح ملفات.',
        'file_too_big' => '«:name» كبير. الحد :limit ميجا للملف.',
        'infected' => '«:name» فيه فيروس، فمش هيترفع.',
        'scan_failed' => 'مش قادرين نفحص الملفات من الفيروسات دلوقتي، فمفيش حاجة اترفعت. جرّب تاني كمان شوية.',
        'bad_name' => 'اكتب اسم.',
        'in_trash' => 'ده في سلة المحذوفات. رجّعه الأول.',
        'name_taken' => 'فيه حاجة في الفولدر ده بنفس الاسم.',
        'bad_target' => 'اختار الفولدر اللي هتنقله فيه.',
        'into_itself' => 'مينفعش تنقل فولدر جوه نفسه.',
        'root_fixed' => 'الفولدرات الأساسية مينفعش يتغير اسمها أو تتنقل أو تتقفل أو تتمسح.',
        'parent_in_trash' => 'الفولدر «:name» اللي كان فيه موجود في سلة المحذوفات. رجّعه الأول.',
        'unknown_version' => 'النسخة دي مش بتاعة الملف ده.',
        'expiry_past' => 'تاريخ الانتهاء لازم يكون النهارده أو بعد كده.',
        'guest_level' => 'الضيوف واللي برا الشركة يقدروا يعرضوا أو يعلّقوا بس.',
        'share_self' => 'انت عندك صلاحية أصلًا.',
        'external_off' => 'المشاركة مع ناس برا الشركة مقفولة. الـ Admin يقدر يفتحها.',
        'who' => 'اختار شخص أو اكتب إيميل.',
        'already_have' => 'انت عندك الصلاحية دي أصلًا.',
        'request_closed' => 'الطلب ده اترد عليه قبل كده.',
    ],

    'mail' => [
        'open' => 'افتح',
        'review' => 'راجع الطلب',
        'shared' => [
            'subject' => ':sharer شارك معاك «:name»',
            'body' => ':sharer شارك معاك «:name» على Taskora.',
            'expires' => 'الصلاحية بتنتهي يوم :date.',
        ],
        'requested' => [
            'subject' => ':name بيطلب صلاحية على «:item»',
            'body' => ':name بيطلب صلاحية «:level» على «:item».',
        ],
        'approved' => [
            'subject' => 'بقى عندك صلاحية على «:item»',
            'body' => ':reviewer وافق على طلبك لـ «:item».',
        ],
        'rejected' => [
            'subject' => 'طلبك لـ «:item» اترفض',
            'body' => ':reviewer رفض طلب الصلاحية بتاعك على «:item».',
        ],
    ],
];
