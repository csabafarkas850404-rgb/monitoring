<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\AddCountryTextsRequest;
use App\Http\Requests\StoreCountryRequest;
use App\Http\Requests\StoreDocumentRequest;
use App\Http\Requests\StoreRegionRequest;
use App\Http\Requests\UpdateCountryRequest;
use App\Http\Requests\UpdateRegionRequest;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Services\LegalDocumentPublisher;
use App\Services\LegalDocumentSanitizer;
use App\Support\Countries;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Locale;
use RuntimeException;

/**
 * Admin-jogosultsághoz kötve (lásd App\Http\Middleware\EnsureUserIsAdmin).
 */
class AdminComplianceController extends Controller
{
    /**
     * Show regions, countries, documents
     */
    public function index(Request $request): View
    {
        return view('legal-compliance.admin.index');
    }

    /**
     * Show
     */
    public function indexDocumentTypes(Request $request): View
    {
        return view('legal-compliance.admin.document-index');
    }

    public function indexRegions(): View
    {
        $regions = LegalRegion::withCount(['countries', 'documents'])->get();

        return view('legal-compliance.admin.regions', compact('regions'));
    }

    public function storeRegion(StoreRegionRequest $request): RedirectResponse
    {
        LegalRegion::create($request->only('name', 'code'));

        return redirect()->back()->with('success', __('legal-compliance.admin.region_added'));
    }

    public function updateRegion(UpdateRegionRequest $request, int $id): RedirectResponse
    {
        $region = LegalRegion::findOrFail($id);
        $region->update($request->only('name', 'code'));

        // A régió kódja bekerül a getRegionsForCountries() cache-elt
        // ország->régió térképébe is (lásd LegalCountry::getRegionsForCountries()) -
        // kód-módosításnál ezt is frissíteni kell, különben a régi kóddal
        // maradna érvényben (max. cache_ttls.regions_for_countries-ig, ami 1 óra).
        // wasChanged() nélkül változatlan adatok újraküldésekor is
        // feleslegesen ürülne ki a cache.
        if ($region->wasChanged()) {
            LegalCountry::forgetRegionsForCountries();
        }

        return redirect()->back()->with('success', __('legal-compliance.admin.region_updated'));
    }

    /**
     * A legal_countries.legal_region_id és legal_documents.legal_region_id
     * FK-ja CASCADE (lásd 2026_06_11_000001_create_compliance_base_tables.php) -
     * egy nem üres régió törlése DB szinten szó nélkül magával rántaná az
     * összes hozzá tartozó országot ÉS a rájuk publikált ÁSZF-verziókat is.
     * Ezt itt explicit blokkoljuk, hogy ez ne történhessen meg véletlenül egy
     * admin kattintással - előbb az országokat/dokumentumokat kell törölni.
     */
    public function destroyRegion(int $id): RedirectResponse
    {
        $region = LegalRegion::withCount(['countries', 'documents'])->findOrFail($id);

        if ($region->countries_count > 0 || $region->documents_count > 0) {
            return redirect()->back()->with(
                'error',
                __('legal-compliance.admin.region_delete_blocked')
            );
        }

        $region->delete();

        LegalCountry::forgetRegionsForCountries();

        return redirect()->back()->with('success', __('legal-compliance.admin.region_deleted'));
    }

    public function indexCountries(): View
    {
        $countries = LegalCountry::with('region')->withCount('documentCountries')->get();
        $regions = LegalRegion::all();
        $countryOptions = Countries::options();
        $localeOptions = collect(config('language-selector.locales'))
            ->mapWithKeys(fn (string $locale): array => [$locale => Locale::getDisplayLanguage($locale, app()->getLocale())])
            ->all();

        return view('legal-compliance.admin.countries', compact('countries', 'regions', 'countryOptions', 'localeOptions'));
    }

