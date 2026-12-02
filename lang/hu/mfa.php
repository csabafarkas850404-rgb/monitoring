<?php

// Admin kétlépcsős azonosítás (App\Http\Controllers\Auth\MfaController,
// App\Services\MfaService) szövegei.

return [
    'title' => 'Kétlépcsős azonosítás',
    'intro' => 'Adminisztrátori fiókkal a belépéshez egy második azonosítás is szükséges.',
    'required' => 'Kétlépcsős azonosítás szükséges.',
    'methods' => [
        'email' => 'Email kód',
        'totp' => 'Google Authenticator',
    ],
    'email_instructions' => 'Egy egyszer használatos kódot küldünk a(z) :email címre.',
    'email_code_instructions' => 'Írd be az emailben kapott 6 jegyű kódot.',
    'totp_instructions' => 'Írd be a Google Authenticator (vagy más hitelesítő alkalmazás) által mutatott 6 jegyű kódot.',
    'send_email' => 'Kód küldése emailben',
    'resend_email' => 'Új kód küldése',
    'email_sent' => 'Elküldtük a kódot a(z) :email címre.',
    'resend_wait' => 'Új kódot :seconds másodperc múlva kérhetsz.',
    'code_label' => 'Kód',
    'verify' => 'Ellenőrzés',
    'invalid_code' => 'Hibás vagy lejárt kód.',
    'locked' => 'Túl sok hibás próbálkozás. Próbáld újra :minutes perc múlva.',
    'logout' => 'Kijelentkezés',

    'totp_title' => 'Google Authenticator',
    'totp_setup_intro' => 'A hitelesítő alkalmazással a belépéshez nem kell emailre várnod, és akkor is működik, ha az email nem érhető el.',
    'totp_step_install' => 'Telepítsd a Google Authenticatort (vagy más TOTP alkalmazást, pl. Microsoft Authenticator, 1Password) a telefonodra.',
    'totp_step_scan' => 'Olvasd be az alábbi QR-kódot, vagy add meg kézzel a kulcsot.',
    'totp_step_confirm' => 'Írd be az alkalmazásban megjelenő 6 jegyű kódot a beállítás megerősítéséhez.',
    'totp_manual_key' => 'Kulcs kézi megadáshoz:',
    'totp_enable' => 'Beállítás megerősítése',
    'totp_enabled' => 'A Google Authenticator beállítása sikerült.',
    'totp_active' => 'Beállítva',
    'totp_active_intro' => 'A belépéskor a hitelesítő alkalmazás kódjával igazolhatod magad.',
    'totp_disable' => 'Kikapcsolás',
    'totp_disable_confirm' => 'Biztosan kikapcsolod? Ezután az email kóddal kell belépned.',
    'totp_disabled' => 'A Google Authenticator ki lett kapcsolva.',

    'account_card_title' => 'Kétlépcsős azonosítás',
    'account_card_text' => 'Adminisztrátori fiókodhoz a belépéskor második azonosítás is kell. Itt állíthatod be a Google Authenticatort.',
    'account_card_link' => 'Beállítások',

    'email' => [
        'subject' => 'Belépési kód',
        'greeting' => 'Szia :name!',
        'intro' => 'A belépésed befejezéséhez add meg ezt a kódot:',
        'expires' => 'A kód :minutes percig érvényes, és csak egyszer használható.',
        'outro' => 'Ha nem te próbáltál belépni, változtasd meg a jelszavadat, és értesítsd a többi adminisztrátort.',
    ],
];
