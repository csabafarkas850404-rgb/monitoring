<?php

// Error messages of the mobile API feature endpoints (profile, discover, matches,
// location, safety, chat, account, QR): App\Exceptions\ApiFeatureException and the profile request.

return [
    'plan_required' => 'Esta función no está incluida en tu plan actual.',
    'gender_locked' => 'El género ya se ha indicado y no se puede cambiar.',
    'birthdate_locked' => 'La fecha de nacimiento ya se ha indicado y no se puede cambiar.',
    'invalid_cursor' => 'El cursor de paginación no es válido.',
    'invalid_email_change_link' => 'El enlace de confirmación del cambio de correo es inválido o ha caducado.',
];
