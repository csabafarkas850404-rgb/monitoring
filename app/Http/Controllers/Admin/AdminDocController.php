<?php

namespace App\Http\Controllers\Admin;

use App\Support\DocHeadings;
use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;

/**
 * Az admin "Dokumentáció" oldalai (/admin/docs) - a docs/ mappa dokumentumai
 * statikus Blade oldalakként (resources/views/admin/docs/pages/{slug}.blade.php),
 * a többször szereplő leírások közös partialokkal (resources/views/admin/docs/
 * partials/). Az oldalak jegyzéke és csoportosítása: config/admin-docs.php; a
 * route-ok (routes/web.php admin.docs.*) a 'page' paramétert route-default-ként
 * adják át, így az admin menü (config/admin-nav.php) paraméter nélküli
 * route-nevekkel hivatkozhat rájuk.
 *
 * Csak Superadmin éri el ('admin' middleware, mint az Útmutatók) - a
 * dokumentumok infrastruktúra-részleteket, titkok helyét és jogi
 * megfontolásokat is tartalmaznak.
 */
class AdminDocController extends Controller
{
    public function index(): View
    {
        return view('admin.docs.index', ['sections' => $this->sections()]);
    }

    public function show(string $page): View
    {
        abort_unless(array_key_exists($page, config('admin-docs.pages')), 404);

        $processed = DocHeadings::process(view('admin.docs.pages.'.$page)->render());

        $order = array_keys(config('admin-docs.pages'));
        $position = array_search($page, $order, true);

        return view('admin.docs.show', [
            'slug' => $page,
            'sections' => $this->sections(),
            'children' => $this->children(),
            'content' => $processed['html'],
            'toc' => $processed['toc'],
            'previous' => $order[$position - 1] ?? null,
            'next' => $order[$position + 1] ?? null,
        ]);
    }

    /**
     * A menü és az áttekintő oldal csoportjai: szekció-kulcs => a szekció
     * FELSŐ SZINTŰ oldalainak slugjai (a config sorrendjében) - az al-oldalak
     * ('parent') a szülőjük alatt szerepelnek, lásd children().
     *
     * @return array<string, list<string>>
     */
    private function sections(): array
    {
        $sections = array_fill_keys(config('admin-docs.sections'), []);

        foreach (config('admin-docs.pages') as $slug => $page) {
            if (! isset($page['parent'])) {
                $sections[$page['section']][] = $slug;
            }
        }

        return $sections;
    }

    /**
     * Szülő oldal slugja => az al-oldalak slugjai (a config sorrendjében).
     *
     * @return array<string, list<string>>
     */
    private function children(): array
    {
        $children = [];

        foreach (config('admin-docs.pages') as $slug => $page) {
            if (isset($page['parent'])) {
                $children[$page['parent']][] = $slug;
            }
        }

        return $children;
    }
}
