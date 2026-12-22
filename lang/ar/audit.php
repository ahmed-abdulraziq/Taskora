<?php

return [
    'actions' => [
        'member' => [
            'role_changed' => 'تغيير دور',
            'removed' => 'إزالة عضو',
            'left' => 'مغادرة الشركة',
        ],
        'company' => [
            'ownership_transferred' => 'نقل ملكية الشركة',
            'exported' => 'تصدير بيانات الشركة',
        ],
        'project' => [
            'deleted' => 'حذف مشروع',
        ],
        'files' => [
            'shared' => 'مشاركة ملف أو مجلد',
            'unshared' => 'إيقاف مشاركة',
            'access_reclaimed' => 'استعادة صلاحية',
            'external_sharing' => 'المشاركة خارج الشركة',
        ],
        'chat' => [
            'message_removed' => 'حذف رسالة محادثة',
            'room_updated' => 'تعديل غرفة',
            'member_removed' => 'إزالة شخص من غرفة',
            'room_archived' => 'أرشفة غرفة',
            'room_restored' => 'استعادة غرفة',
        ],
        'timesheet' => [
            'reopened' => 'إعادة فتح أسبوع ساعات عمل',
        ],
    ],

    'details' => [
        'member' => [
            'role_changed' => ':member: من :from إلى :to',
            'removed' => ':member (:role)',
            'left' => ':member',
        ],
        'company' => [
            'ownership_transferred' => 'من :from إلى :to',
        ],
        'project' => [
            'deleted' => ':name (:key)',
        ],
        'files' => [
            'shared' => '«:name» مع :with، :level',
            'unshared' => '«:name» مع :with',
            'access_reclaimed' => '«:name»',
            'external_sharing' => ':state',
        ],
        'chat' => [
            'message_removed' => '#:room: «:excerpt»',
            'room_updated' => '#:room',
            'member_removed' => '#:room: :user',
            'room_archived' => '#:room',
            'room_restored' => '#:room',
        ],
        'timesheet' => [
            'reopened' => ':user، أسبوع :week_start: :reason',
        ],
    ],

    'on' => 'تم تفعيلها',
    'off' => 'تم إيقافها',

    'csv' => [
        'when' => 'الوقت',
        'person' => 'الشخص',
        'action' => 'الإجراء',
        'details' => 'التفاصيل',
        'ip' => 'IP',
    ],
];
