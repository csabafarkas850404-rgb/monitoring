<?php

// Texts of the admin two-step verification (App\Http\Controllers\Auth\
// MfaController, App\Services\MfaService).

return [
    'title' => 'Two-step verification',
    'intro' => 'Administrator accounts need a second verification to sign in.',
    'required' => 'Two-step verification required.',
    'methods' => [
        'email' => 'Email code',
        'totp' => 'Google Authenticator',
    ],
    'email_instructions' => 'We will send a one-time code to :email.',
    'email_code_instructions' => 'Enter the 6-digit code you received by email.',
    'totp_instructions' => 'Enter the 6-digit code shown by Google Authenticator (or another authenticator app).',
    'send_email' => 'Send code by email',
    'resend_email' => 'Send a new code',
    'email_sent' => 'We sent the code to :email.',
    'resend_wait' => 'You can request a new code in :seconds seconds.',
    'code_label' => 'Code',
    'verify' => 'Verify',
    'invalid_code' => 'Invalid or expired code.',
    'locked' => 'Too many failed attempts. Try again in :minutes minutes.',
    'logout' => 'Log out',

    'totp_title' => 'Google Authenticator',
    'totp_setup_intro' => 'With an authenticator app you don\'t have to wait for an email to sign in, and it works even when email is unavailable.',
    'totp_step_install' => 'Install Google Authenticator (or another TOTP app, e.g. Microsoft Authenticator, 1Password) on your phone.',
    'totp_step_scan' => 'Scan the QR code below, or enter the key manually.',
    'totp_step_confirm' => 'Enter the 6-digit code shown in the app to confirm the setup.',
    'totp_manual_key' => 'Key for manual entry:',
    'totp_enable' => 'Confirm setup',
    'totp_enabled' => 'Google Authenticator has been set up.',
    'totp_active' => 'Set up',
    'totp_active_intro' => 'When signing in, you can verify yourself with the authenticator app\'s code.',
    'totp_disable' => 'Turn off',
    'totp_disable_confirm' => 'Are you sure? You will have to sign in with the email code afterwards.',
    'totp_disabled' => 'Google Authenticator has been turned off.',

    'account_card_title' => 'Two-step verification',
    'account_card_text' => 'Your administrator account needs a second verification when signing in. Set up Google Authenticator here.',
    'account_card_link' => 'Settings',

    'email' => [
        'subject' => 'Sign-in code',
        'greeting' => 'Hi :name!',
        'intro' => 'Enter this code to finish signing in:',
        'expires' => 'The code is valid for :minutes minutes and can only be used once.',
        'outro' => 'If it wasn\'t you trying to sign in, change your password and notify the other administrators.',
    ],
];
