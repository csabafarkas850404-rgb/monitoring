<?php

// Error messages of the mobile API feature endpoints (profile, safety, account):
// App\Exceptions\ApiFeatureException and the profile request.

return [
    'birthdate_locked' => 'The date of birth has already been set and cannot be changed.',
    'invalid_cursor' => 'The pagination cursor is invalid.',
    'invalid_email_change_link' => 'The email change confirmation link is invalid or has expired.',
];
