<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use App\Models\StatusPage;
use App\Services\StatusPageData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * A publikus (vagy jelszóval védett) státuszoldal. Bárki látja, aki ismeri a
 * címet; a nem publikus oldalt csak a tulajdonos (előnézetként), a jelszavasat
 * a helyes jelszó megadása után a session őrzi. Ismeretlen, vagy nem publikus
 * oldalra mindenki másnak 404 jön, hogy a létezése se derüljön ki.
 */
class PublicStatusPageController extends Controller
{
    public function show(Request $request, string $slug, StatusPageData $data): View
    {
        $page = $this->visiblePage($request, $slug);

        if ($page->isPasswordProtected() && ! $this->isUnlocked($request, $page)) {
            return view('monitoring.public.unlock', ['page' => $page]);
        }

        // Az időpontok a státuszoldal tulajdonosának időzónájában jelennek meg (a profil cache-ből jön).
        $ownerTimezone = Profile::cachedByUserId($page->user_id)?->timezone;

        return view('monitoring.public.status', ['page' => $page, 'status' => $data->for($page), 'ownerTimezone' => $ownerTimezone]);
    }

    public function unlock(Request $request, string $slug): RedirectResponse
    {
        $page = $this->visiblePage($request, $slug);

        $request->validate(['password' => ['required', 'string', 'max:100']]);

        if (! $page->isPasswordProtected() || ! Hash::check((string) $request->input('password'), (string) $page->password_hash)) {
            throw ValidationException::withMessages(['password' => __('monitoring.status_page.wrong_password')]);
        }

        $request->session()->put($this->sessionKey($page), $this->fingerprint($page));

        return redirect()->route('status-page.show', $page->slug);
    }

    private function visiblePage(Request $request, string $slug): StatusPage
    {
        $page = StatusPage::query()->where('slug', $slug)->first();

        abort_if($page === null, 404);
        abort_unless($page->is_public || $request->user()?->id === $page->user_id, 404);

        return $page;
    }

    private function isUnlocked(Request $request, StatusPage $page): bool
    {
        return $request->user()?->id === $page->user_id
            || $request->session()->get($this->sessionKey($page)) === $this->fingerprint($page);
    }

    private function sessionKey(StatusPage $page): string
    {
        return "status_page_unlocked.{$page->id}";
    }

    /**
     * A jelszó ujjlenyomata: a jelszó megváltoztatása érvényteleníti a korábbi feloldásokat.
     */
    private function fingerprint(StatusPage $page): string
    {
        return sha1((string) $page->password_hash);
    }
}
