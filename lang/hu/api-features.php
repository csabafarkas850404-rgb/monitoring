<?php

// Error messages of the mobile API feature endpoints (profile, discover, matches,
// location, safety, chat, account, QR): App\Exceptions\ApiFeatureException and the profile request.

return [
    'plan_required' => 'Ez a funkció nem része a jelenlegi csomagodnak.',
    'gender_locked' => 'A nem már meg van adva, és nem módosítható.',
    'birthdate_locked' => 'A születési dátum már meg van adva, és nem módosítható.',
    'invalid_cursor' => 'A lapozási kurzor érvénytelen.',
    'invalid_email_change_link' => 'Az e-mail-cím megerősítő linkje érvénytelen vagy lejárt.',
];
