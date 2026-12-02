<?php

namespace App\Http\Controllers;

use App\Services\FaqContentService;
use Illuminate\Contracts\View\View;

/**
 * Publikus GYIK oldal - mindenki látja, bejelentkezés nem szükséges (segítő/
 * tájékoztató tartalom). Ugyanazt a publikált tartalmat használja, mint a
 * hibabejelentő (App\Http\Controllers\SupportReportController) "próbáld ezt
 * előbb" listája - lásd App\Services\FaqContentService.
 */
class FaqController extends Controller
{
    public function index(FaqContentService $faqContentService): View
    {
        $categories = $faqContentService->getLocalized();

        // Az App\Services\FaqContentService "list" alakú kimenetét a meglévő
        // resources/views/partials/accordion-table.blade.php által elvárt,
        // kategória-kulcsonkénti (["title" => ..., "items" => [...]]) tömbbé
        // alakítjuk - ez a partial már készen várta ezt a formát (lásd ott
        // a #faq-data id-t is), csak eddig sehol nem volt hozzá tartalom.
        $data = collect($categories)->mapWithKeys(fn (array $category) => [
            $category['key'] => [
                'title' => $category['title'],
                'items' => $category['items'],
            ],
        ])->all();

        return view('faq.index', ['data' => $data]);
    }
}
