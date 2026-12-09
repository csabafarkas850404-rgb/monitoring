# Partnerség tárhelycégekkel (reseller / affiliate)

A publikus partneroldal: `https://<DOMAIN>/partners`. A feltételek (jutalék vagy kedvezmény) **nincsenek eldöntve**
(ROADMAP 9/11. döntés); az oldal nem ígér összeget.

## Hogyan működik most, kód nélkül

1. A partner megkapja a saját linkjét: `https://<DOMAIN>/?utm_source=partner-<cégnév>&utm_medium=partner`
   (a `<cégnév>` kisbetűs, ékezet nélkül, pl. `partner-tarhelybolt`). Tehetsz rá `utm_campaign`-t is (pl. `kedvezmeny-2027`).
2. Az Admin → Marketing oldalon a `partner-<cégnév>` sorban látszik, hány regisztráló jött és hányan fizetnek most.
3. A jutalékot vagy kedvezményt a tulajdonos a havi számok alapján rendezi (kézzel); automatikus partner-kifizetés nincs.

Ha a partner saját kuponkódot kér a Stripe-ban, azt a tulajdonos hozza létre a Stripe felületén; ez nem része a kódnak.

## Megkeresés tárhelycégnek (e-mail, `utm_source=partner-<cégnév>` a linkben)

**Tárgy:** Weboldal-figyelés az ügyfeleiteknek – partnerség

Szia <Név>!

A <Cég> ügyfeleinek a weboldala biztosan fontos nekik, és mi rendszeresen ellenőrizzük, elérhető-e, lejár-e a tanúsítványa vagy a domainje, és havonta átvizsgáljuk az oldal SEO- és akadálymentességi állapotát. Magyarul is használható, és riaszt e-mailben, Telegramon, Slacken vagy webhookon.

Szeretnénk, ha a <Cég> ügyfelei egyszerűen elérhetnék. Amit kínálunk:

- egy saját partnerlink, a belőle érkező regisztrációkat és előfizetéseket külön követjük, a számokat átláthatóan megosztjuk;
- jutalék vagy kedvezmény a közösen megállapított feltételek szerint, a forgalom ismeretében;
- egy ingyenes eszköz az ügyfeleiteknek (SSL-ellenőrző, törött link ellenőrző, biztonsági fejléc ellenőrző), amit a támogatási anyagaitokba is beletehettek.

Részletek: https://<DOMAIN>/partners?utm_source=partner-<cégnév>&utm_medium=partner

Ha érdekel, egy 15 perces beszélgetésben átbeszélhetnénk, mi illene a <Cég> ügyfélkörébe.

Üdvözlettel,
<Név>

## Teendő a tulajdonosnak

- Döntsd el a feltételt (jutalék százaléka és időtartama, vagy kedvezmény), mielőtt az első partnerrel konkrétumot írsz; utána a `partners.show` oldal szövegében és a roadmap 9/11. pontjában rögzítsd.
- Állítsd be a `MONITORING_CONTACT_EMAIL` env-et a partner-kapcsolati címre (a partneroldal ezt mutatja).
- Az ügyféladatokat (a partner ügyfeleinek e-mail-címe) a partner nem kapja meg; a számok csak aggregáltak.
