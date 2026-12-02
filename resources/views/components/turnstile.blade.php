{{--
    Cloudflare Turnstile widget - lásd config/services.php "turnstile"
    docblockja és App\Rules\Turnstile. Amíg a site_key üres, teljesen néma
    (se widget, se script), nem kell hozzá valódi Cloudflare fiók.

    "Submit-kori" (execute) mód: a challenge NEM fut le oldalbetöltéskor,
    csak a form tényleges elküldésekor - lásd resources/js/app.js
    initTurnstile(). Ehhez a script explicit render módban töltődik be
    (?render=explicit), a tényleges turnstile.render()/execute() hívás onnan
    történik, data-sitekey/data-language alapján.
--}}
@if (filled(config('services.turnstile.site_key')))
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit" async defer></script>
    @endonce
    <div
        class="cf-turnstile mb-3"
        data-sitekey="{{ config('services.turnstile.site_key') }}"
        data-language="{{ str_replace('_', '-', app()->getLocale()) }}"
    ></div>
    @error('cf-turnstile-response')
        <div class="alert alert-danger">{{ $message }}</div>
    @enderror
@endif
