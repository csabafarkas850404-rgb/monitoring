<?php

// Error messages of the mobile API feature endpoints (profile, discover, matches,
// location, safety, chat, account, QR): App\Exceptions\ApiFeatureException and the profile request.

return [
    'plan_required' => 'Diese Funktion ist in deinem aktuellen Tarif nicht enthalten.',
    'gender_locked' => 'Das Geschlecht wurde bereits festgelegt und kann nicht mehr geändert werden.',
    'birthdate_locked' => 'Das Geburtsdatum wurde bereits festgelegt und kann nicht mehr geändert werden.',
    'invalid_cursor' => 'Der Seitenzeiger ist ungültig.',
    'invalid_email_change_link' => 'Der Bestätigungslink für die E-Mail-Änderung ist ungültig oder abgelaufen.',
];
