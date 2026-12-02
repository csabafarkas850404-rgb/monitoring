<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\StoreFaqCategoryRequest;
use App\Http\Requests\StoreFaqItemRequest;
use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Services\LegalDocumentSanitizer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

/**
 * GYIK-tartalom (App\Models\FaqCategory / App\Models\FaqItem) admin CRUD-ja.
 * A mentés azonnal élesedik: a modellek törlik az App\Services\
 * FaqContentService cache-ét.
 *
 * Admin-jogosultsághoz kötve (lásd App\Http\Middleware\EnsureUserIsAdmin).
 */
class AdminFaqController extends Controller
{
    public function index(): View
    {
        $categories = FaqCategory::with('items')->orderBy('sort_order')->get();

        return view('admin.faq.index', compact('categories'));
    }

    public function createCategory(): View
    {
        return view('admin.faq.category-form', ['category' => new FaqCategory]);
    }

    public function storeCategory(StoreFaqCategoryRequest $request): RedirectResponse
    {
        FaqCategory::create($request->validated());

        return redirect()->route('admin.faq.index')->with('success', __('support.admin.faq.category_saved'));
    }

    public function editCategory(FaqCategory $faqCategory): View
    {
        return view('admin.faq.category-form', ['category' => $faqCategory]);
    }

    public function updateCategory(StoreFaqCategoryRequest $request, FaqCategory $faqCategory): RedirectResponse
    {
        $faqCategory->update($request->validated());

        return redirect()->route('admin.faq.index')->with('success', __('support.admin.faq.category_saved'));
    }

    public function destroyCategory(FaqCategory $faqCategory): RedirectResponse
    {
        $faqCategory->delete();

        return redirect()->route('admin.faq.index')->with('success', __('support.admin.faq.category_deleted'));
    }

    public function createItem(FaqCategory $faqCategory): View
    {
        return view('admin.faq.item-form', ['category' => $faqCategory, 'item' => new FaqItem]);
    }

    public function storeItem(StoreFaqItemRequest $request, LegalDocumentSanitizer $sanitizer): RedirectResponse
    {
        $validated = $this->sanitizeAnswer($request->validated(), $sanitizer);

        FaqItem::create($validated);

        return redirect()->route('admin.faq.index')->with('success', __('support.admin.faq.item_saved'));
    }

    public function editItem(FaqItem $faqItem): View
    {
        return view('admin.faq.item-form', ['category' => $faqItem->category, 'item' => $faqItem]);
    }

    public function updateItem(StoreFaqItemRequest $request, FaqItem $faqItem, LegalDocumentSanitizer $sanitizer): RedirectResponse
    {
        $validated = $this->sanitizeAnswer($request->validated(), $sanitizer);

        $faqItem->update($validated);

        return redirect()->route('admin.faq.index')->with('success', __('support.admin.faq.item_saved'));
    }

    public function destroyItem(FaqItem $faqItem): RedirectResponse
    {
        $faqItem->delete();

        return redirect()->route('admin.faq.index')->with('success', __('support.admin.faq.item_deleted'));
    }

    /**
     * A Trix WYSIWYG szerkesztőből érkező answer.* HTML-t tisztítja
     * locale-onként, mielőtt elmentődne - lásd LegalDocumentSanitizer
     * docblockja, miért kihagyhatatlan ez a lépés (a válasz raw kimenettel
     * kerül a publikus oldalra, lásd resources/views/faq/index.blade.php).
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function sanitizeAnswer(array $validated, LegalDocumentSanitizer $sanitizer): array
    {
        foreach ($validated['answer'] as $locale => $html) {
            $validated['answer'][$locale] = $html !== null ? $sanitizer->sanitize($html) : null;
        }

        return $validated;
    }
}
