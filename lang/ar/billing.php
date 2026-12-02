<?php

return [

    'title' => 'بيانات الفوترة',
    'my_invoices' => 'فواتيري',
    'edit_description' => 'ستظهر هذه المعلومات في فواتيرك الصادرة. لا يمكن بدء الدفع بنجاح مع التزام الفوترة إلا إذا تم ملء جميع الحقول المطلوبة هنا.',
    'name_label' => 'الاسم / اسم الشركة',
    'email_label' => 'البريد الإلكتروني للفوترة',
    'country_label' => 'الدولة',
    'post_code_label' => 'الرمز البريدي',
    'city_label' => 'المدينة',
    'address_line_label' => 'العنوان (الشارع، الرقم)',
    'state_label' => 'الولاية (الولايات المتحدة)',
    'state_placeholder' => 'اختر ولاية...',
    'save_button' => 'حفظ',
    'saved' => 'تم حفظ بيانات الفوترة الخاصة بك.',
    'address_required_before_checkout' => 'يرجى ملء بيانات الفوترة الخاصة بك قبل اختيار باقة - سنواصل عملية الدفع بعد الحفظ.',
    'invoice_item_unit_piece' => 'قطعة',
    'back_to_payment' => 'عرض الباقات',
    'no_invoices' => 'ليس لديك أي فواتير حتى الآن.',
    'invoice_number_header' => 'رقم الفاتورة',
    'view_link' => 'عرض',
    'download_link' => 'تنزيل',

    'credit_note_reason_voluntary_refund' => 'استرداد طوعي - تم استرداد كامل مبلغ فترة الفوترة.',

    'credit_note_reason_statutory_withdrawal' => 'انسحاب قانوني - تم رد المبلغ المدفوع كاملًا.',
    'credit_note_reason_external_refund' => 'استرداد - تصحيح المبلغ المسترد.',
    'refund_credit_note_item_name' => 'استرداد',

    'type_labels' => [
        'invoice' => 'فاتورة',
        'credit_note' => 'إشعار دائن',
    ],

    'status_labels' => [
        'pending' => 'قيد الانتظار',
        'issued' => 'صادرة',
        'sent' => 'مرسلة',
        'cancelled' => 'ملغاة',
        'failed' => 'فاشلة',
    ],

    'errors' => [
        'invoice_creation_failed' => 'فشل إنشاء الفاتورة على Billingo.',
        'invoice_retrieval_failed' => 'فشل استرجاع الفاتورة من Billingo.',
        'customer_creation_failed' => 'فشل إنشاء العميل على Billingo.',
        'invoice_cancellation_failed' => 'فشل إلغاء الفاتورة على Billingo.',
        'invoice_cancellation_document_missing' => 'الفاتورة ملغاة بالفعل في Billingo، لكن مستند الإلغاء غير موجود - يلزم تسوية يدوية.',
        'invoice_partial_credit_note_failed' => 'فشل إنشاء إشعار الدائن الجزئي على Billingo.',
        'invoice_pdf_failed' => 'فشل تنزيل ملف PDF للفاتورة من Billingo.',
        'invoice_public_url_failed' => 'فشل جلب الرابط العام للفاتورة من Billingo.',
        'invoice_email_failed' => 'فشل إرسال الفاتورة عبر البريد الإلكتروني من Billingo.',
        'cancel_unsupported_provider' => 'مزود الفواتير الحالي (:provider) لا يدعم إلغاء الفواتير.',
        'cancel_invalid_status' => 'يمكن إلغاء الفاتورة الصادرة فقط (الحالة الحالية: :status).',
        'cancel_already_in_progress' => 'إلغاء هذه الفاتورة (#:id) قيد التنفيذ بالفعل في عملية أخرى.',
        'partial_credit_note_unsupported_provider' => 'مزود الفواتير الحالي (:provider) لا يدعم إصدار إشعار دائن جزئي.',
    ],

];