    public function storeCountry(StoreCountryRequest $request): RedirectResponse
    {
        LegalCountry::create($request->all());

        // Új ország azonnal megjelenjen a getRegionsForCountries() cache-elt
        // ország->régió térképében (lásd LegalCountry model), ne csak a
        // cache lejárta (cache_ttls.regions_for_countries, 1 óra) után.
        LegalCountry::forgetRegionsForCountries();

        return redirect()->back()->with('success', __('legal-compliance.admin.country_added'));
    }

    public function updateCountry(UpdateCountryRequest $request, int $id): RedirectResponse
    {
        $country = LegalCountry::findOrFail($id);
        $country->update($request->all());

        // wasChanged() nélkül változatlan adatok újraküldésekor is
        // feleslegesen ürülne ki a cache.
        if ($country->wasChanged()) {
            LegalCountry::forgetRegionsForCountries();
        }

        return redirect()->back()->with('success', __('legal-compliance.admin.country_updated'));
    }

    /**
     * A legal_document_countries.legal_country_id FK-ja NEM cascade -
     * egy már publikált/tervezet dokumentumverzióhoz kötött ország törlése
     * DB szinten úgyis elutasítódna (QueryException), ezt itt előre,
     * felhasználóbarát üzenettel kezeljük.
     */
    public function destroyCountry(int $id): RedirectResponse
    {
        $country = LegalCountry::withCount('documentCountries')->findOrFail($id);

        if ($country->document_countries_count > 0) {
            return redirect()->back()->with(
                'error',
                __('legal-compliance.admin.country_delete_blocked')
            );
        }

        $country->delete();

        LegalCountry::forgetRegionsForCountries();

        return redirect()->back()->with('success', __('legal-compliance.admin.country_deleted'));
    }

    public function indexDocuments(string $type, ?int $legalRegionId = null): View
    {
        $regions = LegalRegion::all();
        $documents = LegalDocument::where('type', $type)->with(['countries', 'region'])->orderBy(
            'version',
            'desc'
        )->get();

        if ($type === 'terms') {
            if (is_null($legalRegionId)) {
                $legalRegionId = $regions->first()?->id;
            }
            $countries = $legalRegionId
                ? LegalCountry::where('legal_region_id', $legalRegionId)->get()
                : collect();
        } else {
            $countries = LegalCountry::all();
        }

        // A típus (ÁSZF-nél a kiválasztott régió) legfrissebb publikált verziója, és azok az
        // országai, amelyekhez még nincs szöveg (pl. utólag felvett ország): ezekhez
        // verzióemelés nélkül adható szöveg (lásd addCountryTexts()).
        $coverageDocument = LegalDocument::where('type', $type)
            ->when($type === 'terms', fn ($query) => $query->where('legal_region_id', $legalRegionId))
            ->latestPublished()
            ->with('countries')
            ->first();
        $missingCountries = $coverageDocument ? app(LegalDocumentPublisher::class)->countriesWithoutText($coverageDocument) : collect();

        return view('legal-compliance.admin.documents', compact('type', 'documents', 'regions', 'countries', 'legalRegionId', 'coverageDocument', 'missingCountries'));
    }

