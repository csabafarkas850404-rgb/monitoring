<?php

/*
|--------------------------------------------------------------------------
| Kétlépcsős azonosítás (MFA) az admin userekhez
|--------------------------------------------------------------------------
|
| Minden role != Regular (Superadmin, UserAdmin, BillingAdmin) usernek
| belépés után igazolnia kell egy második faktort, mielőtt bármit elérne -
| lásd App\Http\Middleware\EnsureMfaVerified, App\Services\MfaService.
|
| 'methods': az engedélyezett módok vesszővel (MFA_METHODS):
|   - email: egyszer használatos kód emailben,
|   - totp: Google Authenticator (vagy bármely TOTP app) kódja.
| Ha csak 'totp' engedélyezett, a még be nem állított admin a belépés után
| kötelezően a beállító oldalra kerül. Elzárt fióknál: php artisan
| mfa:reset {email}.
|
*/

return [
    'enabled' => (bool) env('MFA_ENABLED', true),

    'methods' => array_values(array_intersect(
        ['email', 'totp'],
        array_map('trim', explode(',', (string) env('MFA_METHODS', 'email,totp'))),
    )),

    'email_code_ttl_minutes' => 10,
    'email_resend_seconds' => 60,

    // Ennyi hibás kód után a fiók MFA-ellenőrzése 'lockout_minutes'-ig zárolva.
    'max_attempts' => 5,
    'lockout_minutes' => 15,

    'totp_issuer' => env('MFA_TOTP_ISSUER', env('APP_NAME', 'Monitoring')),
];
