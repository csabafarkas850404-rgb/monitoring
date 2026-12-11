<?php

return [
    'title' => 'Benachrichtigungen',
    'nav_label' => 'Benachrichtigungen',
    'bell_label' => 'Benachrichtigungen',
    'settings_intro' => 'Hier verwaltest du die Benachrichtigungen unter dem Glockensymbol und die Browser-Push-Benachrichtigungen. Sie betreffen Ereignisse deiner Monitore (Ausfall, Wiederherstellung, nahender SSL- oder Domain-Ablauf) und Nachrichten des Betreibers. Kontobezogene Mails (z. B. Abrechnung, Sicherheit) kommen per E-Mail, nicht hierher.',
    'aside_what_title' => 'Was sind diese Benachrichtigungen?',
    'aside_what_text' => 'Du siehst sie unter dem Glockensymbol: Ereignisse deiner Monitore (Ausfall, Wiederherstellung, SSL- oder Domain-Ablauf) und Nachrichten des Betreibers.',
    'aside_alerts_title' => 'Monitor-Warnungen werden woanders eingestellt',
    'push_unavailable' => 'Dein Browser unterstützt keine Push-Benachrichtigungen, daher gibt es hier nichts einzustellen. Deine Benachrichtigungen siehst du weiterhin unter dem Glockensymbol oben.',
    'alert_channels_note' => 'Weitere Empfänger und Kanäle für Monitor-Warnungen (zusätzliche E-Mail-Adressen, Slack, Discord, Webhooks) stellst du nicht hier, sondern unter den Warnkanälen ein.',
    'alert_channels_link' => 'Warnkanäle öffnen',
    'empty_recent' => 'Sie haben keine neuen Benachrichtigungen.',
    'mark_all_read' => 'Alle als gelesen markieren',

    'push_title' => 'Push-Benachrichtigungen',
    'push_intro' => 'Ereignisse deiner Monitore (Ausfall, Wiederherstellung, nahender SSL- oder Domain-Ablauf) und Nachrichten des Betreibers kommen auch als Push-Nachricht auf dieses Gerät, selbst wenn die Seite nicht geöffnet ist.',
    'unread_count_failed' => 'Beim Abrufen der Anzahl ungelesener Benachrichtigungen ist ein unerwarteter Fehler aufgetreten.',
    'push_not_configured' => 'Push-Benachrichtigungen erfordern die Konfiguration der VITE_FIREBASE_*-Schlüssel, die derzeit nicht festgelegt sind.',
    'push_denied' => 'Sie haben Benachrichtigungen für diese Seite in Ihrem Browser blockiert - um sie zu aktivieren, setzen Sie die Berechtigung in den Website-Einstellungen Ihres Browsers zurück.',
    'push_browser_hint' => 'Nach dem Ausschalten senden wir keine Push-Benachrichtigungen mehr an dieses Gerät, die Browser-Berechtigung bleibt aber bestehen - vollständig widerrufen kannst du sie über das Schlosssymbol neben der Adressleiste.',
    'push_unsupported' => 'Push-Benachrichtigungen erfordern eine sichere (HTTPS-)Verbindung - Sie rufen diese Seite derzeit über eine unverschlüsselte (http://) Verbindung auf, daher unterstützt Ihr Browser diese Funktion hier nicht.',
    'push_switch_label' => 'Push-Benachrichtigungen',
    'push_enable_button' => 'Push-Benachrichtigungen aktivieren',
    'push_disable_button' => 'Push-Benachrichtigungen deaktivieren',
    'push_error' => 'Der Push-Benachrichtigungsstatus konnte nicht geändert werden. Bitte versuchen Sie es erneut.',

];
