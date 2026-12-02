<?php

// Az API egységes hibaformátumának (App\Support\ApiErrorResponse) és az appverzió-
// ellenőrzésnek (App\Http\Middleware\EnforceMinimumAppVersion) üzenetei.

return [
    'unauthenticated' => 'Be kell jelentkezned.',
    'forbidden' => 'Nincs jogosultságod ehhez a művelethez.',
    'not_found' => 'A kért erőforrás nem található.',
    'method_not_allowed' => 'Ez a HTTP-metódus nem engedélyezett ezen a végponton.',
    'validation_failed' => 'A megadott adatok érvénytelenek.',
    'too_many_requests' => 'Túl sok kérés. Próbáld újra később.',
    'server_error' => 'Váratlan hiba történt. Próbáld újra később.',
    'bad_request' => 'Hibás kérés.',
    'conflict' => 'A kérés ütközik az erőforrás jelenlegi állapotával.',
    'payload_too_large' => 'A kérés túl nagy.',
    'unsupported_media_type' => 'Nem támogatott tartalomtípus.',
    'page_expired' => 'A kérés lejárt. Próbáld újra.',
    'service_unavailable' => 'A szolgáltatás átmenetileg nem elérhető. Próbáld újra később.',
    'app_check_failed' => 'Az eszköz hitelesítése nem sikerült. Frissítsd az appot a legújabb verzióra, és próbáld újra.',
    'request_failed' => 'A kérést nem lehetett teljesíteni.',
    'app_update_required' => 'Az alkalmazás ezen verziója már nem támogatott. Frissítsd a legújabb verzióra.',
];
