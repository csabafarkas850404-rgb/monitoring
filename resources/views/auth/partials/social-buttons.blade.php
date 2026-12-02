@php
    // A regisztrációs oldal ugyanebbe a sorba teszi a telefonos regisztráció gombját is.
    $withPhone = ($withPhone ?? false) && \App\Support\LoginMethods::isEnabled('sms');
@endphp
@if (\App\Support\LoginMethods::hasSocial() || $withPhone)
    <div class="social-buttons">
        @if (\App\Support\LoginMethods::isEnabled('google'))
            <a href="{{ route('social.redirect', 'google') }}" class="btn btn-social btn-social-google">
                <span class="btn-social-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 18 18" role="img" aria-hidden="true">
                        <path fill="#4285F4" d="M17.64 9.2045c0-.6381-.0573-1.2518-.1636-1.8409H9v3.4814h4.8436c-.2086 1.125-.8427 2.0782-1.7959 2.7164v2.2581h2.9087c1.7018-1.5668 2.6836-3.874 2.6836-6.615z"/>
                        <path fill="#34A853" d="M9 18c2.43 0 4.4673-.806 5.9564-2.1805l-2.9087-2.2581c-.8059.54-1.8368.8591-3.0477.8591-2.344 0-4.3282-1.5831-5.0359-3.7104H.9573v2.3318C2.4382 15.9832 5.4818 18 9 18z"/>
                        <path fill="#FBBC05" d="M3.9641 10.71c-.18-.54-.2823-1.1168-.2823-1.71s.1023-1.17.2823-1.71V4.9582H.9573A8.9965 8.9965 0 0 0 0 9c0 1.4523.3477 2.8268.9573 4.0418L3.9641 10.71z"/>
                        <path fill="#EA4335" d="M9 3.5795c1.3214 0 2.5077.4541 3.4405 1.346l2.5813-2.5814C13.4632.8918 11.426 0 9 0 5.4818 0 2.4382 2.0168.9573 4.9582L3.9641 7.29C4.6718 5.1627 6.656 3.5795 9 3.5795z"/>
                    </svg>
                </span>
                {{ __('auth.social.google_button') }}
            </a>
        @endif
        @if (\App\Support\LoginMethods::isEnabled('facebook'))
            <a href="{{ route('social.redirect', 'facebook') }}" class="btn btn-social btn-social-facebook">
                <span class="btn-social-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 36 36" role="img" aria-hidden="true">
                        <path fill="#1877F2" d="M36 18c0-9.9411-8.0589-18-18-18S0 8.0589 0 18c0 8.9805 6.5805 16.4147 15.1875 17.7646V23.2969h-4.5723V18h4.5723v-4.0359c0-4.5127 2.6883-7.0064 6.8008-7.0064 1.9698 0 4.0293.3517 4.0293.3517v4.4297h-2.2701c-2.2372 0-2.9365 1.3887-2.9365 2.8127V18h4.9981l-.7989 5.2969h-4.1992v12.4677C29.4195 34.4147 36 26.9805 36 18z"/>
                        <path fill="#fff" d="M25.0011 23.2969 25.8 18h-4.9981v-3.4382c0-1.424.699-2.8127 2.9365-2.8127h2.2701V7.3177s-2.0595-.3517-4.0293-.3517c-4.1125 0-6.8008 2.4937-6.8008 7.0064V18h-4.5723v5.2969h4.5723v12.4677a18.2527 18.2527 0 0 0 5.6234 0V23.2969h4.1993z"/>
                    </svg>
                </span>
                {{ __('auth.social.facebook_button') }}
            </a>
        @endif
        @if (\App\Support\LoginMethods::isEnabled('apple'))
            <a href="{{ route('social.redirect', 'apple') }}" class="btn btn-social btn-social-apple">
                <span class="btn-social-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" role="img" aria-hidden="true">
                        <path fill="#fff" d="M16.365 1.43c0 1.14-.493 2.27-1.177 3.08-.744.9-1.99 1.57-2.987 1.57-.12 0-.23-.02-.3-.03-.01-.06-.04-.22-.04-.39 0-1.15.572-2.27 1.206-2.98.804-.94 2.142-1.64 3.248-1.68.03.13.05.28.05.43zm4.565 15.71c-.03.07-.463 1.58-1.518 3.12-.945 1.34-1.94 2.71-3.43 2.71-1.517 0-1.9-.88-3.63-.88-1.698 0-2.302.91-3.67.91-1.377 0-2.332-1.26-3.428-2.8-1.287-1.82-2.323-4.63-2.323-7.28 0-4.28 2.797-6.55 5.552-6.55 1.448 0 2.675.95 3.6.95.865 0 2.222-1.01 3.902-1.01.613 0 2.886.06 4.374 2.19-.13.09-2.383 1.37-2.383 4.19 0 3.26 2.854 4.42 2.955 4.45z"/>
                    </svg>
                </span>
                {{ __('auth.social.apple_button') }}
            </a>
        @endif
        @if ($withPhone)
            <a href="{{ route('login.phone') }}" class="btn btn-social btn-social-phone">
                <span class="btn-social-icon"><i class="bi bi-phone" aria-hidden="true"></i></span>
                {{ __('auth.phone_login.register_button') }}
            </a>
        @endif
    </div>

    <x-data-processing-notice method="social" compact />

    @error('social')
        <div class="alert alert-danger mt-3">{{ $message }}</div>
    @enderror
@endif
