<?php

/*
|--------------------------------------------------------------------------
| Password Reset Language Lines (HU)
|--------------------------------------------------------------------------
|
| A Laravel beépített jelszó-visszaállító mechanizmusa (SendsPasswordResetEmails/
| ResetsPasswords trait-ek, lásd app/Http/Controllers/Auth/ForgotPasswordController.php,
| ResetPasswordController.php) ezeket a kulcsokat használja közvetlenül
| `__($response)` hívással - fallback nélkül a felhasználó angolul látta
| volna ezeket az üzeneteket.
|
*/

return [

    'reset' => 'A jelszavad megváltoztatása sikeres volt.',
    'sent' => 'Elküldtük a jelszó-visszaállító linket emailben.',
    'throttled' => 'Kérjük, várj egy kicsit az újrapróbálkozás előtt.',
    'token' => 'Ez a jelszó-visszaállító link érvénytelen.',
    'user' => 'Nem található felhasználó ezzel az email-címmel.',

];
