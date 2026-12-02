<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\AdminDocs;
use App\Support\AdminNav;
use App\Support\DocHeadings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminDocControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A data provider a konfig betöltése ELŐTT fut (nincs még app), ezért
     * közvetlenül a fájlt olvassa.
     *
     * @return array<string, array{0: string}>
     */
    public static function pages(): array
    {
        $slugs = array_keys((require __DIR__.'/../../../config/admin-docs.php')['pages']);

        return array_combine($slugs, array_map(fn (string $slug): array => [$slug], $slugs));
    }

    public function test_the_docs_are_superadmin_only(): void
    {
        foreach (['regular' => User::factory()->create(), 'useradmin' => User::factory()->useradmin()->create(), 'billing' => User::factory()->billingAdmin()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.docs.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.docs.deploy-local'))->assertForbidden();
        }

        auth()->logout();
        $this->get(route('admin.docs.index'))->assertRedirect(route('login'));
    }

    public function test_the_overview_lists_every_section_and_page(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())->get(route('admin.docs.index'))->assertOk();

        foreach (config('admin-docs.sections') as $section) {
            $response->assertSee(__('admin-docs.sections.'.$section));
        }

        foreach (config('admin-docs.pages') as $slug => $page) {
            // Az al-oldalak a szülő oldalán szerepelnek csempeként, nem az áttekintőn
            // (az oldalsáv-menü minden oldalt tartalmaz, ezért a csempék leírását nézzük)
            isset($page['parent'])
                ? $response->assertDontSee(__('admin-docs.pages.'.$slug.'.summary'))
                : $response->assertSee(__('admin-docs.pages.'.$slug.'.summary'));
        }
    }

    #[DataProvider('pages')]
    public function test_every_page_renders_with_its_title_menu_and_anchored_submenu(string $slug): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())->get(route('admin.docs.'.$slug))->assertOk();

        $response->assertSee(__('admin-docs.pages.'.$slug.'.title'));
        $response->assertSee(__('admin-docs.pages.'.$slug.'.summary'));
        // A bal oldali menü minden oldalt tartalmaz, az aktuális aktív
        $this->assertMatchesRegularExpression('/doc-nav-link[^"]* active/', $response->getContent());
        $response->assertSee(route('admin.docs.deploy-local'), false);

        // Minden fejléc kap horgonyt, és az almenü (tartalomjegyzék) rájuk mutat
        $rendered = DocHeadings::process(view('admin.docs.pages.'.$slug)->render());

        foreach ($rendered['toc'] as $entry) {
            $response->assertSee('href="#'.$entry['id'].'"', false);
            $response->assertSee('id="'.$entry['id'].'"', false);
        }
    }

    #[DataProvider('pages')]
    public function test_every_page_has_titles_in_both_languages_and_a_view(string $slug): void
    {
        $this->assertTrue(View::exists('admin.docs.pages.'.$slug), "Hiányzó view: admin.docs.pages.{$slug}");

        foreach (['hu', 'en'] as $locale) {
            $this->assertNotSame('admin-docs.pages.'.$slug.'.title', __('admin-docs.pages.'.$slug.'.title', [], $locale));
            $this->assertNotSame('admin-docs.pages.'.$slug.'.summary', __('admin-docs.pages.'.$slug.'.summary', [], $locale));
        }

        $this->assertContains(config('admin-docs.pages.'.$slug.'.section'), config('admin-docs.sections'));
    }

    public function test_links_between_pages_point_to_existing_pages_and_anchors(): void
    {
        $ids = [];

        foreach (array_keys(config('admin-docs.pages')) as $slug) {
            $ids[$slug] = array_column(DocHeadings::process(view('admin.docs.pages.'.$slug)->render())['toc'], 'id');
        }

        $broken = [];

        foreach (array_keys($ids) as $slug) {
            $html = view('admin.docs.pages.'.$slug)->render();
            preg_match_all('~href="'.preg_quote(url('/admin/docs'), '~').'/([a-z0-9-]+)(?:#([^"]+))?"~', $html, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                if (! isset($ids[$match[1]])) {
                    $broken[] = "{$slug} -> {$match[1]} (nincs ilyen oldal)";
                } elseif (isset($match[2]) && ! in_array($match[2], $ids[$match[1]], true)) {
                    $broken[] = "{$slug} -> {$match[1]}#{$match[2]} (nincs ilyen horgony)";
                }
            }
        }

        $this->assertSame([], $broken);
    }

    /**
     * A többször szereplő leírások közös partialokból jönnek: ugyanaz a
     * jellemző mondat minden felsorolt oldalon megjelenik.
     *
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function sharedPartials(): array
    {
        return [
            'AWS-kulcs ellenőrzése' => ['InvalidAccessKeyId', ['deploy-production', 'payment', 'invoicing']],
            'Stripe Customer Portal' => ['Customer portal', ['payment', 'deploy-production']],
            'publikus S3-diszkek ACL-je' => ['Bucket owner enforced', ['assets', 'aws-s3-setup', 'deploy-production']],
            'mkcert' => ['mkcert -install', ['deploy-local', 'fcm-social-login']],
            'queue-ok kiosztása' => ['restartPolicy', ['queue', 'deploy-production']],
            'admin jogosultságok' => ['EnsureUserHasAdminPermission', ['deploy-production', 'invoicing']],
            'OPcache éles alapértékek' => ['validate_timestamps=0', ['opcache', 'deploy-production']],
            'régió-fogalmak' => ['UserRegion.region_code', ['databases', 'expansion-region']],
            'AWS környezetek' => ['Az AWS infra felállítása környezetenként', ['aws', 'deploy']],
            'Anthropic-kulcsok' => ['GENUINEN KÜLÖN', ['ai-integrations', 'deploy-production']],
            'jogi figyelmeztetés' => ['Ez nem jogi vagy könyvelési tanácsadás', ['login-privacy-checklist', 'refund-aszf-checklist', 'refund-prelaunch-legal-checklist']],
        ];
    }

    /**
     * @param  list<string>  $pages
     */
    #[DataProvider('sharedPartials')]
    public function test_shared_descriptions_appear_on_every_page_that_includes_them(string $phrase, array $pages): void
    {
        foreach ($pages as $page) {
            $this->assertStringContainsString($phrase, view('admin.docs.pages.'.$page)->render(), "A(z) {$page} oldalon hiányzik a közös rész: {$phrase}");
        }
    }

    public function test_a_parent_page_shows_its_sub_pages_as_tiles_and_the_menu_nests_them(): void
    {
        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->get(route('admin.docs.deploy'))->assertOk();

        foreach (['deploy-local', 'deploy-development', 'deploy-production'] as $child) {
            $response->assertSee(route('admin.docs.'.$child), false);
            $response->assertSee(__('admin-docs.pages.'.$child.'.summary'));
        }

        $response->assertSee('doc-nav-child', false);

        $this->actingAs($admin)->get(route('admin.group.show', 'docs'))
            ->assertOk()
            ->assertSee(__('admin-docs.pages.deploy.summary'))
            ->assertDontSee(__('admin-docs.pages.deploy-local.summary'));
    }

    public function test_the_request_io_summary_links_to_every_route_detail_and_each_operation_is_explained(): void
    {
        $html = view('admin.docs.pages.request-io')->render();

        preg_match_all('/href="#(r-[^"]+)"/', $html, $links);
        preg_match_all('/<h4 id="(r-[^"]+)"/', $html, $details);

        $this->assertNotEmpty($links[1]);
        $this->assertSame([], array_diff($links[1], $details[1]), 'Az összesítő olyan útvonalra mutat, aminek nincs részletes szakasza');
        $this->assertSame([], array_diff($details[1], $links[1]), 'Van útvonal, ami nincs az összesítő táblázatban');

        preg_match_all('/<li><strong>(?:MySQL|PostgreSQL|Redis|DynamoDB)<\/strong>/', $html, $operations);
        $this->assertSame(count($operations[0]), substr_count($html, 'doc-op-note'), 'Minden adatbázis-/Redis-művelet mellett legyen magyarázat');
    }

    public function test_every_hub_page_lists_its_sub_pages_as_tiles(): void
    {
        $admin = User::factory()->admin()->create();
        $children = [];

        foreach (config('admin-docs.pages') as $slug => $page) {
            if (isset($page['parent'])) {
                $children[$page['parent']][] = $slug;
            }
        }

        $this->assertEqualsCanonicalizing(['deploy', 'database', 'aws', 'payments'], array_keys($children));

        foreach ($children as $parent => $slugs) {
            $this->assertArrayNotHasKey('parent', config('admin-docs.pages.'.$parent), 'Csak egy szint van');
            $response = $this->actingAs($admin)->get(route('admin.docs.'.$parent))->assertOk();

            foreach ($slugs as $child) {
                $response->assertSee(__('admin-docs.pages.'.$child.'.summary'));
            }
        }
    }

    public function test_the_admin_navigation_lists_the_docs_only_for_superadmins(): void
    {
        $this->assertArrayHasKey('docs', AdminNav::visibleGroups(User::factory()->admin()->create()));
        $this->assertArrayNotHasKey('docs', AdminNav::visibleGroups(User::factory()->billingAdmin()->create()));
        $featurePages = collect(config('admin-docs.pages'))->filter(fn (array $page) => ($page['nav_group'] ?? null) === 'features')->count();
        $superadmin = User::factory()->admin()->create();

        $this->assertSame(
            count(config('admin-docs.pages')) - $featurePages + 1,
            count(AdminNav::visibleItems($superadmin, 'docs'))
        );
        // Az admin funkciók leírásai ('nav_group' => 'features') szándékosan
        // nem kapnak saját menücsoportot - lásd config/admin-nav.php 'docs'
        // csoportjának kommentjét.
        $this->assertArrayNotHasKey('docs_features', AdminNav::visibleGroups($superadmin));
    }

    public function test_every_admin_page_except_the_docs_has_a_detailed_description(): void
    {
        $adminRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('GET', $route->methods(), true))
            ->map(fn ($route) => $route->getName())
            ->filter(fn (?string $name) => $name !== null
                && (str_starts_with($name, 'admin.') || str_starts_with($name, 'legal-compliance.admin::'))
                && ! str_starts_with($name, 'admin.docs.'))
            ->values();

        $this->assertNotEmpty($adminRoutes);

        $withoutGuide = $adminRoutes->filter(fn (string $name) => AdminDocs::pageForRoute($name) === null)->all();

        $this->assertSame([], $withoutGuide, 'Ezekhez az admin route-okhoz nincs leírás-oldal (config/admin-docs.php, nav_group = features).');
    }

    public function test_every_feature_page_points_to_an_existing_admin_route_and_matches_routes(): void
    {
        foreach (config('admin-docs.pages') as $slug => $page) {
            if (($page['nav_group'] ?? null) !== 'features') {
                continue;
            }

            $this->assertTrue(Route::has($page['admin_route']), "[{$slug}] admin_route nem létezik: {$page['admin_route']}");
            $this->assertSame($slug, AdminDocs::pageForRoute($page['admin_route']), "[{$slug}] admin_route nem ehhez az oldalhoz képezhető le.");
        }
    }

    public function test_every_feature_page_has_the_three_description_sections(): void
    {
        foreach (config('admin-docs.pages') as $slug => $page) {
            if (($page['nav_group'] ?? null) !== 'features') {
                continue;
            }

            $html = view('admin.docs.pages.'.$slug)->render();

            foreach (['Üzleti leírás', 'Programozói leírás', 'Vigyázat és előfeltételek'] as $heading) {
                $this->assertStringContainsString('<h2>'.$heading.'</h2>', $html, "[{$slug}] hiányzik a(z) \"{$heading}\" szakasz.");
            }

            $this->assertStringContainsString('doc-callout-warning', $html, "[{$slug}] hiányzik a figyelmeztetés-doboz.");
        }
    }
}
