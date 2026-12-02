<?php

namespace App\Contracts;

/**
 * SMS-küldés (jelenleg csak belépési kódhoz) - a konkrét implementációt
 * config('login.sms.driver') választja, lásd AppServiceProvider.
 */
interface SmsSender
{
    /**
     * @param  string  $phoneNumber  E.164 formátumú szám (pl. +36301234567)
     */
    public function send(string $phoneNumber, string $message): void;
}
