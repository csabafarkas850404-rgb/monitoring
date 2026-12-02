<?php

namespace App\Services;

use App\Models\FaqCategory;
use App\Support\CrossRegionCache;
use App\Support\Localization;
use Illuminate\Support\Facades\Cache;

/**
 * A GYIK-tartalom kiszolgálása - App\Http\Controllers\FaqController (GYIK
 * oldal) és App\Http\Controllers\SupportReportController (hibabejelentő
 * "próbáld ezt előbb" listája) is ezt használja, hogy a két felület sose
 * menjen szét egymástól.
 *
 * A forrás az adatbázis (faq_categories, faq_items), az aktív sorok, az
 * app cache-ben tartva (lásd config('support.faq')). A cache a
 * FaqCategory/FaqItem minden mentésekor és törlésekor ürül (lásd ott a
 * booted() hookot), ezért a szerkesztés azonnal élesedik.
 */
class FaqContentService
{
    /**
     * A cache törlése - a FaqCategory/FaqItem modell-eseményei hívják.
     */
    public static function flush(): void
    {
        CrossRegionCache::forget(config('support.faq.cache_key'));
    }

    /**
     * @return array{categories: list<array<string, mixed>>}
     */
    public function getContent(): array
    {
        return Cache::remember(
            config('support.faq.cache_key'),
            config('support.faq.cache_ttl'),
            fn () => $this->fetchFromDatabase(),
        );
    }

    /**
     * A getContent() nyers, minden locale-t tartalmazó adatát alakítja a
     * jelenlegi (vagy megadott) locale-nak megfelelő sima szövegekké - ezt
     * fogyasztja a GYIK oldal (App\Http\Controllers\FaqController) és a
     * hibabejelentő "próbáld ezt előbb" listája (App\Http\Controllers\
     * SupportReportController).
     *
     * @return list<array{key: string, title: ?string, guest_reportable: bool, items: list<array{question: ?string, answer: ?string}>}>
     */
    public function getLocalized(?string $locale = null): array
    {
        return array_map(
            fn (array $category) => [
                'key' => $category['key'],
                'title' => Localization::pick($category['title'], $locale),
                'guest_reportable' => $category['guest_reportable'],
                'items' => array_map(
                    fn (array $item) => [
                        'question' => Localization::pick($item['question'], $locale),
                        'answer' => Localization::pick($item['answer'], $locale),
                    ],
                    $category['items'],
                ),
            ],
            $this->getContent()['categories'],
        );
    }

    /**
     * @return array{categories: list<array<string, mixed>>}
     */
    private function fetchFromDatabase(): array
    {
        $categories = FaqCategory::active()
            ->orderBy('sort_order')
            ->with(['items' => fn ($query) => $query->active()->orderBy('sort_order')])
            ->get();

        return [
            'categories' => $categories->map(fn (FaqCategory $category) => $category->toContentArray())->values()->all(),
        ];
    }
}
