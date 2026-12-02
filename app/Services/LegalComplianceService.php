<?php

namespace App\Services;

use App\Contracts\LegalAcceptanceRepository;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A jogi megfelelőség (régiók, publikált dokumentumok, elfogadások) közös
 * logikája - a kérés országa, a régió-ellenőrzés, a checkpoint-állapot, a
 * regisztrációs elfogadási szabályok és az elfogadás naplózása.
 *
 * Korábban App\Traits\HelperTrait volt: egy "segéd" trait, amit middleware,
 * controllerek, view componentek, egy listener, egy form request és két
 * service is magába húzott - a függőség így sehol nem látszott, és nem volt
 * injektálható/cserélhető. Állapota nincs; a drága részek (régió-térkép,
 * publikált verziók) a modellekben cache-eltek.
 */
class LegalComplianceService
{
    /**
     * A kérés országa: a megbízható edge által beállított fejléc, egyébként
     * az alapértelmezett ország - lásd config('legal-compliance.
     * trust_country_header') docblockját, miért nem fogadjuk el feltétel
     * nélkül a kliens fejlécét. Egy nem kétbetűs érték (hibás vagy
     * manipulált fejléc) szintén az alapértelmezésre esik vissza.
     */
    public function getRequestCountry(): string
    {
        return $this->detectedRequestCountry() ?? config('legal-compliance.test_country_code');
    }

    /**
     * Mint a getRequestCountry(), de alapértelmezés nélkül: csak a megbízható
     * edge által ténylegesen felismert ország, egyébként null. A számla
     * helybizonyítékának kell (lásd PaymentController::locationEvidenceAttributes()):
     * ott az alapértelmezett ország hamis bizonyíték lenne.
     */
    public function detectedRequestCountry(): ?string
    {
        if (! config('legal-compliance.trust_country_header')) {
            return null;
        }

        $headerCountry = request()->header(config('legal-compliance.country_code_name_in_request_header'));

        return is_string($headerCountry) && preg_match('/^[A-Za-z]{2}$/', $headerCountry) === 1
            ? strtoupper($headerCountry)
            : null;
    }

    /**
     * A regisztrációs/kiegészítő űrlapokon épp kiválasztott ország: az explicit
     * ?country_code= paraméter, ennek hiányában a sikertelen beküldés után
     * visszatöltött (old) érték, végül a kérés országa. Az űrlap rejtett
     * country_code mezője és az ország-választó/ÁSZF-checkbox komponensek
     * ugyanezt használják - korábban a rejtett mező üres maradt, ha az oldal
     * paraméter nélkül nyílt meg, és minden beküldés "érvénytelen ÁSZF" hibára futott.
     *
     * Csak ismert (legal_countries-beli) országkód fogadható el, nagybetűsítve:
     * a vendégként elérhető ?country_code= érték a cache-kulcs része lenne
     * (LegalDocument::getLatestVersions()), így egy tetszőleges érték
     * korlátlan számú DB-lekérdezést és cache-kulcsot hozott volna létre.
     * Ismeretlen érték esetén a kérés országa a kiválasztott.
     */
    public function getSelectedCountry(): string
    {
        $country = request()->input('country_code', old('country_code'));

        if (is_string($country) && $country !== '') {
            $country = strtoupper($country);

            if (in_array($country, LegalCountry::getCountryCodes(), true)) {
                return $country;
            }
        }

        return $this->getRequestCountry();
    }

    public function isCountryInRegion(string $country, ?string $region): bool
    {
        $countriesAndRegions = LegalCountry::getRegionsForCountries();

        // Ha a kérés országkódjához (getRequestCountry()) nincs
        // legal_countries sor (pl. friss/teszt adatbázis, vagy egy ország,
        // amit még nem vettünk fel), a régi közvetlen tömb-elérés
        // "Undefined array key" hibát dobott - ilyenkor az ország
        // definíció szerint egyetlen régióhoz sem tartozik.
        return ($countriesAndRegions[$country] ?? null) === $region;
    }

    public function isKnownCountry(string $countryCode): bool
    {
        return in_array(strtoupper($countryCode), LegalCountry::getCountryCodes(), true);
    }

