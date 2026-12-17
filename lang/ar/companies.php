<?php

return [
    'roles' => [
        'owner' => 'المالك',
        'admin' => 'مسؤول',
        'manager' => 'مدير',
        'member' => 'عضو',
        'guest' => 'ضيف',
    ],

    'verify_email_first' => 'من فضلك أكّد بريدك الإلكتروني أولًا.',
    'saved' => 'تم حفظ إعدادات الشركة.',
    'member_updated' => 'تم تحديث بيانات العضو.',
    'member_removed' => 'تم إخراج العضو من الشركة.',
    'ownership_transferred' => 'تم نقل الملكية.',
    'invitation_sent' => 'تم إرسال الدعوة إلى :email.',

    'limits' => [
        'members' => 'وصلت الشركة للحد الأقصى وهو :limit عضو (مع الدعوات المعلّقة).',
        'departments' => 'وصلت الشركة للحد الأقصى وهو :limit قسم.',
        'companies' => 'يمكنك امتلاك :limit شركات كحد أقصى.',
    ],

    'errors' => [
        'role_not_allowed' => 'لا يمكنك منح هذا الدور.',
        'already_member' => 'هذا الشخص عضو في الشركة بالفعل.',
        'cannot_edit_member' => 'يمكنك تعديل الأعضاء الأقل منك في الدور فقط.',
        'last_owner' => 'يجب أن يكون للشركة مالك واحد على الأقل. انقل الملكية أولًا.',
        'cannot_transfer' => 'نقل الملكية يكون من المالك إلى عضو نشط آخر فقط.',
        'unknown_department' => 'هذا القسم غير موجود في الشركة.',
        'unknown_member' => 'هذا الشخص ليس عضوًا في الشركة.',
        'manager_self' => 'لا يمكن أن يكون الشخص مديرًا لنفسه.',
        'manager_cycle' => 'هذا سيصنع حلقة في التسلسل الإداري.',
        'department_cycle' => 'لا يمكن وضع القسم داخل نفسه أو داخل أحد أقسامه الفرعية.',
        'invitation_expired' => 'انتهت صلاحية هذه الدعوة. اطلب دعوة جديدة.',
        'invitation_used' => 'تم استخدام هذه الدعوة من قبل.',
        'invitation_other_email' => 'هذه الدعوة مرسلة إلى بريد إلكتروني آخر.',
    ],

    'invitation_mail' => [
        'subject' => ':inviter دعاك للانضمام إلى :company على Taskora',
        'greeting' => 'مرحبًا!',
        'body' => ':inviter دعاك للانضمام إلى :company على Taskora بدور :role.',
        'action' => 'قبول الدعوة',
        'expiry' => 'تنتهي صلاحية الدعوة خلال :days أيام. إذا لم تكن تتوقعها، تجاهل هذه الرسالة.',
    ],
];
