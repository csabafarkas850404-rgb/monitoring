<?php

// Error messages of the mobile API feature endpoints (profile, safety, account):
// App\Exceptions\ApiFeatureException and the profile request.

return [
    'birthdate_locked' => 'La date de naissance a déjà été définie et ne peut plus être modifiée.',
    'invalid_cursor' => 'Le curseur de pagination est invalide.',
    'invalid_email_change_link' => 'Le lien de confirmation du changement d\'e-mail est invalide ou a expiré.',
];