    /**
     * Azok a KÖTELEZŐ dokumentumtípusok (privacy_policy, terms), amelyekből van
     * publikált verzió, de az adott országra nincs hozzá szöveg - ilyen
     * országban a dokumentum teljesen eltűnik (nem egy régebbi verzió lép a
     * helyére), vagyis regisztrációkor és checkpointon elfogadás nélkül lehetne
     * továbbmenni. A publikálás eleve nem engedi a hiányos lefedettséget
     * (LegalDocumentPublisher), de egy utólag felvett vagy másik régióba tett
     * ország ilyenné válhat. Ismeretlen országra üres (azt az 'exists' szabály kezeli).
     *
     * @return list<string>
     */
    public function uncoveredDocumentTypes(string $countryCode): array
    {
        if (! $this->isKnownCountry($countryCode)) {
            return [];
        }

        $countryCode = strtoupper($countryCode);
        $region = LegalCountry::getRegionsForCountries()[$countryCode] ?? null;
        $global = $this->getPublishedDocuments();
        $local = $this->getPublishedDocuments($countryCode);
        $uncovered = [];

        if (isset($global['privacy_policy']) && ! isset($local['privacy_policy'])) {
            $uncovered[] = 'privacy_policy';
        }

        // Régió nélküli országnak nincs regionális ÁSZF-je, ha bármelyik régióhoz van publikált.
        $termsMissing = $region === null
            ? ! empty($global['terms'])
            : isset($global['terms'][$region]) && ! isset($local['terms'][$region]);

        if ($termsMissing) {
            $uncovered[] = 'terms';
        }

        return $uncovered;
    }

