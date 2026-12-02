<?php

// Error messages of the mobile API feature endpoints (profile, discover, matches,
// location, safety, chat, account, QR): App\Exceptions\ApiFeatureException and the profile request.

return [
    'plan_required' => 'This feature is not included in your current plan.',
    'gender_locked' => 'The gender has already been set and cannot be changed.',
    'birthdate_locked' => 'The date of birth has already been set and cannot be changed.',
    'invalid_cursor' => 'The pagination cursor is invalid.',
    'invalid_email_change_link' => 'The email change confirmation link is invalid or has expired.',
];
