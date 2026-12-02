{{--
    Egyszeri, szerver-oldalon eldöntött GA4 eventek (dataLayer.push), amik
    NEM egy konkrét oldalhoz, hanem egy AKCIÓHOZ kötődnek, és emiatt
    session()->pull()-lal (nem flash-sel, ld. lentebb) kerülnek ide, hogy
    köztes redirect(ek) esetén is pontosan egyszer süljenek el, bármelyik
    oldalon landol is végül a user.

    A dataLayer.push mindig biztonságos: ha az analitika ki van kapcsolva
    / nincs consent (lásd partials/analytics.blade.php), a GTM/GA szkript
    be sem töltődik, a push csak egy figyelmen kívül hagyott tömb-elem marad.
--}}
@if(session()->pull('ga_sign_up'))
    <script>window.dataLayer = window.dataLayer || []; dataLayer.push({event: 'sign_up'});</script>
@endif
