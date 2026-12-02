<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Automatikus korlátozás küszöbértéke
    |--------------------------------------------------------------------------
    |
    | Hány KÜLÖNBÖZŐ jelentő szükséges ahhoz, hogy egy user automatikusan
    | korlátozásra kerüljön (restricted_at), MÉG mielőtt egy admin ténylegesen
    | átnézné a jelentéseket - lásd UserSafetyService::report(). Szándékosan
    | a jelentők SZÁMA, nem a jelentések száma - így egyetlen rosszindulatú
    | jelentő nem tud egymaga (tömegesen jelentve) auto-korlátozást kiváltani.
    |
    | A "kiskorú" (ReportReason::Underage) jelzésű jelentés ettől függetlenül,
    | AZONNAL (első jelentésre) korlátoz.
    */
    'auto_restrict_threshold' => env('MODERATION_AUTO_RESTRICT_THRESHOLD', 3),

    /*
    |--------------------------------------------------------------------------
    | Automatikus korlátozás időablaka (nap)
    |--------------------------------------------------------------------------
    |
    | A fenti küszöbértéket csak ennyi napon belüli jelentések között
    | számoljuk (rolling window) - egy régi, elszigetelt jelentés ne
    | halmozódjon be egy mostanival.
    */
    'auto_restrict_window_days' => env('MODERATION_AUTO_RESTRICT_WINDOW_DAYS', 7),

    /*
    |--------------------------------------------------------------------------
    | Bizonyíték-mentés üzenetlimitje
    |--------------------------------------------------------------------------
    |
    | Egy jelentés beküldésekor a ModerationEvidenceService legfeljebb ennyi
    | (legutóbbi) üzenetet ment el a két user beszélgetéséből - lásd ott.
    */
    'evidence_snapshot_limit' => env('MODERATION_EVIDENCE_SNAPSHOT_LIMIT', 200),

    /*
    |--------------------------------------------------------------------------
    | Felfüggesztés utáni automatikus lemondás (nap)
    |--------------------------------------------------------------------------
    |
    | Felfüggesztés alatt az előfizetés számlázása szünetel (lásd
    | App\Services\SuspensionBillingService). Ha a felfüggesztés ennyi napnál
    | tovább tart, és nincs elbírálandó fellebbezés, a napi
    | suspensions:cancel-subscriptions parancs lemondja az előfizetést - a kifizetett
    | időszak díját nem térítjük vissza. Az admin fellebbezés-elutasítása azonnal
    | lemondja.
    */
    'suspension_cancel_after_days' => env('MODERATION_SUSPENSION_CANCEL_AFTER_DAYS', 30),
];
