# Piacra lépés – anyagok (ROADMAP 7. fázis)

Kész szövegtervezetek a tulajdonos posztjaihoz és üzeneteihez. **Közzétenni a tulajdonos teszi, a saját fiókjából.**
A szövegekben `<DOMAIN>` a termék végleges domainje (ROADMAP 9/1. döntés), a `<EMAIL>` a partner-kapcsolati cím
(`MONITORING_CONTACT_EMAIL`).

| Fájl | Mire jó |
| --- | --- |
| [`posts.hu.md`](posts.hu.md) | HUP.hu, Reddit (r/devops, r/hungary), magyar Laravel/Node Facebook-csoportok |
| [`linkedin.hu.md`](linkedin.hu.md) | LinkedIn outbound ügynökségi CTO-knak és webügynökségeknek, követő üzenetekkel |
| [`partners.hu.md`](partners.hu.md) | Megkeresés tárhelycégeknek (reseller/affiliate) és a partnerlink összeállítása |

## Mérés: minden linkhez utm-paraméter

Az alkalmazás az első érintést (forrás, médium, kampány) elmenti a regisztrációkor, és az **Admin → Marketing** oldalon
(`/admin/marketing`) csatornánként mutatja a regisztrálókat és a most fizetőket. Ez csak akkor működik, ha a
kitett linkek tartalmazzák a paramétereket:

```
https://<DOMAIN>/tools/website-audit?utm_source=<forrás>&utm_medium=<médium>&utm_campaign=<kampány>
```

Szabályok: az érték kisbetűs, legfeljebb 64 karakter, csak betű, szám, pont, kötőjel, alsóvonás marad meg. Az első érintés
számít (a későbbi látogatás nem írja felül), kivéve ha az első csak „direct” vagy külső hivatkozó volt, a későbbi pedig
kifejezett `utm_source`-t hoz.

Ajánlott elnevezések (a szövegek ezeket használják):

| Csatorna | `utm_source` | `utm_medium` |
| --- | --- | --- |
| HUP.hu | `hup` | `forum` |
| Reddit | `reddit` | `social` |
| Facebook-csoportok | `facebook` | `social` |
| LinkedIn üzenet | `linkedin` | `dm` |
| Tárhelypartner | `partner-<cégnév>` | `partner` |
| Megosztás az eredményoldalról | `share` | `tool-result` (automatikus) |

A `utm_campaign` legyen a poszt vagy a kör neve (például `audit-indulas`, `cto-kor-1`), hogy a körök összehasonlíthatók legyenek.

## Szabályok a posztoláshoz

- Minden közösség szabályzatát olvasd el posztolás előtt (HUP: önreklám-szabályok; Reddit: r/devops önreklám-korlát; a Facebook-csoportok adminjai).
  A szövegek az eszközre és a tanulságra építenek, nem a termék reklámjára; ahol tilos az önreklám, előbb kérj engedélyt az adminisztrátortól.
- Egy csoportba egyszer posztolj, és válaszolj a kommentekre: a megválaszolt kérdések hozzák a regisztrációt.
- Ne állíts olyat, amit a termék nem tud: az ingyenes eszközök a weboldalt egyszer ellenőrzik, a folyamatos figyelés a regisztrációhoz kötött.