    /**
     * Az űrlap nyelvenként egy szöveget kér (lásd documents.blade.php,
     * $countries->groupBy('default_locale')) - egy beküldött szöveg a régió
     * (terms esetén) ill. az összes (egyéb típusnál) azonos default_locale-ú
     * országához is bemásolódik. Enélkül pl. egy DE-nél kitöltött német
     * szöveg mellett AT-nek nem lenne legal_document_countries sora, és a
     * LegalDocument::getLatestVersions(AT) üres lenne: az osztrák user
     * regisztrációkor/checkpointon egyetlen dokumentumot sem kapna.
     */
    public function storeDocument(StoreDocumentRequest $request, string $type, LegalDocumentSanitizer $sanitizer): RedirectResponse
    {
        $countriesInScope = $type === 'terms'
            ? LegalCountry::where('legal_region_id', $request->legal_region_id)->get()
            : LegalCountry::all();

        DB::transaction(function () use ($type, $request, $sanitizer, $countriesInScope) {
            $doc = LegalDocument::create([
                'type' => $type,
                'legal_region_id' => $type === 'terms' ? $request->legal_region_id : null,
                'version' => $request->version,
                'is_published' => false,
            ]);

            $localizations = [];

            foreach ($request->countries as $countryId => $data) {
                $localization = [
                    'title' => $data['title'] ?? ucfirst(str_replace('_', ' ', $type)),
                    // A tartalom a Trix WYSIWYG szerkesztőből érkezik, és a
                    // legal-compliance.template raw kimenettel ({!! !!})
                    // illeszti a publikált, S3-ra kerülő HTML-be - lásd
                    // LegalDocumentSanitizer docblockja, miért ez az
                    // egyetlen, kihagyhatatlan tisztítási pont.
                    'content' => $sanitizer->sanitize($data['content'] ?? ''),
                ];

                $submittedCountry = $countriesInScope->firstWhere('id', (int) $countryId);
                $targetCountryIds = $submittedCountry
                    ? $countriesInScope->where('default_locale', $submittedCountry->default_locale)->pluck('id')
                    : collect([(int) $countryId]);

                foreach ($targetCountryIds as $targetCountryId) {
                    $localizations[$targetCountryId] ??= $localization;
                }

                // Az explicit beküldött ország a saját szövegét kapja, akkor
                // is, ha egy azonos nyelvű ország szövege már bemásolódott rá.
                $localizations[(int) $countryId] = $localization;
            }

            foreach ($localizations as $countryId => $localization) {
                LegalDocumentCountry::create([
                    'legal_document_id' => $doc->id,
                    'legal_country_id' => $countryId,
                    ...$localization,
                ]);
            }
        });

        return redirect()->back()->with('success', __('legal-compliance.admin.document_draft_saved'));
    }

    /**
     * A tényleges publikálást (országonkénti S3 feltöltés + is_published
     * flag + cache-invalidálás) a LegalDocumentPublisher végzi, szinkron -
     * lásd annak docblockját, miért nem queue job ez. Sikertelen S3
     * feltöltés esetén a dokumentum publikálatlan marad, és az admin
     * azonnal (nem a queue worker logjából) látja a hibát.
     */
    public function publishDocument(int $id, LegalDocumentPublisher $publisher): RedirectResponse
    {
        LegalDocument::findOrFail($id);

        try {
            $publisher->publish($id);
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', __('legal-compliance.admin.document_published'));
    }

    /**
     * Szöveg utólagos hozzáadása a típus (ÁSZF-nél a régió) már publikált,
     * legfrissebb verziójához - egy utólag felvett országhoz. A verzió nem
     * változik, ezért a meglévő userek nem kérnek újra-elfogadást. Mint a
     * storeDocument(), egy beküldött nyelvi szöveg a szöveg nélküli,
     * azonos alapnyelvű országokra is bemásolódik.
     */
    public function addCountryTexts(AddCountryTextsRequest $request, int $id, LegalDocumentPublisher $publisher, LegalDocumentSanitizer $sanitizer): RedirectResponse
    {
        $document = LegalDocument::with('countries')->findOrFail($id);
        $missing = $publisher->countriesWithoutText($document);
        $texts = [];

        foreach ($request->countries as $countryId => $data) {
            $submitted = $missing->firstWhere('id', (int) $countryId);

            if (! $submitted) {
                continue;
            }

            $text = ['title' => $data['title'], 'content' => $sanitizer->sanitize($data['content'])];

            foreach ($missing->where('default_locale', $submitted->default_locale) as $sameLocale) {
                $texts[$sameLocale->id] ??= $text;
            }

            $texts[$submitted->id] = $text;
        }

        try {
            $countryCodes = $publisher->addCountryTexts($id, $texts);
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', __('legal-compliance.admin.country_texts_added', ['countries' => implode(', ', $countryCodes)]));
    }
}
