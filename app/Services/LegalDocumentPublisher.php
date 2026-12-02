<?php

namespace App\Services;

use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Support\CrossRegionCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use RuntimeException;

/**
 * Egy jogi dokumentum publikálása: országonként legenerálja és feltölti az
 * S3-ra a statikus HTML fájlt, majd - csak ha MINDEGYIK ország feltöltése
 * sikerült - publikáltra állítja a dokumentumot és érvényteleníti a
 * kapcsolódó cache-eket (lásd LegalDocument::flushLatestVersionsCache()).
 *
 * Szándékosan szinkron (nem queue job): admin-only, ritka művelet (új
 * ÁSZF/adatkezelési nyilatkozat nem gyakran kerül publikálásra), az
 * országonkénti S3 PUT-ok együttes ideje admin kéréshez elfogadható
 * (néhány másodperc még nagyobb országlistánál is) - cserébe az admin
 * AZONNAL látja, ha a publikálás elhasal (pl. érvénytelen S3 hitelesítő
 * adat), nem kell a queue worker logját/failed_jobs táblát vadászni hozzá.
 */
class LegalDocumentPublisher
{
    /**
     * Hiányos lefedettséggel nem publikálható: a hatókör (ÁSZF-nél a régió
     * országai, egyébként minden ország) minden országához kell szöveg. A
     * legfrissebb publikált verzió az, ami számít (LegalDocument::
     * scopeLatestPublished()), ezért egy hiányos új verzió az érintett
     * országban a teljes dokumentumot eltüntetné (nem a régebbi verzió lépne a
     * helyére), vagyis ott elfogadás nélkül lehetne regisztrálni.
     *
     * @throws RuntimeException ha a lefedettség hiányos, vagy bármelyik ország
     *                          S3 feltöltése sikertelen - ilyenkor a dokumentum publikálatlan marad.
     */
    public function publish(int $legalDocumentId): void
    {
        $doc = LegalDocument::with('countries.country', 'region')->findOrFail($legalDocumentId);

        $uncovered = $this->countriesWithoutText($doc);

        if ($uncovered->isNotEmpty()) {
            throw new RuntimeException(
                __('legal-compliance.admin.publish_incomplete_coverage', ['countries' => $uncovered->pluck('code')->implode(', ')])
            );
        }

        $stylesheetPath = $this->uploadStylesheet($doc->id);

        foreach ($doc->countries as $documentForCountry) {
            $this->uploadCountryText($doc, $documentForCountry, $stylesheetPath);
            $documentForCountry->save();
        }

        $doc->is_published = true;
        $doc->save();

        $this->flushCaches($doc);
    }

    /**
     * Országonkénti szöveg utólagos hozzáadása egy MÁR PUBLIKÁLT, legfrissebb
     * dokumentumverzióhoz (pl. egy új ország felvétele után): a verziószám nem
     * változik, ezért a meglévő userek nem kérnek újra-elfogadást - a szöveg
     * csak a korábban szöveg nélküli országok usereinek (és regisztrálóinak)
     * válik elérhetővé. Csak a tényleg hiányzó országokra fogad szöveget.
     * Előbb minden fájl feltöltődik, és csak ezután íródnak a DB-sorok, így egy
     * sikertelen feltöltés nem hagy félig hozzáadott szövegeket.
     *
     * @param  array<int, array{title: string, content: string}>  $texts  országazonosító => szöveg
     * @return list<string> a szöveget kapott országok kódjai
     *
     * @throws RuntimeException ha a dokumentum nem a legfrissebb publikált verzió, nincs hiányzó ország a beküldöttek között, vagy a feltöltés sikertelen.
     */
    public function addCountryTexts(int $legalDocumentId, array $texts): array
    {
        $doc = LegalDocument::with('countries.country', 'region')->findOrFail($legalDocumentId);

        if (! LegalDocument::query()->latestPublished()->whereKey($doc->id)->exists()) {
            throw new RuntimeException(__('legal-compliance.admin.country_texts_not_latest'));
        }

        $missing = $this->countriesWithoutText($doc)->filter(fn (LegalCountry $country) => isset($texts[$country->id]));

        if ($missing->isEmpty()) {
            throw new RuntimeException(__('legal-compliance.admin.country_texts_nothing_missing'));
        }

        $stylesheetPath = $this->uploadStylesheet($doc->id);
        $created = $missing->map(function (LegalCountry $country) use ($doc, $texts, $stylesheetPath): LegalDocumentCountry {
            // Egy korábbi, üres szövegű sor ugyanazon az országon felülíródik (az egyediség: dokumentum + ország).
            $text = $doc->countries->firstWhere('legal_country_id', $country->id) ?? new LegalDocumentCountry(['legal_document_id' => $doc->id, 'legal_country_id' => $country->id]);
            $text->fill(['title' => $texts[$country->id]['title'], 'content' => $texts[$country->id]['content']]);
            $text->setRelation('country', $country);

            $this->uploadCountryText($doc, $text, $stylesheetPath);

            return $text;
        });

        DB::transaction(fn () => $created->each->save());

        $this->flushCaches($doc);

        return $missing->pluck('code')->values()->all();
    }

