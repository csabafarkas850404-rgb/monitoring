<?php

namespace App\Models;

use App\Services\FaqContentService;
use App\Traits\HasQueuedAudits;
use App\Traits\HasTranslatedFields;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Egy aloldalhoz (vagy "egyéb") tartozó GYIK-kategória - lásd
 * App\Services\FaqContentService (a publikus oldal és a hibabejelentő ebből
 * olvas, cache-elve). A `key`
 * ugyanaz a slug-lista, amit App\Http\Controllers\SupportReportController
 * a hibabejelentő legördülőjéhez használ - egy kategória mindkét helyen
 * ugyanazt jelenti.
 */
#[Fillable(['key', 'title', 'guest_reportable', 'sort_order', 'is_active'])]
class FaqCategory extends Model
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
            'title' => 'array',
            'guest_reportable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<FaqItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(FaqItem::class)->orderBy('sort_order');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * A hibabejelentő legördülőjében (App\Http\Controllers\
     * SupportReportController) és a beküldés-validáláshoz (App\Http\
     * Requests\StoreSupportTicketRequest, App\Http\Requests\
     * SendSupportChatMessageRequest) is ugyanaz a szabály: nem
     * bejelentkezett felhasználó csak a `guest_reportable=true`
     * kategóriákat érheti el.
     *
     * @return list<string>
     */
    public static function allowedKeysFor(?User $user): array
    {
        $query = static::active();

        if (! $user) {
            $query->where('guest_reportable', true);
        }

        return $query->pluck('key')->all();
    }

    /**
     * Az App\Services\FaqContentService által cache-elt, minden locale-t
     * tartalmazó alak.
     *
     * @return array{key: string, title: array<string, string>, guest_reportable: bool, items: list<array<string, mixed>>}
     */
    public function toContentArray(): array
    {
        return [
            'key' => $this->key,
            'title' => $this->title,
            'guest_reportable' => $this->guest_reportable,
            'items' => $this->items->map(fn (FaqItem $item) => $item->toContentArray())->values()->all(),
        ];
    }
}
