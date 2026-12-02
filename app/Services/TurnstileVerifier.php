<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A Cloudflare Turnstile szerver oldali ellenőrzése (siteverify), lásd
 * https://developers.cloudflare.com/turnstile/get-started/server-side-validation/.
 * Ezt használja a webes App\Rules\Turnstile szabály és a mobil API
 * App\Http\Middleware\RequireAppCheck middleware-jének Turnstile-tartaléka.
 */
class TurnstileVerifier
{
    public function isConfigured(): bool
    {
        return filled(config('services.turnstile.secret_key'));
    }

    /**
     * Igaz, ha a Cloudflare érvényesnek mondta a tokent. Hálózati hibánál
     * (a Cloudflare API elérhetetlen) biztonsági okból hamis: inkább egy hamis
     * pozitív (legitim user átmenetileg nem tud beküldeni), mint egy csendben
     * megkerülhető captcha.
     */
    public function verify(string $token, ?string $remoteIp): bool
    {
        try {
            // Rövid timeout (config/services.php 'turnstile'): a Laravel HTTP kliens
            // alapból 30 mp-et várna, és a kérés addig egy php-fpm workert fogna le.
            $response = Http::asForm()
                ->connectTimeout(config('services.turnstile.connect_timeout'))
                ->timeout(config('services.turnstile.timeout'))
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => config('services.turnstile.secret_key'),
                    'response' => $token,
                    'remoteip' => $remoteIp,
                ]);

            return $response->successful() && $response->json('success') === true;
        } catch (Throwable $e) {
            Log::warning('Turnstile ellenőrzés sikertelen (hálózati hiba)', ['exception' => $e->getMessage()]);

            return false;
        }
    }
}
