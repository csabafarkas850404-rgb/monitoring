@php
    // Analitika csak akkor fut, ha 1) config('services.analytics.enabled')
    // igaz (lásd config/services.php docblockja - local-on alapból hamis),
    // ÉS 2) a user az "analytics" süti-kategóriát elfogadta (lásd
    // config/cookie-consent.php 'groups.analytics'). A konkrét szkript
    // (GTM/GA) csak akkor kerül be, ha a hozzá tartozó ID is ki van töltve.
    //
    // Két helyről include-olva (lásd layouts/app.blade.php): egyszer a
    // <head>-be ($region = 'head', alapérték), egyszer közvetlenül a <body>
    // nyitása után ($region = 'noscript', a GTM noscript <iframe>-jéhez).
    $analyticsAllowed = config('services.analytics.enabled')
        && app(\App\Support\CookieConsentState::class)->isGroupAccepted('analytics');
    $gtmId = config('services.analytics.gtm_id');
    $gaMeasurementId = config('services.analytics.ga_measurement_id');
    $region = $region ?? 'head';
@endphp
@if($region === 'noscript')
    @if($analyticsAllowed && $gtmId)
        <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $gtmId }}"
            height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    @endif
@else
    @if($analyticsAllowed && $gtmId)
        {{-- Google Tag Manager --}}
        <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
        new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
        j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
        'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
        })(window,document,'script','dataLayer','{{ $gtmId }}');</script>
        {{-- End Google Tag Manager --}}
    @endif

    @if($analyticsAllowed && $gaMeasurementId)
        {{-- Google Analytics (GA4) --}}
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $gaMeasurementId }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', '{{ $gaMeasurementId }}');
        </script>
        {{-- End Google Analytics --}}
    @endif
@endif
