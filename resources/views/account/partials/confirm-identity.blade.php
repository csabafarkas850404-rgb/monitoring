{{-- Jelszó nélküli fióknál az érzékeny műveletek (email-csere, jelszó
     beállítása) a password.confirm middleware mögött vannak, ami az űrlap
     elküldésekor a beírt adatokat elvesztené - ezért az űrlap helyett előbb
     az e-mailes kódos megerősítésre irányítunk (lásd AccountController::edit()). --}}
<p class="text-muted">{{ __('account.confirm_identity_intro') }}</p>
<a href="{{ route('password.confirm') }}" class="btn btn-primary">
    <i class="bi bi-shield-check" aria-hidden="true"></i> {{ __('account.confirm_identity_button') }}
</a>
