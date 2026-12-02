<?php

// Hibaoldalak (resources/views/errors/*.blade.php).
return [
    'home' => 'Startseite',
    'back' => 'Zurück',
    'reload' => 'Neu laden',

    '403' => [
        'title' => 'Kein Zugriff',
        'text' => 'Du hast keinen Zugriff auf diese Seite. Falls du das für einen Fehler hältst, melde es uns über die Seite „Problem melden".',
    ],
    '404' => [
        'title' => 'Seite nicht gefunden',
        'text' => 'Die gesuchte Seite existiert nicht oder wurde verschoben. Prüfe die Adresse oder kehre zur Startseite zurück.',
    ],
    '419' => [
        'title' => 'Seite abgelaufen',
        'text' => 'Diese Seite war zu lange geöffnet, ihr Sicherheits-Token ist abgelaufen. Lade die Seite neu und versuche es erneut.',
    ],
    '429' => [
        'title' => 'Zu viele Versuche',
        'text' => 'Du hast in kurzer Zeit zu viele Anfragen gesendet. Bitte warte einen Moment und versuche es erneut.',
        'text_with_time' => 'Du hast in kurzer Zeit zu viele Anfragen gesendet. Versuche es in :time erneut.',
    ],
    '500' => [
        'title' => 'Etwas ist schiefgelaufen',
        'text' => 'Bei uns ist ein unerwarteter Fehler aufgetreten. Wir arbeiten daran, bitte versuche es später erneut.',
    ],
    '503' => [
        'title' => 'Wartungsarbeiten',
        'text' => 'Die Seite ist vorübergehend nicht erreichbar. Bitte schau in ein paar Minuten wieder vorbei.',
    ],
];