    /**
     * Egy ország szövegének legenerálása és feltöltése S3-ra; a sor url-jét
     * beállítja (a mentés a hívó dolga).
     *
     * @throws RuntimeException ha a feltöltés sikertelen.
     */
    private function uploadCountryText(LegalDocument $doc, LegalDocumentCountry $text, string $stylesheetPath): void
    {
        $fileName = "{$doc->type}_{$text->country->code}_v{$doc->version}.html";
        $fileContent = view('legal-compliance.template', [
            'title' => $text->title,
            'content' => $text->content,
            'locale' => $text->country->default_locale,
            // Relatív URL: a HTML és a CSS ugyanabban a legal-documents/ "mappában" van.
            'stylesheetUrl' => $stylesheetPath,
        ])->render();

        $s3Path = "legal-documents/{$fileName}";

        $written = Storage::disk('s3')->put($s3Path, $fileContent, [
            'ContentType' => 'text/html',
            ...self::publicVisibility(),
        ]);

        if (! $written) {
            throw new RuntimeException(
                __('legal-compliance.admin.publish_failed_s3', ['path' => $s3Path, 'id' => $doc->id])
            );
        }

        $text->url = Storage::disk('s3')->url($s3Path);
    }

    /**
     * A publikált dokumentum cache-einek érvénytelenítése.
     */
    private function flushCaches(LegalDocument $doc): void
    {
        // config('legal-compliance.cache_keys.published_document') egy
        // STRING (nem tömb) - ez a cache-kulcs csak a publikált dokumentum
        // ehhez a type-hoz tartozó cache-ét törli.
        CrossRegionCache::forget(config('legal-compliance.cache_keys.published_document').':'.$doc->type);

        // Ugyanígy a getLatestVersions() cache-ét is törölni kell - enélkül a
        // EnsureLegalCompliance middleware / checkpoint() akár egy órán át a
        // publikálás előtti verziót látta volna, és nem kérte volna a
        // usereket az új dokumentum elfogadására.
        LegalDocument::flushLatestVersionsCache();
    }

    /**
     * A hatókör (ÁSZF-nél a régió országai, egyébként minden ország) azon
     * országai, amelyekhez nincs (vagy üres) szöveg a dokumentumon.
     *
     * @return Collection<int, LegalCountry>
     */
    public function countriesWithoutText(LegalDocument $doc): Collection
    {
        $covered = $doc->countries
            ->filter(fn ($text) => trim(strip_tags((string) $text->content)) !== '')
            ->pluck('legal_country_id')
            ->all();

        return LegalCountry::query()
            ->when($doc->type === 'terms', fn ($query) => $query->where('legal_region_id', $doc->legal_region_id))
            ->whereNotIn('id', $covered)
            ->orderBy('code')
            ->get();
    }

    /**
     * A publikált ÁSZF-et/adatkezelési tájékoztatót anonim látogatók nyitják
     * meg a mentett sima (nem aláírt) URL-en. CDN nélkül ehhez publikus
     * objektum-ACL kell (különben 403 AccessDenied); a general bucket elé tett
     * CloudFronttal (config('filesystems.public_cdn_url')) a bucket privát
     * marad, és egy public-read ACL-es feltöltést a Block Public Access
     * elutasítana - ilyenkor nincs ACL, a CDN olvas.
     *
     * @return array{visibility?: 'public'}
     */
    private static function publicVisibility(): array
    {
        return config('filesystems.public_cdn_url') ? [] : ['visibility' => 'public'];
    }

    /**
     * A lefordított legal-document.scss feltöltése a HTML-ek mellé, tartalom-
     * hashes néven - így egy későbbi build/deploy (új Vite hash, törölt régi
     * build fájl) nem töri el a már publikált dokumentumok kinézetét, és egy
     * változatlan stíluslap ugyanarra a kulcsra íródik felül.
     *
     * @return string a legal-documents/ mappához relatív útvonal
     *
     * @throws RuntimeException ha a feltöltés sikertelen.
     */
    private function uploadStylesheet(int $legalDocumentId): string
    {
        $css = Vite::content('resources/sass/legal-document.scss');
        $relativePath = 'assets/legal-document-'.substr(md5($css), 0, 12).'.css';
        $s3Path = "legal-documents/{$relativePath}";

        $written = Storage::disk('s3')->put($s3Path, $css, [
            'ContentType' => 'text/css',
            ...self::publicVisibility(),
        ]);

        if (! $written) {
            throw new RuntimeException(
                __('legal-compliance.admin.publish_failed_s3', ['path' => $s3Path, 'id' => $legalDocumentId])
            );
        }

        return $relativePath;
    }
}
