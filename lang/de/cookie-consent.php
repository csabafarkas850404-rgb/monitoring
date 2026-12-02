<?php

return [
    'title' => 'Cookie-Einstellungen',
    'description' => 'Wir verwenden Cookies, um die Seite zu betreiben und Ihr Erlebnis zu verbessern. Wählen Sie, welche optionalen Kategorien Sie zulassen möchten.',
    'accept' => 'Einstellungen speichern',
    'close' => 'Schließen',
    'save_failed' => 'Die Einstellungen konnten nicht gespeichert werden. Bitte versuche es erneut.',
    'accept_all' => 'Alle akzeptieren',
    'reject_all' => 'Alle ablehnen',
    'details_show' => 'Details',
    'details_hide' => 'Details ausblenden',
    'required_hint' => 'Diese Kategorie ist erforderlich und kann nicht deaktiviert werden.',
    'table_caption' => 'Für :group verwendete Cookies',
    'table_header' => [
        'name' => 'Name',
        'domain' => 'Domain',
        'objective' => 'Zweck',
        'expiry' => 'Ablauf',
    ],
    'validation' => [
        'invalid_group' => 'Die ausgewählte Cookie-Gruppe ist ungültig.',
    ],
    'groups' => [
        'required' => [
            'title' => 'Erforderliche Cookies',
            'description' => 'Diese Cookies sind für den ordnungsgemäßen Betrieb der Seite notwendig und können nicht deaktiviert werden.',
            'table_rows' => [
                [
                    'name' => config('session.cookie'),
                    'domain' => config('app.url'),
                    'objective' => 'Speichert Benutzerdaten und Informationen im Zusammenhang mit deren Anfragen.',
                    'expiry' => 'SITZUNG',
                ],
                [
                    'name' => 'XSRF-TOKEN',
                    'domain' => config('app.url'),
                    'objective' => 'Wird verwendet, um das aktuelle CSRF-Token zu speichern. (Ein CSRF-Token schützt die Anwendung vor Cross-Site-Request-Forgery.)',
                    'expiry' => 'SITZUNG',
                ],
                [
                    'name' => config('cookie-consent.cookie.name'),
                    'domain' => config('app.url'),
                    'objective' => 'Speichert die vom Benutzer akzeptierte Cookie-Einwilligungserklärung.',
                    'expiry' => '1 Jahr',
                ],
                [
                    'name' => 'app_locale',
                    'domain' => config('app.url'),
                    'objective' => 'Speichert die gewählte (oder im Browser erkannte) Sprache.',
                    'expiry' => '1 Jahr',
                ],
                [
                    'name' => 'remember_web_*',
                    'domain' => config('app.url'),
                    'objective' => 'Speichert die Anmeldung „Angemeldet bleiben“ (nur wenn beim Login angekreuzt).',
                    'expiry' => '400 Tage',
                ],
            ],
        ],
        'analytics' => [
            'title' => 'Analyse-Cookies',
            'description' => 'Diese Cookies helfen uns zu verstehen, wie Besucher die Seite nutzen.',
            'table_rows' => [
                [
                    'name' => '_ga',
                    'domain' => 'Google LLC',
                    'objective' => 'Erstellt Statistiken darüber, wie die Website genutzt wird.',
                    'expiry' => '2 Jahre',
                ],
                [
                    'name' => '_gid',
                    'domain' => 'Google LLC',
                    'objective' => 'Erstellt Statistiken darüber, wie die Website genutzt wird.',
                    'expiry' => 'SITZUNG',
                ],
                [
                    'name' => '_gat',
                    'domain' => 'Google LLC',
                    'objective' => 'Wird von Google Analytics verwendet, um die Anfragerate zu drosseln.',
                    'expiry' => 'SITZUNG',
                ],
                [
                    'name' => '_ga_<ID>',
                    'domain' => 'Google LLC',
                    'objective' => 'Speichert den Sitzungsstatus (Google Analytics 4).',
                    'expiry' => '2 Jahre',
                ],
            ],
        ],
        'marketing' => [
            'title' => 'Marketing-Cookies',
            'description' => 'Diese Cookies unterstützen Werbe- und Kampagnenmessfunktionen.',
            'table_rows' => [],
        ],
    ],
];
