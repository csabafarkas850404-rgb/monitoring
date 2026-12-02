<?php

namespace Tests\Feature;

use App\Enums\ErrorStatus;
use App\Models\ErrorSubscription;
use App\Models\ReportedError;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A "saját feliratkozásaim" nézeteit (resources/views/error-reporter/
 * subscriptions/index és show) ez az app egyáltalán nem tesztelte
 * eddig - a régi, row/col nélküli layout (widthconsistency-audit) helyett
 * bevezetett új wrapper (container/row/col-md-10/card) egy alap
 * smoke-tesztet érdemel, hogy a restrukturálás ne törje el a renderelést.
 */
class ErrorReporterUserViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_subscriptions_index_shows_an_empty_state_instead_of_a_table_without_subscriptions(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/error-reporter/my-subscriptions');

        $response->assertOk();
        $response->assertSee(__('common.no_data_to_display'));
        $response->assertDontSee(trans('error-reporter.table_message'));
    }

    /**
     * Egy ténylegesen ismeretlen (a route_names fordítási térképben egyáltalán
     * nem szereplő) route névnél a nyers route nevét mutatjuk - ez a szándékos
     * végső fallback (lásd App\Support\ErrorReporting\RouteNameTranslator).
     * FONTOS: ez a teszt (a 'admin.users.index' route névvel) nem
     * fedezi le a valódi, korábban élő regressziót - lásd
     * test_user_subscriptions_index_translates_a_dotted_and_mapped_route_name()
     * lentebb, ami pont azt az esetet teszteli, amikor a route név PONTOKKAL
     * tagolt ÉS van hozzá definiált fordítás.
     */
    public function test_user_subscriptions_index_falls_back_to_the_raw_route_name_when_untranslated(): void
    {
        $user = User::factory()->create();
        $error = ReportedError::create([
            'signature' => 'sig-1',
            'source' => 'web',
            'route_name' => 'admin.users.index',
            'trace_id' => 'trace-1',
            'exception_class' => 'RuntimeException',
            'message' => 'x',
            'file' => 'x.php',
            'line' => 1,
            'status' => ErrorStatus::Open,
        ]);
        ErrorSubscription::create([
            'reported_error_id' => $error->id,
            'user_id' => $user->id,
            'email' => $user->email,
            'locale' => 'hu',
        ]);

        $response = $this->actingAs($user)->get('/error-reporter/my-subscriptions');

        $response->assertOk();
        $response->assertSee('admin.users.index');
        $response->assertDontSee('error-reporter.route_names', false);
    }

    public function test_user_subscription_show_falls_back_to_the_raw_route_name_when_untranslated(): void
    {
        $user = User::factory()->create();
        $error = ReportedError::create([
            'signature' => 'sig-1',
            'source' => 'web',
            'route_name' => 'admin.users.index',
            'trace_id' => 'trace-1',
            'exception_class' => 'RuntimeException',
            'message' => 'x',
            'file' => 'x.php',
            'line' => 1,
            'status' => ErrorStatus::Open,
        ]);
        $subscription = ErrorSubscription::create([
            'reported_error_id' => $error->id,
            'user_id' => $user->id,
            'email' => $user->email,
            'locale' => 'hu',
        ]);

        $response = $this->actingAs($user)->get('/error-reporter/my-subscriptions/'.$subscription->id);

        $response->assertOk();
        $response->assertSee('admin.users.index');
        $response->assertDontSee('error-reporter.route_names', false);
    }

    /**
     * Regressziós teszt: a route_names fordítási térkép kikeresése korábban
     * (error-page/user/index/user/show.blade.php mindegyikében) a Laravel dot-
     * notation trans()/Lang::has() feloldásán keresztül történt, ami egy PONTOKKAL
     * tagolt route nevet (pl. 'profile.edit') BEÁGYAZOTT tömbként próbált
     * feloldani (route_names['profile']['edit']), miközben a messages.php-ban ez
     * egy LAPOS tömbkulcs (route_names['profile.edit']) - a találat ezért SOSEM
     * sikerült, holott a fordítás létezett, és a végfelhasználó a nyers,
     * fordítatlan 'profile.edit' route nevet látta volna a listában. Lásd
     * App\Support\ErrorReporting\RouteNameTranslator.
     */
    public function test_user_subscriptions_index_translates_a_dotted_and_mapped_route_name(): void
    {
        $user = User::factory()->create();
        $error = ReportedError::create([
            'signature' => 'sig-2',
            'source' => 'web',
            'route_name' => 'profile.edit',
            'trace_id' => 'trace-2',
            'exception_class' => 'RuntimeException',
            'message' => 'x',
            'file' => 'x.php',
            'line' => 1,
            'status' => ErrorStatus::Open,
        ]);
        ErrorSubscription::create([
            'reported_error_id' => $error->id,
            'user_id' => $user->id,
            'email' => $user->email,
            'locale' => 'hu',
        ]);

        $response = $this->actingAs($user)->get('/error-reporter/my-subscriptions');

        $response->assertOk();
        // Nincs app_locale cookie / Accept-Language fejléc a kérésen, ezért a
        // language-selector csomag a saját config('language-selector.default_locale')
        // ('hu') értékére esik vissza - lásd lang/hu/route_names.php.
        $response->assertSee('a profil szerkesztése oldalon');
        $response->assertDontSee('profile.edit');
    }

    public function test_user_subscription_show_translates_a_dotted_and_mapped_route_name(): void
    {
        $user = User::factory()->create();
        $error = ReportedError::create([
            'signature' => 'sig-3',
            'source' => 'web',
            'route_name' => 'profile.edit',
            'trace_id' => 'trace-3',
            'exception_class' => 'RuntimeException',
            'message' => 'x',
            'file' => 'x.php',
            'line' => 1,
            'status' => ErrorStatus::Open,
        ]);
        $subscription = ErrorSubscription::create([
            'reported_error_id' => $error->id,
            'user_id' => $user->id,
            'email' => $user->email,
            'locale' => 'hu',
        ]);

        $response = $this->actingAs($user)->get('/error-reporter/my-subscriptions/'.$subscription->id);

        $response->assertOk();
        $response->assertSee('a profil szerkesztése oldalon');
        $response->assertDontSee('profile.edit');
    }

    /**
     * Ugyanaz a regresszió, mint fentebb, de az error-page.blade.php-n (azon
     * a nézeten, amit a App\Http\Middleware\InterceptInternalErrors
     * ténylegesen megjelenít egy bejelentkezett user 500-as hibájánál) keresztül -
     * ez az a konkrét oldal, amit a felhasználó a /compliance/region-check
     * hiba kapcsán fordítás nélkül látott.
     */
    public function test_error_page_translates_a_dotted_and_mapped_route_name(): void
    {
        // A route neve itt csak azért 'profile.edit' (a valódi profil-
        // szerkesztő oldal nevének újrahasznosításával), mert az már eleve
        // szerepel a route_names fordítási térképben - a lényeg maga a
        // PONTOKKAL tagolt route név, nem a route tényleges célja.
        Route::get('/__test/throws-with-profile-edit-route-name', function () {
            throw new \RuntimeException('boom');
        })->middleware('web')->name('profile.edit');

        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/__test/throws-with-profile-edit-route-name');

        $response->assertStatus(500);
        $response->assertViewIs('error-reporter.error-page');
        $response->assertSee('a profil szerkesztése oldalon');
        $response->assertDontSee('>profile.edit<', false);
    }
}
