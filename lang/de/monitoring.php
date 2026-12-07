<?php

return [
    'validation' => [
        'public_url' => [
            'invalid' => 'Gib eine gültige http://- oder https://-Adresse ein.',
            'scheme' => 'Es können nur http://- und https://-Adressen überwacht werden.',
            'port' => 'Dieser Port ist nicht erlaubt (erlaubt sind 80, 443, 8080 und 8443).',
            'private' => 'Interne oder private Netzwerkadressen können nicht überwacht werden.',
        ],
    ],
    'errors' => [
        'timeout' => 'Zeitüberschreitung: Der Server hat nicht rechtzeitig geantwortet.',
        'dns_failure' => 'Die Domain kann nicht aufgelöst werden (DNS-Fehler).',
        'connection_refused' => 'Der Server hat die Verbindung abgelehnt.',
        'ssl_error' => 'SSL/TLS-Fehler: Das Zertifikat ist ungültig oder die sichere Verbindung kann nicht aufgebaut werden.',
        'connection_failed' => 'Die Verbindung zum Server ist fehlgeschlagen.',
        'unexpected_status' => 'Unerwarteter HTTP-Statuscode: :detail.',
        'keyword_not_found' => 'Das erwartete Schlüsselwort wurde auf der Seite nicht gefunden.',
        'unsafe_target' => 'Dieses Ziel kann nicht überwacht werden (interne oder nicht erlaubte Adresse).',
        'response_too_large' => 'Die Antwort ist zu groß.',
        'too_many_redirects' => 'Zu viele Weiterleitungen.',
        'dns_unresolvable' => 'Die Domain hat keinen A- oder AAAA-Eintrag.',
        'unknown' => 'Unbekannter Fehler.',
    ],
    'alerts' => [
        'greeting' => 'Hallo :name!',
        'action' => 'Monitor öffnen',
        'down' => [
            'subject' => ':monitor ist nicht erreichbar',
            'heading' => 'Ausfall erkannt',
            'intro' => ':monitor (:target) ist nicht erreichbar.',
            'cause' => 'Ursache: :cause',
            'since' => 'Beginn des Ausfalls: :time',
        ],
        'recovered' => [
            'subject' => ':monitor ist wieder erreichbar',
            'heading' => 'Wieder online',
            'intro' => ':monitor (:target) ist wieder erreichbar.',
            'duration' => 'Dauer des Ausfalls: :duration.',
        ],
        'ssl' => [
            'subject' => 'SSL-Zertifikat läuft in :days Tagen ab: :monitor',
            'heading' => 'SSL-Zertifikat läuft ab',
            'intro' => 'Das SSL-Zertifikat von :monitor (:target) läuft in :days Tagen ab (:date).',
            'outro' => 'Erneuere es rechtzeitig, sonst zeigen Browser deinen Besuchern eine Warnung an.',
        ],
        'domain' => [
            'subject' => 'Domain läuft in :days Tagen ab: :monitor',
            'heading' => 'Domain läuft ab',
            'intro' => 'Die Domain von :monitor (:target) läuft in :days Tagen ab (:date).',
            'outro' => 'Verlängere die Domain bei deinem Registrar, sonst kann die Website unerreichbar werden.',
        ],
    ],
];
