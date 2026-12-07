<?php

return [
    'validation' => [
        'public_url' => [
            'invalid' => 'أدخل عنوان http:// أو https:// صالحًا.',
            'scheme' => 'يمكن مراقبة عناوين http:// و https:// فقط.',
            'port' => 'هذا المنفذ غير مسموح به (المنافذ المسموحة: 80 و443 و8080 و8443).',
            'private' => 'لا يمكن مراقبة عناوين الشبكات الداخلية أو الخاصة.',
        ],
    ],
    'errors' => [
        'timeout' => 'انتهت المهلة: لم يستجب الخادم في الوقت المناسب.',
        'dns_failure' => 'تعذّر تحليل النطاق (خطأ DNS).',
        'connection_refused' => 'رفض الخادم الاتصال.',
        'ssl_error' => 'خطأ SSL/TLS: الشهادة غير صالحة أو تعذّر إنشاء الاتصال الآمن.',
        'connection_failed' => 'تعذّر الاتصال بالخادم.',
        'unexpected_status' => 'رمز حالة HTTP غير متوقع: :detail.',
        'keyword_not_found' => 'لم يتم العثور على الكلمة المفتاحية المتوقعة في الصفحة.',
        'unsafe_target' => 'لا يمكن مراقبة هذا الهدف (عنوان داخلي أو غير مسموح به).',
        'response_too_large' => 'حجم الاستجابة كبير جدًا.',
        'too_many_redirects' => 'عدد كبير جدًا من عمليات إعادة التوجيه.',
        'dns_unresolvable' => 'لا يحتوي النطاق على سجل A أو AAAA.',
        'unknown' => 'خطأ غير معروف.',
    ],
    'alerts' => [
        'greeting' => 'مرحبًا :name!',
        'action' => 'فتح المراقب',
        'down' => [
            'subject' => ':monitor غير متاح',
            'heading' => 'تم اكتشاف انقطاع',
            'intro' => 'تعذّر الوصول إلى :monitor (:target).',
            'cause' => 'السبب: :cause',
            'since' => 'بداية الانقطاع: :time',
        ],
        'recovered' => [
            'subject' => ':monitor متاح مرة أخرى',
            'heading' => 'عاد للعمل',
            'intro' => 'أصبح :monitor (:target) متاحًا مرة أخرى.',
            'duration' => 'مدة الانقطاع: :duration.',
        ],
        'ssl' => [
            'subject' => 'تنتهي صلاحية شهادة SSL خلال :days يومًا: :monitor',
            'heading' => 'شهادة SSL قاربت على الانتهاء',
            'intro' => 'تنتهي صلاحية شهادة SSL الخاصة بـ :monitor (:target) خلال :days يومًا (:date).',
            'outro' => 'جدّدها في الوقت المناسب، وإلا ستعرض المتصفحات تحذيرًا لزوّارك.',
        ],
        'domain' => [
            'subject' => 'تنتهي صلاحية النطاق خلال :days يومًا: :monitor',
            'heading' => 'النطاق قارب على الانتهاء',
            'intro' => 'تنتهي صلاحية نطاق :monitor (:target) خلال :days يومًا (:date).',
            'outro' => 'جدّد النطاق لدى مسجّل النطاقات، وإلا قد يصبح الموقع غير متاح.',
        ],
    ],
];
