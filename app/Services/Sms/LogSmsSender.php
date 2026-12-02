<?php

namespace App\Services\Sms;

use App\Contracts\SmsSender;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Helyi fejlesztéshez: nem küld valódi SMS-t, csak a laravel logba írja az
 * üzenetet (benne a kóddal). A telefonszám maszkolva kerül a logba.
 *
 * Az utolsó üzenetet számonként 10 percig a cache-ben is megőrzi: a Dusk-
 * tesztek innen olvassák ki a kiküldött kódot (lásd DuskTestCase::
 * sentPhoneCode()) - a kód a kérő sessionjéhez kötődik, kívülről nem írható
 * felül (lásd App\Services\PhoneCodeService).
 */
class LogSmsSender implements SmsSender
{
    public function send(string $phoneNumber, string $message): void
    {
        // Második védvonal (az első App\Services\PhoneCodeService::sendCode()): élesben a
        // kód soha nem kerülhet a naplóba, akkor sem, ha valaki ezt a küldőt
        // más úton hívja.
        if (app()->isProduction()) {
            throw new RuntimeException('A "log" SMS-driver élesben tiltott: a kód nem naplózható. Használd az SMS_DRIVER=sns beállítást.');
        }

        Log::info('SMS (log driver)', [
            'to' => PhoneNumber::mask($phoneNumber),
            'message' => $message,
        ]);

        Cache::put(self::lastMessageKey($phoneNumber), $message, now()->addMinutes(10));
    }

    public static function lastMessageKey(string $phoneNumber): string
    {
        return 'sms_log_driver_last:'.PhoneNumber::hash($phoneNumber);
    }
}
