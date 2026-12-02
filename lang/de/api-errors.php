<?php

// Messages of the API's unified error format (App\Support\ApiErrorResponse) and
// of the app version check (App\Http\Middleware\EnforceMinimumAppVersion).

return [
    'unauthenticated' => 'Du musst dich anmelden.',
    'forbidden' => 'Du hast keine Berechtigung für diese Aktion.',
    'not_found' => 'Die angeforderte Ressource wurde nicht gefunden.',
    'method_not_allowed' => 'Diese HTTP-Methode ist für diesen Endpunkt nicht erlaubt.',
    'validation_failed' => 'Die übermittelten Daten sind ungültig.',
    'too_many_requests' => 'Zu viele Anfragen. Bitte versuche es später erneut.',
    'server_error' => 'Es ist ein unerwarteter Fehler aufgetreten. Bitte versuche es später erneut.',
    'bad_request' => 'Ungültige Anfrage.',
    'conflict' => 'Die Anfrage steht im Konflikt mit dem aktuellen Zustand der Ressource.',
    'payload_too_large' => 'Die Anfrage ist zu groß.',
    'unsupported_media_type' => 'Nicht unterstützter Inhaltstyp.',
    'page_expired' => 'Die Anfrage ist abgelaufen. Bitte versuche es erneut.',
    'service_unavailable' => 'Der Dienst ist vorübergehend nicht verfügbar. Bitte versuche es später erneut.',
    'app_check_failed' => 'Die Geräteprüfung ist fehlgeschlagen. Aktualisiere die App auf die neueste Version und versuche es erneut.',
    'request_failed' => 'Die Anfrage konnte nicht ausgeführt werden.',
    'app_update_required' => 'Diese Version der App wird nicht mehr unterstützt. Bitte aktualisiere auf die neueste Version.',
];
