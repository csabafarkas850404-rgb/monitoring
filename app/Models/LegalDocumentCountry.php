<?php

namespace App\Models;

use App\Traits\HasQueuedAudits;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egy jogi dokumentum (LegalDocument) országonkénti szövege - auditált,
 * mint maga a dokumentum: ki, mikor, melyik országhoz milyen szöveget
 * rendelt.
 */
class LegalDocumentCountry extends Model
{
    use HasQueuedAudits;

    protected $fillable = ['legal_document_id', 'legal_country_id', 'title', 'content', 'url'];

    /**
     * @return BelongsTo<LegalDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class);
    }

    /**
     * A teljes szöveg helyett csak a hash-e kerül az audit naplóba (lásd
     * HasQueuedAudits::auditableAttributes()) - maga a szöveg a táblában
     * és a publikált S3-másolatban megmarad.
     *
     * @return list<string>
     */
    public function auditHashedAttributes(): array
    {
        return ['content'];
    }

    /**
     * @return BelongsTo<LegalCountry, $this>
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(LegalCountry::class, 'legal_country_id');
    }

    /**
     * A megadott dokumentumok országonkénti, nem üres URL-jei egyetlen
     * lekérdezéssel (az elfogadási előzmény linkjeihez).
     *
     * @param  iterable<int>  $documentIds
     * @return array<int, array<string, string>> dokumentum-id => [ORSZÁGKÓD => url]
     */
    public static function urlsByDocument(iterable $documentIds): array
    {
        $ids = collect($documentIds)->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return static::query()
            ->join('legal_countries', 'legal_countries.id', '=', 'legal_document_countries.legal_country_id')
            ->whereIn('legal_document_countries.legal_document_id', $ids)
            ->whereNotNull('legal_document_countries.url')
            ->where('legal_document_countries.url', '!=', '')
            ->get(['legal_document_countries.legal_document_id', 'legal_countries.code', 'legal_document_countries.url'])
            ->groupBy('legal_document_id')
            ->map(fn ($rows) => $rows->mapWithKeys(fn ($row) => [strtoupper($row->code) => $row->url])->all())
            ->all();
    }
}
