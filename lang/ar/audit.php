<?php

return [
    'actions' => [
        'member' => [
            'role_changed' => 'تغيير دور',
            'removed' => 'إزالة عضو',
            'left' => 'مغادرة الشركة',
            'deactivated' => 'إيقاف عضو',
            'reactivated' => 'إعادة تفعيل عضو',
            'joined' => 'انضمام عبر دومين الشركة',
            'join_approved' => 'قبول طلب انضمام',
            'join_rejected' => 'رفض طلب انضمام',
        ],
        'company' => [
            'ownership_transferred' => 'نقل ملكية الشركة',
            'exported' => 'تصدير بيانات الشركة',
            'deleted' => 'حذف الشركة',
            'restored' => 'استعادة الشركة',
            'domain_verified' => 'توثيق دومين الشركة',
            'sign_in_rules' => 'تغيير قواعد الانضمام وتسجيل الدخول',
            'updated' => 'تغيير إعدادات الشركة',
        ],
        'holiday' => [
            'added' => 'إضافة إجازة رسمية',
            'removed' => 'حذف إجازة رسمية',
        ],
        'channel' => [
            'connected' => 'ربط مشروع بقناة Teams',
            'removed' => 'فصل قناة Teams عن مشروع',
            'turned_off' => 'توقّف قناة Teams بعد فشل الرسائل',
        ],
        'repository' => [
            'linked' => 'ربط مستودع GitHub بمشروع',
            'unlinked' => 'إلغاء ربط مستودع GitHub بمشروع',
        ],
        'project' => [
            'deleted' => 'حذف مشروع',
        ],
        'role' => [
            'created' => 'إضافة دور',
            'updated' => 'تغيير صلاحيات دور',
            'deleted' => 'حذف دور',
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
        'integration' => [
            'updated' => 'تعديل ربط',
            'reset' => 'إزالة ربط',
            'organizer_connected' => 'ربط حساب منظِّم',
            'organizer_disconnected' => 'فصل حساب منظِّم',
        ],
    ],

    'details' => [
        'member' => [
            'role_changed' => ':member: من :from إلى :to',
            'removed' => ':member (:role)',
            'left' => ':member',
            'deactivated' => ':member: :tasks مهام مفتوحة إلى :heir',
            'reactivated' => ':member',
            'joined' => ':member',
            'join_approved' => ':member',
            'join_rejected' => ':member',
        ],
        'company' => [
            'ownership_transferred' => 'من :from إلى :to',
            'domain_verified' => ':domain',
            'sign_in_rules' => 'الانضمام: :join. الدخول: :sso. التحقق بخطوتين: :state',
            'updated' => ':fields',
        ],
        'holiday' => [
            'added' => ':name، من :starts_on إلى :ends_on',
            'removed' => ':name، من :starts_on إلى :ends_on',
        ],
        'channel' => [
            'connected' => ':name (:host)',
            'removed' => ':name',
            'turned_off' => ':name',
        ],
        'repository' => [
            'linked' => ':repository (:name)',
            'unlinked' => ':repository (:name)',
        ],
        'project' => [
            'deleted' => ':name (:key)',
        ],
        'role' => [
            'created' => ':name: :permissions صلاحيات',
            'updated' => ':name: :permissions صلاحيات',
            'deleted' => ':name (:members أعضاء)',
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
        'integration' => [
            'updated' => ':service: :fields',
            'reset' => ':service',
            'organizer_connected' => ':service: :account',
            'organizer_disconnected' => ':service',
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
