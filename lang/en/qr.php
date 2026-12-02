<?php

return [

    'title' => 'Invite with QR code',
    'confirm_question' => 'Are you sure you want to use a QR code?',
    'confirm_limit_reached' => 'You have reached today\'s QR code limit, you cannot use any more today.',
    'confirm_monthly_limit_reached' => 'You have reached this month\'s QR code limit, you cannot use any more until next month.',
    'remaining_daily' => 'Remaining today: :count',
    'remaining_monthly' => 'Remaining this month: :count',
    'remaining_monthly_unlimited' => 'Remaining this month: unlimited',
    'regenerate_button' => 'Generate a new QR code',
    'confirm_back' => 'Back to home',
    'confirm_button' => 'Yes, give me the QR code',

    'generate_failed_unexpected' => 'An unexpected error occurred while generating the QR code.',
    'login_required' => 'Please log in or register to accept the QR code!',
    'accept_success' => 'You have successfully accepted the invitation!',
    'accept_title' => 'QR invite',
    'accept_question' => ':name invited you to connect. Do you accept?',
    'accept_button' => 'Accept',
    'accept_own_code' => 'This is your own QR code - show it to the person you want to connect with.',
    'already_connected' => 'You already connected with this user before.',
    'cannot_accept_own' => 'You cannot accept your own invitation.',
    'cannot_connect_user' => 'A connection cannot be created with this user.',
    'accept_failed_unexpected' => 'An unexpected error occurred while processing the QR code.',

    'errors' => [
        'daily_limit_reached' => 'You have reached your daily QR code generation limit (:limit).',
        'monthly_limit_reached' => 'You have reached your monthly QR code generation limit (:limit).',
        'invalid_code' => 'The QR code is invalid, or has already expired/been used.',
    ],

];
