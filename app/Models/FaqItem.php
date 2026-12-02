<?php

namespace App\Models;

use App\Services\FaqContentService;
use App\Traits\HasQueuedAudits;
use App\Traits\HasTranslatedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Egy kérdés-válasz pár egy App\Models\FaqCategory alatt - a
 * hibabejelentő oldalon (App\Http\Controllers\SupportReportController) ez
 * a "próbáld ki ezt előbb" lista, mielőtt a felhasználó az AI chatbothoz
 * vagy ticket-íráshoz jutna. Nem menüponthoz kötődő extra problémák (pl.
 * "nem jött meg az aktiváló email") is egyszerűen ide tartozó sorok, a
 * hozzájuk legközelebb álló kategória alatt.
 */
#[Fillable(['faq_category_id', 'question', 'answer', 'sort_order', 'is_active'])]
class FaqItem extends Model
{
    use HasQueuedAudits, HasTranslatedFields;

    protected static function booted(): void
    {
        static::saved(fn () => FaqContentService::flush());
        static::deleted(fn () => FaqContentService::flush());
    }

    protected function casts(): array
    {
        return [
            'question' => 'array',
            'answer' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<FaqCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(FaqCategory::class, 'faq_category_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return array{question: array<string, string>, answer: array<string, string>}
     */
    public function toContentArray(): array
    {
        return [
            'question' => $this->question,
            'answer' => $this->answer,
        ];
    }
}
