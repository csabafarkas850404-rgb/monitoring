<?php

return [
    'title' => 'التحقق بخطوتين',
    'intro' => 'تتطلب حسابات المسؤولين تحققًا ثانيًا لتسجيل الدخول.',
    'required' => 'التحقق بخطوتين مطلوب.',
    'methods' => [
        'email' => 'رمز عبر البريد الإلكتروني',
        'totp' => 'Google Authenticator',
    ],
    'email_instructions' => 'سنرسل رمزًا لمرة واحدة إلى :email.',
    'email_code_instructions' => 'أدخل الرمز المكوّن من 6 أرقام الذي وصلك عبر البريد الإلكتروني.',
    'totp_instructions' => 'أدخل الرمز المكوّن من 6 أرقام الذي يعرضه Google Authenticator (أو أي تطبيق مصادقة آخر).',
    'send_email' => 'إرسال الرمز عبر البريد الإلكتروني',
    'resend_email' => 'إرسال رمز جديد',
    'email_sent' => 'أرسلنا الرمز إلى :email.',
    'resend_wait' => 'يمكنك طلب رمز جديد بعد :seconds ثانية.',
    'code_label' => 'الرمز',
    'verify' => 'تحقق',
    'invalid_code' => 'الرمز غير صحيح أو منتهي الصلاحية.',
    'locked' => 'محاولات فاشلة كثيرة جدًا. حاول مرة أخرى بعد :minutes دقيقة.',
    'logout' => 'تسجيل الخروج',

    'totp_title' => 'Google Authenticator',
    'totp_setup_intro' => 'مع تطبيق المصادقة لن تحتاج إلى انتظار رسالة بريد إلكتروني لتسجيل الدخول، ويعمل حتى عندما يتعذّر وصول البريد الإلكتروني.',
    'totp_step_install' => 'ثبّت Google Authenticator (أو أي تطبيق TOTP آخر، مثل Microsoft Authenticator أو 1Password) على هاتفك.',
    'totp_step_scan' => 'امسح رمز QR أدناه، أو أدخل المفتاح يدويًا.',
    'totp_step_confirm' => 'أدخل الرمز المكوّن من 6 أرقام الظاهر في التطبيق لتأكيد الإعداد.',
    'totp_manual_key' => 'المفتاح للإدخال اليدوي:',
    'totp_enable' => 'تأكيد الإعداد',
    'totp_enabled' => 'تم إعداد Google Authenticator.',
    'totp_active' => 'مُفعّل',
    'totp_active_intro' => 'عند تسجيل الدخول يمكنك التحقق من هويتك برمز تطبيق المصادقة.',
    'totp_disable' => 'إيقاف',
    'totp_disable_confirm' => 'هل أنت متأكد من الإيقاف؟ بعد ذلك ستحتاج إلى تسجيل الدخول برمز البريد الإلكتروني.',
    'totp_disabled' => 'تم إيقاف Google Authenticator.',

    'account_card_title' => 'التحقق بخطوتين',
    'account_card_text' => 'يتطلب حساب المسؤول الخاص بك تحققًا ثانيًا عند تسجيل الدخول. يمكنك إعداد Google Authenticator من هنا.',
    'account_card_link' => 'الإعدادات',

    'email' => [
        'subject' => 'رمز تسجيل الدخول',
        'greeting' => 'مرحبًا :name!',
        'intro' => 'أدخل هذا الرمز لإكمال تسجيل الدخول:',
        'expires' => 'الرمز صالح لمدة :minutes دقيقة ويمكن استخدامه مرة واحدة فقط.',
        'outro' => 'إذا لم تكن أنت من حاول تسجيل الدخول، فغيّر كلمة المرور وأبلغ المسؤولين الآخرين.',
    ],
];
