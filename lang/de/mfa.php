<?php

return [
    'title' => 'Zwei-Faktor-Authentifizierung',
    'intro' => 'Für Administratorkonten ist bei der Anmeldung eine zweite Bestätigung erforderlich.',
    'required' => 'Zwei-Faktor-Authentifizierung erforderlich.',
    'methods' => [
        'email' => 'E-Mail-Code',
        'totp' => 'Google Authenticator',
    ],
    'email_instructions' => 'Wir senden einen Einmalcode an :email.',
    'email_code_instructions' => 'Gib den 6-stelligen Code aus der E-Mail ein.',
    'totp_instructions' => 'Gib den 6-stelligen Code ein, den Google Authenticator (oder eine andere Authenticator-App) anzeigt.',
    'send_email' => 'Code per E-Mail senden',
    'resend_email' => 'Neuen Code senden',
    'email_sent' => 'Wir haben den Code an :email gesendet.',
    'resend_wait' => 'Einen neuen Code kannst du in :seconds Sekunden anfordern.',
    'code_label' => 'Code',
    'verify' => 'Bestätigen',
    'invalid_code' => 'Ungültiger oder abgelaufener Code.',
    'locked' => 'Zu viele Fehlversuche. Versuche es in :minutes Minuten erneut.',
    'logout' => 'Abmelden',

    'totp_title' => 'Google Authenticator',
    'totp_setup_intro' => 'Mit einer Authenticator-App musst du bei der Anmeldung nicht auf eine E-Mail warten, und sie funktioniert auch, wenn E-Mails nicht ankommen.',
    'totp_step_install' => 'Installiere Google Authenticator (oder eine andere TOTP-App, z. B. Microsoft Authenticator, 1Password) auf deinem Handy.',
    'totp_step_scan' => 'Scanne den QR-Code unten oder gib den Schlüssel manuell ein.',
    'totp_step_confirm' => 'Gib den 6-stelligen Code aus der App ein, um die Einrichtung zu bestätigen.',
    'totp_manual_key' => 'Schlüssel für die manuelle Eingabe:',
    'totp_enable' => 'Einrichtung bestätigen',
    'totp_enabled' => 'Google Authenticator wurde eingerichtet.',
    'totp_active' => 'Eingerichtet',
    'totp_active_intro' => 'Bei der Anmeldung kannst du dich mit dem Code aus der Authenticator-App bestätigen.',
    'totp_disable' => 'Deaktivieren',
    'totp_disable_confirm' => 'Wirklich deaktivieren? Danach meldest du dich mit dem E-Mail-Code an.',
    'totp_disabled' => 'Google Authenticator wurde deaktiviert.',

    'account_card_title' => 'Zwei-Faktor-Authentifizierung',
    'account_card_text' => 'Für dein Administratorkonto ist bei der Anmeldung eine zweite Bestätigung erforderlich. Hier kannst du Google Authenticator einrichten.',
    'account_card_link' => 'Einstellungen',

    'email' => [
        'subject' => 'Anmeldecode',
        'greeting' => 'Hallo :name!',
        'intro' => 'Gib diesen Code ein, um die Anmeldung abzuschließen:',
        'expires' => 'Der Code ist :minutes Minuten gültig und nur einmal verwendbar.',
        'outro' => 'Falls du nicht versucht hast, dich anzumelden, ändere dein Passwort und informiere die anderen Administratoren.',
    ],
];
