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

    'customer_type_label' => 'نوع العميل',
    'customer_type_individual' => 'فرد',
    'customer_type_company' => 'شركة',
    'name_label_individual' => 'الاسم',
    'name_label_company' => 'اسم الشركة',
    'tax_number_label' => 'الرقم الضريبي / معرّف الضريبة',
    'tax_number_help_hu' => 'الرقم الضريبي المجري، مثل 12345678-1-42 (إلزامي للشركات؛ يظهر في الفاتورة).',
    'tax_number_help_eu' => 'رقم ضريبة القيمة المضافة في الاتحاد الأوروبي مع رمز الدولة، مثل DE123456789. يُتحقق منه مباشرة عبر VIES؛ وعند صحته تصدر الفاتورة دون ضريبة وفق آلية الاحتساب العكسي.',
    'tax_number_help_us' => 'رقم EIN الأمريكي، مثل 12-3456789 (اختياري).',
    'tax_number_help_au' => 'رقم ABN الأسترالي، 11 رقمًا (اختياري).',
    'tax_number_help_other' => 'المعرّف الضريبي (اختياري، يظهر في الفاتورة).',
    'tax_number' => [
        'required_hu' => 'الرقم الضريبي إلزامي للشركات المجرية.',
        'invalid_hu' => 'رقم ضريبي مجري غير صالح (الصيغة 12345678-1-42؛ ويُتحقق من رقم المراجعة أيضًا).',
        'invalid_eu' => 'رقم ضريبة غير صالح: أدخله مع رمز الدولة، مثل DE123456789.',
        'invalid_us' => 'رقم EIN غير صالح، الصيغة 12-3456789.',
        'invalid_au' => 'رقم ABN غير صالح (11 رقمًا، مجموع المراجعة غير مطابق).',
        'vies_invalid' => 'يفيد VIES بأن رقم ضريبة القيمة المضافة هذا غير صالح.',
        'reverse_charge_notice' => 'تم تأكيد رقم ضريبة القيمة المضافة لديك (VIES): تصدر فواتيرك دون ضريبة وفق آلية الاحتساب العكسي.',
        'vies_unavailable_notice' => 'تعذّر على VIES تأكيد رقم ضريبة القيمة المضافة الآن، لذا تصدر الفواتير مع الضريبة. احفظ بياناتك مرة أخرى لاحقًا وسنعيد التحقق.',
        'verified_hint' => 'مؤكَّد من VIES: احتساب عكسي.',
    ],

    'vat_revoked' => [
        'subject' => 'رقم ضريبة القيمة المضافة لديك لم يعد صالحًا',
        'intro' => 'وفق فحص VIES لم يعد رقم ضريبة القيمة المضافة :number صالحًا.',
        'consequence' => 'لذلك لم يعد الاحتساب العكسي مطبّقًا: ستتضمن فواتيرك القادمة ضريبة القيمة المضافة. إذا كان رقمك صالحًا أو حصلت على رقم جديد فأدخله في بيانات الفوترة وسنؤكده مجددًا.',
        'action' => 'بيانات الفوترة',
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