    /**
     * Validációs szabály a regisztrációs űrlapok country_code mezőjéhez: olyan
     * országból nem lehet regisztrálni, ahol egy publikált kötelező dokumentumnak
     * nincs szövege (lásd uncoveredDocumentTypes()).
     */
    public function countryCoverageRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $this->uncoveredDocumentTypes($value) !== []) {
                $fail(__('legal-compliance.country_not_covered'));
            }
        };
    }

    /**
     * A kérés országa megadható-e tartós ("otthoni") országnak: ismerjük, és a
     * publikált kötelező dokumentumok le vannak fedve a szövegével. Egy
     * ismeretlen ország nem tartozik régióhoz, így a user ÁSZF-je örökre
     * kiesne (default_region_code = null).
     */
    public function canSetRequestCountryAsDefault(): bool
    {
        $country = $this->getRequestCountry();

        return $this->isKnownCountry($country)
            && (LegalCountry::getRegionsForCountries()[strtoupper($country)] ?? null) !== null
            && $this->uncoveredDocumentTypes($country) === [];
    }

    /**
     * Ha a user épp a saját default_region_code-jának megfelelő országból
     * jelentkezik be/böngészik, a (korábbi ideiglenes utazás miatt) attól
     * eltérő temp_region_code-ot visszaállítja rá - e nélkül a
     * temp_region_code örökre "beragadna" az utolsó utazás régiójánál,
     * hiába tért vissza a user időközben a saját régiójába (lásd
     * LegalComplianceService::isCountryInRegion()-t is használó OR-feltételt:
     * amíg a temp_region_code régi marad, egy KÉSŐBBI, a temp_region_code-
     * dal egybeeső (de a jelenlegi hazatéréstől független) új utazás
     * tévesen "már megerősítettnek" tűnne).
     *
     * Két hívási pont van rá (mindkettő ezt a metódust hívja, hogy a logika
     * egyetlen helyen legyen): App\Listeners\HandleUserTempRegionListener
     * (login-kor - a user épp csak most jelentkezett be újra otthonról) és
     * App\Http\Middleware\EnsureLegalCompliance (minden authentikált 'web'
     * kérésen, lásd ott a docblockot - egy hosszan élő session esetén,
     * kijelentkezés nélküli hazatéréskor is lefut, nem csak login-kor).
     */
    public function resetTempRegionIfBackHome(User $user, string $requestCountry): void
    {
        if ($user->default_region_code === $user->temp_region_code) {
            return;
        }

        if ($this->isCountryInRegion($requestCountry, $user->default_region_code)) {
            $user->temp_region_code = $user->default_region_code;
            $user->save();
        }
    }

    /**
     * A 'version' (és 'route') mellett az 'id'-t (regionális típusoknál a
     * 'legal_region_id'-t is) is átadja - ezek már ott vannak a
     * LegalDocument::getLatestVersions() (cache-elt) eredményében, csak
     * korábban itt eldobásra kerültek, ami miatt logAcceptance()-nek
     * DB-ből kellett őket visszakeresnie (lásd ott).
     */
    public function getPublishedDocuments(?string $countryCode = null): array
    {
        $countryCode = $countryCode === '' ? null : $countryCode;

        // Ismeretlen országkódra nincs dokumentum, és nem is hozunk létre
        // hozzá DB-lekérdezést vagy cache-kulcsot (lásd getSelectedCountry()).
        if ($countryCode !== null && ! $this->isKnownCountry($countryCode)) {
            return [];
        }

        $latestVersions = LegalDocument::getLatestVersions($countryCode);
        $publishedDocuments = [];

        foreach ($latestVersions as $document) {
            if (! isset($publishedDocuments[$document['type']])) {
                $publishedDocuments[$document['type']] = [];
            }

            if (! is_null($document['region_code'])) {
                if (! isset($publishedDocuments[$document['type']][$document['region_code']])) {
                    $publishedDocuments[$document['type']][$document['region_code']]['version'] = $document['max_version'];
                    $publishedDocuments[$document['type']][$document['region_code']]['id'] = $document['id'];
                    $publishedDocuments[$document['type']][$document['region_code']]['legal_region_id'] = $document['legal_region_id'];
                    // A 'route' kulcsot MINDIG beállítjuk (null-ra, ha nincs
                    // countryCode/url) - a checkpoint.blade.php és a
                    // legal-compliance.components.checkboxes ezt feltétel
                    // nélkül olvassa ki (pl. $published['terms'][$region]['route']),
                    // egy hiányzó kulcs "Undefined array key" hibát dobna
                    // (lásd default_country_code=null userek, pl. a
                    // TestUserSeeder docblockja is ezt a bugot írja le).
                    $publishedDocuments[$document['type']][$document['region_code']]['route'] = $document['url'] ?? null;
                }
            } else {
                $publishedDocuments[$document['type']]['version'] = $document['max_version'];
                $publishedDocuments[$document['type']]['id'] = $document['id'];
                $publishedDocuments[$document['type']]['route'] = $document['url'] ?? null;
            }
        }

        return $publishedDocuments;
    }

    public function getUserCompliance(User $user): array
    {
        // Az accepted_compliance 'array' cast-os, ezért már dekódolt tömböt kapunk.
        return $user->accepted_compliance ?? [];
    }

    public function isLegalDocumentNeedAcceptance(
        string $documentType,
        array $published,
        array $userCompliance,
        ?string $region = null
    ): int|false {
        if (is_null($region)) {
            $latestDocument = $published[$documentType]['version'] ?? 0;
            $userDocument = $userCompliance[$documentType] ?? 0;
        } else {
            $latestDocument = $published[$documentType][$region]['version'] ?? 0;
            $userDocument = $userCompliance[$documentType][$region] ?? 0;
        }

        return ($latestDocument > 0 && $userDocument < $latestDocument) ? $latestDocument : false;
    }

    /**
     * A checkpoint-döntéshez kellő 4 érték (publikált dokumentumok, a user
     * eddigi elfogadásai, a régiója, és hogy melyik dokumentumtípus esedékes
     * épp neki) - szó szerint megegyező számítás kellett két helyen
     * (PublicComplianceController::checkpoint(): a checkpoint oldalt
     * rendereli ez alapján; AcceptDocumentRequest::rules(): ugyanebből építi
     * a validációs szabályokat), ezért lett innen kiemelve egyetlen közös
     * helyre - mindkét hívó mind a 4 értéket felhasználja utána.
     */
    public function getComplianceCheckpointState(User $user): array
    {
        $published = $this->getPublishedDocuments($user->default_country_code);
        $userCompliance = $this->getUserCompliance($user);
        $region = $user->default_region_code;

        $required = [
            'privacy_policy' => $this->isLegalDocumentNeedAcceptance('privacy_policy', $published, $userCompliance),
            'terms' => $this->isLegalDocumentNeedAcceptance('terms', $published, $userCompliance, $region),
            'marketing_consent' => $this->isMarketingConsentRenewalDue($published, $userCompliance),
        ];

        return compact('published', 'userCompliance', 'region', 'required');
    }

    /**
     * A marketing hozzájárulás önkéntes (GDPR 7. cikk): a checkpoint csak
     * annak kéri az új verzióját, aki egy korábbi verzióhoz már hozzájárult.
     * Aki sosem járult hozzá, vagy visszavonta (lásd withdrawMarketingConsent()),
     * annál a "nincs elfogadott verzió" állapot nem esedékes elfogadás -
     * különben a nem kötelező checkbox kihagyása után a checkpoint minden
     * kérésnél újra előjönne, vagyis a hozzájárulás kikényszerített lenne.
     */
    public function isMarketingConsentRenewalDue(array $published, array $userCompliance): int|false
    {
        if (($userCompliance['marketing_consent'] ?? 0) <= 0) {
            return false;
        }

        return $this->isLegalDocumentNeedAcceptance('marketing_consent', $published, $userCompliance);
    }

    /**
     * A Fiókom oldal "Marketing hozzájárulás" kártyája: a user országára
     * publikált legfrissebb marketing hozzájárulás elfogadása. Hamis, ha
     * nincs publikált dokumentum (ilyenkor nincs mihez hozzájárulni).
     */
    public function grantMarketingConsent(User $user): bool
    {
        $published = $this->getPublishedDocuments($user->default_country_code);

        if (! isset($published['marketing_consent'])) {
            return false;
        }

        $version = $published['marketing_consent']['version'];
        $userCompliance = $this->getUserCompliance($user);

        if (($userCompliance['marketing_consent'] ?? null) === $version) {
            return true;
        }

        $userCompliance['marketing_consent'] = $version;
        $user->accepted_compliance = $userCompliance;
        $user->save();

        $this->logAcceptance($user->id, 'marketing_consent', $version, $user->default_country_code, documentId: $published['marketing_consent']['id'] ?? null);

        return true;
    }

    /**
     * A marketing hozzájárulás visszavonása: a user elfogadott verziója
     * törlődik (a checkpoint ezután nem kéri újra, lásd
     * isMarketingConsentRenewalDue()), a visszavonás pedig ugyanabba az
     * elfogadási naplóba kerül 'marketing_consent_withdrawal' típussal, a
     * visszavont dokumentumra hivatkozva - a hozzájárulás és a visszavonás
     * időpontja így később is igazolható.
     */
    public function withdrawMarketingConsent(User $user): void
    {
        $userCompliance = $this->getUserCompliance($user);
        $version = $userCompliance['marketing_consent'] ?? null;

        if (! $version) {
            return;
        }

        unset($userCompliance['marketing_consent']);
        $user->accepted_compliance = $userCompliance;
        $user->save();

        $this->logMarketingWithdrawal($user, (int) $version);
    }

    /**
     * A visszavonás naplósora a visszavont (publikált) verzió dokumentumára hivatkozik.
     */
    private function logMarketingWithdrawal(User $user, int $version): void
    {
        $documentId = LegalDocument::where('type', 'marketing_consent')
            ->where('version', $version)
            ->where('is_published', true)
            ->value('id');

        $this->logAcceptance($user->id, 'marketing_consent_withdrawal', $version, $user->default_country_code, documentId: $documentId);
    }

    private function getLastDocumentVersion(
        string $documentType,
        array $published,
        ?string $region = null
    ): int|false {
        return is_null($region) ? $published[$documentType]['version'] ?? false : $published[$documentType][$region]['version'] ?? false;
    }

    /**
     * Módfüggő szabályok (lásd config('legal-compliance.acceptance_mode')
     * docblockja) a regisztrációs űrlapokhoz. Regisztrációkor MINDIG esedékes
     * minden publikált terms (nincs korábbi userCompliance-hez képest
     * összehasonlítás, mint isLegalDocumentNeedAcceptance()-ben).
     *
     * A privacy_policy-hoz regisztrációkor nincs mező és szabály: az nem
     * elfogadandó dokumentum, csak tájékoztatás (a checkboxes.blade.php
     * szöveges tudnivalóban linkeli). A ténylegesen megjelenített verziót a
     * regisztráció ettől függetlenül naplózza (lásd logAcceptance() hívások a
     * RegisterController/CreatesRegisteredUser osztályokban). 'implicit'
     * módban a terms-hez sincs mező - a form beküldése maga az elfogadás.
     */
    public function getCheckboxRulesForValidation(string $countryCode): array
    {
        $rules = [];
        $published = $this->getPublishedDocuments($countryCode);
        $countryRegionMap = LegalCountry::getRegionsForCountries();
        $region = $countryRegionMap[$countryCode] ?? null;
        $mode = config('legal-compliance.acceptance_mode', 'checkboxes');

        if (in_array($mode, ['checkboxes', 'single_checkbox'], true) && isset($published['terms'])) {
            $rules['terms'] = 'required|in:'.$this->getLastDocumentVersion('terms', $published, $region);
        }

        if (isset($published['marketing_consent'])) {
            // GDPR-értelemben vett önálló "consent" - sosem kötelező (lásd
            // config('legal-compliance.acceptance_mode') docblockja), ha be
            // van pipálva, csak az értékét validáljuk manipuláció ellen.
            $rules['marketing_consent'] = 'nullable|in:'.$this->getLastDocumentVersion('marketing_consent', $published);
        }

        return $rules;
    }

    /**
     * Az esedékes dokumentumok listája a teljes szöveggel - az API-s
     * checkpoint-nézet (Api\LegalController::pending()) adata, ugyanabból a
     * számításból, mint a webes checkpoint oldal (getComplianceCheckpointState()).
     * Minden elem: type, version, title, content (a user országára szóló,
     * megtisztított HTML), url (a publikált másolat) és consent:
     * - 'required': az ÁSZF explicit elfogadása (checkboxes/single_checkbox mód),
     * - 'implicit': az ÁSZF-et a beküldés maga elfogadja (implicit mód),
     * - 'informational': az adatkezelési tájékoztató, csak a megjelenítést naplózzuk,
     * - 'optional': a marketing hozzájárulás (GDPR 7. cikk), sosem kötelező.
     *
     * @return array{mode: string, region: ?string, documents: list<array{type: string, version: int, title: ?string, content: ?string, url: ?string, consent: string}>}
     */
    public function pendingDocumentsFor(User $user): array
    {
        ['published' => $published, 'region' => $region, 'required' => $required] = $this->getComplianceCheckpointState($user);
        $mode = config('legal-compliance.acceptance_mode', 'checkboxes');

        $entries = [];

        if ($required['privacy_policy']) {
            $entries['privacy_policy'] = [$published['privacy_policy'], 'informational'];
        }

        if ($required['terms']) {
            $entries['terms'] = [$published['terms'][$region], $mode === 'implicit' ? 'implicit' : 'required'];
        }

        if ($required['marketing_consent']) {
            $entries['marketing_consent'] = [$published['marketing_consent'], 'optional'];
        }

        $texts = $entries === [] ? collect() : LegalDocumentCountry::query()
            ->join('legal_countries', 'legal_countries.id', '=', 'legal_document_countries.legal_country_id')
            ->whereIn('legal_document_countries.legal_document_id', collect($entries)->pluck('0.id')->filter())
            ->where('legal_countries.code', strtoupper((string) $user->default_country_code))
            ->get(['legal_document_countries.legal_document_id', 'legal_document_countries.title', 'legal_document_countries.content', 'legal_document_countries.url'])
            ->keyBy('legal_document_id');

        $documents = [];

        foreach ($entries as $type => [$document, $consent]) {
            $text = $texts->get($document['id'] ?? 0);

            $documents[] = [
                'type' => $type,
                'version' => (int) $document['version'],
                'title' => $text?->title,
                'content' => $text?->content,
                'url' => $text?->url ?: ($document['route'] ?? null),
                'consent' => $consent,
            ];
        }

        return ['mode' => $mode, 'region' => $region, 'documents' => $documents];
    }

    /**
     * Az elfogadási előzmény soronkénti, megnyitható dokumentum-URL-je: az
     * elfogadáskori ország szövege, ennek hiányában a dokumentum bármelyik
     * országának szövege (egy régió országai ugyanazt a dokumentumot kapják).
     * Nincs URL-je (null), ha a dokumentumhoz nincs publikált szöveg-link. A
     * webes history() és az API közös logikája; a kulcsok a bemenet kulcsai.
     *
     * @param  Collection<int, object>  $acceptances
     * @return array<int, ?string>
     */
    public function documentUrlsForAcceptances(Collection $acceptances): array
    {
        $urlsByDocument = LegalDocumentCountry::urlsByDocument($acceptances->pluck('legal_document_id'));

        return $acceptances->map(function ($acceptance) use ($urlsByDocument) {
            $urls = $urlsByDocument[$acceptance->legal_document_id] ?? [];

            return $urls[strtoupper((string) $acceptance->country_code)] ?? (reset($urls) ?: null);
        })->all();
    }

    /**
     * A user alapértelmezett ('default') vagy ideiglenes ('temp') régiójának
     * rögzítése a kérés országa alapján - a webes PublicComplianceController::
     * storeRegion() és az API (Api\LegalController::storeRegion()) közös
     * logikája.
     *
     * A tartós költözés (default) a régió mellett az országot is átírja
     * (default_country_code): a dokumentumok az ország szerint töltődnek be,
     * a régi ország szövege pedig nem tartalmazza az új régió ÁSZF-jét. A
     * regionális dokumentumtípusok (ÁSZF) elfogadása az új régió már
     * elfogadott verziójára áll át (vagy 0-ra), hogy a checkpoint a hiányzót
     * kérje. Olyan országot nem lehet tartósnak megadni, amelynek nincs régiója
     * (ismeretlen ország), vagy amelyhez nincs minden publikált kötelező
     * dokumentum szövege (lásd canSetRequestCountryAsDefault()): ilyenkor nem
     * történik változás, és hamis a visszatérési érték. Az ideiglenes
     * tartózkodás ismeretlen országban megengedett (null régió).
     *
     * @return bool igaz, ha a változtatás megtörtént
     */
    public function storeRequestRegion(User $user, string $locationType): bool
    {
        $requestCountry = $this->getRequestCountry();
        $region = LegalCountry::getRegionsForCountries()[$requestCountry] ?? null;

        if ($locationType !== 'default') {
            $user->update(['temp_region_code' => $region]);

            return true;
        }

        if (! $this->canSetRequestCountryAsDefault()) {
            return false;
        }

        $userCompliance = $this->getUserCompliance($user);
        $acceptanceRepository = app(LegalAcceptanceRepository::class);

        foreach (config('legal-compliance.regional_document_types') as $type) {
            $existingVersion = $acceptanceRepository->getAcceptanceForUser($type, $region, $user->id)?->version;
            $userCompliance[$type] = [$region => $existingVersion ?? 0];
        }

        $user->update([
            'accepted_compliance' => $userCompliance,
            'default_region_code' => $region,
            'default_country_code' => $requestCountry,
            'temp_region_code' => $region,
        ]);

        return true;
    }

    /**
     * A checkpoint űrlap beküldése: az esedékes dokumentumok elfogadásának
     * rögzítése a user rekordján és az elfogadási naplóban - a webes
     * PublicComplianceController::accept() és az API közös logikája. A
     * paraméterek a getComplianceCheckpointState() értékei (a webes
     * AcceptDocumentRequest ugyanezt validálja).
     *
     * A privacy_policy nem elfogadandó dokumentum, csak tájékoztatás: ha
     * esedékes, a beküldés naplózza a megjelenített verziót (nincs hozzá
     * checkbox). Az ÁSZF-nek 'checkboxes'/'single_checkbox' módban saját
     * checkbox-a van ($termsChecked; a validáció már kikényszerítette, ha
     * esedékes volt), 'implicit' módban a beküldés maga jelenti az elfogadást.
     * A marketing_consent minden módban önálló, nem kötelező checkbox.
     *
     * @param  array<string, mixed>  $published  getPublishedDocuments()
     * @param  array<string, mixed>  $userCompliance  a beküldés előtti elfogadások
     * @param  array<string, int|false>  $required  melyik dokumentumtípus esedékes
     */
    public function recordCheckpointAcceptance(User $user, array $published, array $userCompliance, array $required, bool $termsChecked, bool $marketingChecked): void
    {
        $userCountry = $user->default_country_code;
        $region = $user->default_region_code;

        $mode = config('legal-compliance.acceptance_mode', 'checkboxes');
        $acceptsPrivacyPolicy = (bool) $required['privacy_policy'];
        // Csak létező, publikált ÁSZF-et lehet elfogadni: egy már elfogadott (vagy nem is publikált) dokumentumra
        // beküldött jelölőnégyzet (pl. egy másik lapon már elküldött, elavult űrlap) nem lehet hiba.
        $acceptsTerms = ($mode === 'implicit' ? (bool) $required['terms'] : $termsChecked)
            && isset($published['terms'][$region]['version']);

        // A beküldés a user sorának zárolása alatt fut: két párhuzamos (pl.
        // duplán kattintott) beküldés egymás után látja az elfogadott
        // állapotot, így az elfogadás naplósora nem keletkezik kétszer.
        DB::transaction(function () use ($user, $published, $userCompliance, $required, $marketingChecked, $userCountry, $region, $acceptsPrivacyPolicy, $acceptsTerms): void {
            // A ténylegesen tárolt (zárolt, mentés előtti) elfogadási állapot -
            // ehhez hasonlítjuk az újonnan beküldött verziókat, és erre épül a mentés.
            $originalCompliance = $this->lockedCompliance($user);
            $userCompliance = [...$userCompliance, ...$originalCompliance];

            if ($acceptsPrivacyPolicy) {
                $version = $published['privacy_policy']['version'];
                $alreadyAccepted = ($originalCompliance['privacy_policy'] ?? null) === $version;
                $userCompliance['privacy_policy'] = $version;

                if (! $alreadyAccepted) {
                    $this->logAcceptance($user->id, 'privacy_policy', $version, $userCountry, documentId: $published['privacy_policy']['id'] ?? null);
                }
            }

            if ($acceptsTerms) {
                $version = $published['terms'][$region]['version'];
                $alreadyAccepted = ($originalCompliance['terms'][$region] ?? null) === $version;
                $userCompliance['terms'] = [$region => $version];

                if (! $alreadyAccepted) {
                    $this->logAcceptance(
                        $user->id,
                        'terms',
                        $version,
                        $userCountry,
                        $published['terms'][$region]['legal_region_id'] ?? null,
                        $region,
                        $published['terms'][$region]['id'] ?? null,
                    );
                }
            }

            if ($marketingChecked && isset($published['marketing_consent'])) {
                $version = $published['marketing_consent']['version'];
                $alreadyAccepted = ($originalCompliance['marketing_consent'] ?? null) === $version;
                $userCompliance['marketing_consent'] = $version;

                if (! $alreadyAccepted) {
                    $this->logAcceptance($user->id, 'marketing_consent', $version, $userCountry, documentId: $published['marketing_consent']['id'] ?? null);
                }
            } elseif ($required['marketing_consent'] && isset($userCompliance['marketing_consent'])) {
                // Az új verzió elutasítása (a nem kötelező checkbox üresen
                // hagyása) a korábbi hozzájárulás visszavonása: a régi verzió
                // nem maradhat érvényben, különben a checkpoint minden
                // kérésnél újra előjönne, vagyis a hozzájárulás kikényszerített
                // lenne (GDPR 7. cikk). A visszavonás ugyanúgy naplózódik, mint
                // a Fiókom oldali.
                $withdrawnVersion = (int) $userCompliance['marketing_consent'];
                unset($userCompliance['marketing_consent']);

                $this->logMarketingWithdrawal($user, $withdrawnVersion);
            }

            $user->accepted_compliance = $userCompliance;
            $user->default_region_code = $region;
            $user->save();
        });
    }

    /**
     * A user tárolt elfogadásai a sor zárolásával (tranzakción belül hívandó).
     *
     * @return array<string, mixed>
     */
    private function lockedCompliance(User $user): array
    {
        $compliance = User::query()->whereKey($user->id)->lockForUpdate()->value('accepted_compliance');

        return is_string($compliance) ? (json_decode($compliance, true) ?? []) : ($compliance ?? []);
    }

    /**
     * @param  int|null  $documentId  Ha a hívó már ismeri (pl. a cache-elt
     *                                getPublishedDocuments()-ből), átadható közvetlenül, hogy ne kelljen
     *                                itt újra lekérdezni a LegalDocument-et type+version(+region) alapján.
     */
    public function logAcceptance(int $userId, string $type, int $version, ?string $countryCode, ?int $regionId = null, ?string $regionCode = null, ?int $documentId = null): void
    {
        $documentId ??= LegalDocument::where('type', $type)
            ->where('version', $version)
            ->when($regionId, function ($q) use ($regionId) {
                return $q->where('legal_region_id', $regionId);
            })
            ->value('id');

        if ($documentId) {
            app(LegalAcceptanceRepository::class)->logAcceptance([
                'user_id' => $userId,
                'legal_document_id' => $documentId,
                'type' => $type,
                'country_code' => $countryCode,
                'version' => $version,
                'region_code' => $regionCode,
                'locale' => app()->getLocale(),
                'ip_address' => request()->ip(),
                // A user_agent oszlop 255 karakteres: a hosszú (pl. in-app böngészős)
                // értékek szigorú módban 500-at adnának.
                'user_agent' => Str::limit((string) request()->userAgent(), 255, '') ?: null,
            ]);
        }
    }
}
