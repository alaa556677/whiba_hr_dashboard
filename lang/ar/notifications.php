<?php

return [
    'check_in_recorded' => ['title' => 'تم تسجيل الحضور', 'body' => 'تم تسجيل حضورك الساعة :time · :site'],
    'check_out_recorded' => ['title' => 'تم تسجيل الانصراف', 'body' => 'تم تسجيل انصرافك الساعة :time · :site'],
    'missing_checkout' => ['title' => 'لم يتم تسجيل الانصراف', 'body' => 'لا يوجد تسجيل انصراف يوم :date، قدّم طلب تصحيح بصمة إذا نسيت.'],
    'late_allowance_left' => ['title' => 'تأخير', 'body' => 'متبقٍ لك :minutes دقيقة من سماحية التأخير هذا الشهر'],
    'penalty_warning' => ['title' => 'إنذار', 'body' => ':violation بتاريخ :date، التكرار يؤدي إلى خصم.'],
    'deduction_added' => ['title' => 'تمت إضافة خصم', 'body' => ':violation: خصم :amount :currency (:date)'],
    'request_approved' => ['title' => 'تم اعتماد طلبك', 'body' => 'تم اعتماد طلب :type'],
    'request_rejected' => ['title' => 'تم رفض طلبك', 'body' => 'تم رفض طلب :type. :note'],
    'request_completed' => ['title' => 'طلبك جاهز', 'body' => ':type جاهزة'],
    'bonus_added' => ['title' => 'تمت إضافة مكافأة', 'body' => ':title: :amount :currency تضاف لراتب :month'],
    'payday' => ['title' => 'تم صرف الراتب', 'body' => 'تم صرف راتب :month بقيمة :net :currency'],
    'holiday_coming' => ['title' => 'إجازة رسمية', 'body' => ':name يوم :date، لا تُخصم من رصيدك.'],
    'document_expiring' => ['title' => 'مستند قارب على الانتهاء', 'body' => 'صلاحية :title تنتهي في :month، يرجى رفع نسخة جديدة.'],
];
