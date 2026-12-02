<?php

// Error messages of the mobile API feature endpoints (profile, discover, matches,
// location, safety, chat, account, QR): App\Exceptions\ApiFeatureException and the profile request.

return [
    'plan_required' => 'Cette fonctionnalité n\'est pas incluse dans ton abonnement actuel.',
    'gender_locked' => 'Le genre a déjà été défini et ne peut plus être modifié.',
    'birthdate_locked' => 'La date de naissance a déjà été définie et ne peut plus être modifiée.',
    'invalid_cursor' => 'Le curseur de pagination est invalide.',
    'invalid_email_change_link' => 'Le lien de confirmation du changement d\'e-mail est invalide ou a expiré.',
];
