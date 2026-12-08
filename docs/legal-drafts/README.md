# Jogi dokumentum-tervezetek a monitoring termékhez

**Ezek tervezetek, NEM végleges jogi szövegek.** Ügyvéddel át kell nézetni őket, mielőtt élesben publikálod.
A termékre szabott, a funkciókat pontosan leíró vázat adják; a cégadatokat, a felelősségkorlátozás mértékét,
az alkalmazandó jogot és a törvényi hivatkozásokat jogásznak kell véglegesítenie.

## Fájlok

| Fájl | Dokumentumtípus (legal-compliance) | Nyelv |
|---|---|---|
| `terms.hu.html`, `terms.en.html` | `terms` (ÁSZF / Terms of Service) | hu, en |
| `privacy_policy.hu.html`, `privacy_policy.en.html` | `privacy_policy` (adatkezelési tájékoztató) | hu, en |

## Feltöltés

A base jogi modulja (verziókezelés, elfogadás naplózása) kezeli őket: a szöveg a `/admin/compliance` admin felületen
töltendő fel és publikálandó országonként (a publikáláshoz S3-konfiguráció is kell, lásd
`AdminComplianceController::publishDocument()`). A `LegalComplianceSeeder` csak fejlesztői placeholdert tölt be,
élesben nem futhat.

## Mielőtt publikálod

- Cégadatok (név, székhely, adószám, kapcsolattartás) a `[...]` jelölésű helyeken.
- A harmadik feles adatfeldolgozók listája az éles infrastruktúra szerint (hosting, fizetés, számlázás, levélküldés, CDN).
- A megőrzési idők (nyers eredmények csomagonként 7/30/90/365 nap, napi összesítések 400 nap) egyezzenek a `SubscriptionPlan::resultRetentionDays()` és a `monitoring.daily_stats_retention_days` értékeivel.
- Az ÁSZF „megengedett használat” pontja a termék kockázata: a bot idegen szerverekre is küld kéréseket.
