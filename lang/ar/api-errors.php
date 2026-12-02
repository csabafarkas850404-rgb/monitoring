<?php

// Messages of the API's unified error format (App\Support\ApiErrorResponse) and
// of the app version check (App\Http\Middleware\EnforceMinimumAppVersion).

return [
    'unauthenticated' => 'يجب عليك تسجيل الدخول.',
    'forbidden' => 'ليس لديك إذن لتنفيذ هذا الإجراء.',
    'not_found' => 'لم يتم العثور على المورد المطلوب.',
    'method_not_allowed' => 'طريقة HTTP هذه غير مسموح بها على نقطة الوصول هذه.',
    'validation_failed' => 'البيانات المرسلة غير صالحة.',
    'too_many_requests' => 'طلبات كثيرة جدًا. يُرجى المحاولة لاحقًا.',
    'server_error' => 'حدث خطأ غير متوقع. يُرجى المحاولة لاحقًا.',
    'bad_request' => 'طلب غير صالح.',
    'conflict' => 'يتعارض الطلب مع الحالة الحالية للمورد.',
    'payload_too_large' => 'الطلب كبير جدًا.',
    'unsupported_media_type' => 'نوع المحتوى غير مدعوم.',
    'page_expired' => 'انتهت صلاحية الطلب. يُرجى المحاولة مرة أخرى.',
    'service_unavailable' => 'الخدمة غير متاحة مؤقتًا. يُرجى المحاولة لاحقًا.',
    'app_check_failed' => 'فشل التحقق من الجهاز. حدّث التطبيق إلى أحدث إصدار وحاول مرة أخرى.',
    'request_failed' => 'تعذّر إكمال الطلب.',
    'app_update_required' => 'لم يعد هذا الإصدار من التطبيق مدعومًا. يُرجى التحديث إلى أحدث إصدار.',
];
