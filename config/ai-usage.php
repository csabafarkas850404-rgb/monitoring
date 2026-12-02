<?php

/*
|--------------------------------------------------------------------------
| AI (Claude) token-használat - havi keret és riasztás
|--------------------------------------------------------------------------
|
| Az Anthropic API NEM ad vissza lekérdezhető kredit-egyenleget (nincs
| "mennyi maradt" végpont) - App\Services\ClaudeClient::rememberIfHardFailure()
| csak UTÓLAG, egy 401/kredit-kimerülés hibaüzenetből ismeri fel, hogy
| elfogyott a keret. Emiatt itt egy SAJÁT, a boker oldalán definiált havi
| token-keretet követünk (App\Models\AiTokenUsageLog összesítve, lásd
| App\Services\AiTokenUsageService), ez adja a becslést arra, mikor várható
| a tényleges Anthropic-oldali kimerülés - nem helyettesíti, hanem
| MEGELŐZI azt egy korai admin-riasztással.
|
| 'monthly_token_budget': a havi tervezett token-mennyiség (input+output
| összesen, minden AI-funkción együtt) - állítsd be a tényleges Anthropic
| csomagod/előfizetésed alapján.
|
| 'alert_threshold_percent': ha a havi felhasznált mennyiség eléri ezt a
| százalékot (tehát a MARADÉK keret e alá esik), az
| App\Console\Commands\CheckAiTokenUsageBudgetCommand (naponta ütemezve,
| lásd routes/console.php) emailt küld a MAIL_ERROR_ADDRESSES címzetteknek
| - havonta legfeljebb egyszer (lásd a parancs cache-alapú dedup logikáját).
*/

return [
    'monthly_token_budget' => (int) env('AI_MONTHLY_TOKEN_BUDGET', 2_000_000),
    'alert_threshold_percent' => (int) env('AI_USAGE_ALERT_THRESHOLD_PERCENT', 80),
];
