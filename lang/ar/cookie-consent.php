<?php

return [
    'title' => 'إعدادات ملفات تعريف الارتباط',
    'description' => 'نستخدم ملفات تعريف الارتباط لتشغيل الموقع وتحسين تجربتك. اختر الفئات الاختيارية التي تريد السماح بها.',
    'accept' => 'حفظ الإعدادات',
    'close' => 'إغلاق',
    'save_failed' => 'تعذّر حفظ الإعدادات. يُرجى المحاولة مرة أخرى.',
    'accept_all' => 'قبول الكل',
    'reject_all' => 'رفض الكل',
    'details_show' => 'التفاصيل',
    'details_hide' => 'إخفاء التفاصيل',
    'required_hint' => 'هذه الفئة مطلوبة ولا يمكن تعطيلها.',
    'table_caption' => 'ملفات تعريف الارتباط المستخدمة لـ :group',
    'table_header' => [
        'name' => 'الاسم',
        'domain' => 'النطاق',
        'objective' => 'الغرض',
        'expiry' => 'تاريخ الانتهاء',
    ],
    'validation' => [
        'invalid_group' => 'مجموعة ملفات تعريف الارتباط المحددة غير صالحة.',
    ],
    'groups' => [
        'required' => [
            'title' => 'ملفات تعريف الارتباط الضرورية',
            'description' => 'هذه الملفات ضرورية لعمل الموقع بشكل صحيح ولا يمكن تعطيلها.',
            'table_rows' => [
                [
                    'name' => config('session.cookie'),
                    'domain' => config('app.url'),
                    'objective' => 'يخزّن بيانات المستخدم والمعلومات المتعلقة بطلباته.',
                    'expiry' => 'الجلسة',
                ],
                [
                    'name' => 'XSRF-TOKEN',
                    'domain' => config('app.url'),
                    'objective' => 'يُستخدم لتخزين رمز CSRF الحالي. (يساعد رمز CSRF في حماية التطبيق من هجمات تزوير الطلبات عبر المواقع.)',
                    'expiry' => 'الجلسة',
                ],
                [
                    'name' => config('cookie-consent.cookie.name'),
                    'domain' => config('app.url'),
                    'objective' => 'يخزّن إقرار موافقة المستخدم على ملفات تعريف الارتباط.',
                    'expiry' => 'سنة واحدة',
                ],
                [
                    'name' => 'app_locale',
                    'domain' => config('app.url'),
                    'objective' => 'يخزّن اللغة المختارة (أو المكتشفة من المتصفح).',
                    'expiry' => 'سنة واحدة',
                ],
                [
                    'name' => 'remember_web_*',
                    'domain' => config('app.url'),
                    'objective' => 'يخزّن خيار «تذكّرني» عند تسجيل الدخول (فقط إذا تم تحديده).',
                    'expiry' => '400 يوم',
                ],
            ],
        ],
        'analytics' => [
            'title' => 'ملفات تعريف الارتباط التحليلية',
            'description' => 'تساعدنا هذه الملفات على فهم كيفية استخدام الزوار للموقع.',
            'table_rows' => [
                [
                    'name' => '_ga',
                    'domain' => 'Google LLC',
                    'objective' => 'يُنشئ إحصاءات حول كيفية استخدام الموقع.',
                    'expiry' => 'سنتان',
                ],
                [
                    'name' => '_gid',
                    'domain' => 'Google LLC',
                    'objective' => 'يُنشئ إحصاءات حول كيفية استخدام الموقع.',
                    'expiry' => 'الجلسة',
                ],
                [
                    'name' => '_gat',
                    'domain' => 'Google LLC',
                    'objective' => 'يستخدمه Google Analytics للحد من معدل الطلبات.',
                    'expiry' => 'الجلسة',
                ],
                [
                    'name' => '_ga_<ID>',
                    'domain' => 'Google LLC',
                    'objective' => 'يخزّن حالة الجلسة (Google Analytics 4).',
                    'expiry' => 'سنتان',
                ],
            ],
        ],
        'marketing' => [
            'title' => 'ملفات تعريف الارتباط التسويقية',
            'description' => 'تدعم هذه الملفات الإعلانات وقياس الحملات.',
            'table_rows' => [],
        ],
    ],
];
