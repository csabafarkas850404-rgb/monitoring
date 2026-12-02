<?php

// Error messages of the API authentication (App\Http\Controllers\Api\
// AuthController, App\Http\Middleware\JwtAuthMiddleware).

return [
    'token_missing' => 'The access token is missing.',
    'token_invalid' => 'The access token is invalid.',
    'token_expired' => 'The access token has expired.',
    'token_revoked' => 'The access token has been revoked. Please sign in again.',
    'refresh_token_invalid' => 'The refresh token is invalid or has expired. Please sign in again.',
    'account_suspended' => 'Your account is suspended. You can appeal on the website.',
    'mfa_required' => 'Administrator accounts can only sign in on the website, with two-step verification.',
    'email_not_verified' => 'Your email address is not verified yet. Use the link in the email you received at registration, or request a new one on the website.',
    'region_switch_cooldown' => 'You signed in from a different region and the waiting period after a region change has not passed yet. Please try again later.',
    'region_check_required' => 'Your country does not match the region of your account. You can confirm the region on the website.',
    'legal_acceptance_required' => 'You need to accept a new legal document to continue.',
    'profile_incomplete' => 'Complete your profile to continue.',
    'invalid_social_token' => 'The sign-in could not be verified. Please try again.',
    'social_provider_unavailable' => 'The sign-in provider is temporarily unavailable. Please try again later.',
    'social_email_taken' => 'An account already exists for this email address. Sign in with the method you used before, then connect it to this account in your account settings.',
    'email_not_allowed' => 'This email address cannot be used.',
    'registration_expired' => 'The registration has expired. Please sign in again.',
    'invalid_verification_link' => 'The activation link is invalid or has expired. Please request a new one.',
    'verification_password_required' => 'Enter the password you chose at registration to activate your account.',
    'registered_verification_sent' => 'Your account has been created. We sent an activation email: use the link in it to activate your account.',
    'verification_email_requested' => 'If the address belongs to an account that is not activated yet, we have sent a new activation email.',
    'email_verified' => 'Your email address has been verified.',
    'password_reset_requested' => 'If the address belongs to an account, we have sent a password reset link.',
    'password_reset_done' => 'Your password has been changed. Sign in with the new password.',
    'password_reset_token_invalid' => 'The password reset link is invalid or has expired. Please request a new one.',
    'challenge_expired' => 'This code request has expired. Please request a new code.',
    'phone_reconfirm_by_email' => 'The code is correct. As you have not signed in with this phone number for a long time, for security reasons we have also sent a sign-in link to the email address of your account. Open it on this device to sign in.',
    'phone_reconfirm_unavailable' => 'As you have not signed in with this phone number for a long time, for security reasons please sign in with your email address this time. If your account has no password, you can set one with the “Forgot your password?” option.',
    'confirmation_required' => 'This action needs a fresh confirmation. Confirm with your password (or the code we email you) and send the resulting token in the X-Confirmation-Token header.',
    'apple_revocation_failed' => 'We could not revoke your Sign in with Apple authorization, so the account was not deleted. Please try again later.',
    'social_link_by_email' => 'An account already exists for this email address. For security reasons we only connect your :provider account after confirmation: we have sent a sign-in link to this address. Open it on this device, and signing in will connect the account too.',
];
