<?php

namespace App\Contracts;

use App\Exceptions\AppCheckVerificationException;

/**
 * Egy Firebase App Check token ellenőrzése (lásd App\Http\Middleware\
 * RequireAppCheck). Az éles megvalósítás App\Services\AppCheck\
 * FirebaseAppCheckVerifier; a tesztek hamisat kötnek be (nincs hálózat).
 */
interface AppCheckVerifier
{
    /**
     * Ellenőrzi a token aláírását és a Firebase-projektre szólást; a
     * visszatérés a token Firebase-alkalmazás azonosítója (app_id).
     *
     * @param  bool  $consume  egyszer használatos (replay-védett) ellenőrzés: +1 Firebase API-hívás
     *
     * @throws AppCheckVerificationException
     */
    public function verify(string $token, bool $consume = false): string;
}
