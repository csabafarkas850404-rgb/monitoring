<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnsureProfileIsCompleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_without_a_profile_can_open_admin_pages(): void
    {
        $admin = User::factory()->admin()->withoutProfile()->create();

        $this->actingAs($admin)->get(route('admin.guides.first-steps'))->assertOk();
    }

    public function test_an_admin_without_a_profile_is_still_redirected_on_user_pages(): void
    {
        $admin = User::factory()->admin()->withoutProfile()->create();

        $this->actingAs($admin)->get('/home')
            ->assertRedirect(route('onboarding.details'))
            ->assertSessionHas('info', __('profile.complete_profile_first_admin'));
    }

    public function test_a_regular_user_without_a_profile_is_redirected_from_admin_pages(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->actingAs($user)->get(route('admin.guides.first-steps'))
            ->assertRedirect(route('onboarding.details'))
            ->assertSessionHas('info', __('profile.complete_profile_first'));
    }

    /**
     * Egy frissen regisztrált, még aktiválatlan usernek még nincs profilja -
     * az EnsureEmailIsVerified által nyitva hagyott "menekülő utaknak"
     * (elírt e-mail-cím javítása, aktiválás jelszó-visszaállítással,
     * hibajegy) itt sem szabad az onboardingra irányítaniuk.
     *
     * @return array<string, array{0: string}>
     */
    public static function escapeRoutesForUsersWithoutProfile(): array
    {
        return [
            'account settings' => ['/account'],
            'support report' => ['/support/report'],
            'own support tickets' => ['/support/my-tickets'],
            'password reset request' => ['/password/reset'],
            'password confirmation' => ['/password/confirm'],
        ];
    }

    #[DataProvider('escapeRoutesForUsersWithoutProfile')]
    public function test_an_unverified_user_without_a_profile_can_open_escape_routes(string $uri): void
    {
        $user = User::factory()->unverified()->withoutProfile()->create();

        $this->actingAs($user)->get($uri)->assertOk();
    }

    public function test_an_unverified_user_without_a_profile_is_still_sent_to_email_verification_on_other_pages(): void
    {
        $user = User::factory()->unverified()->withoutProfile()->create();

        $this->actingAs($user)->get('/home')->assertRedirect(route('verification.notice'));
    }

    public function test_a_verified_user_without_a_profile_is_still_sent_to_the_profile_page_on_other_pages(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->actingAs($user)->get('/discover')->assertRedirect(route('onboarding.details'));
    }

    /**
     * A chat JSON-végpontjain és a helyzet-heartbeaten nincs profil-kapu: a
     * profilt már az oldal betöltése kikényszerítette (a /chat oldal maga
     * továbbra is átirányít).
     */
    public function test_a_user_without_a_profile_reaches_the_chat_json_endpoints_but_not_the_chat_page(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->actingAs($user)->getJson('/chat/overview')->assertOk()->assertJsonPath('matches', []);
        $this->actingAs($user)->get('/chat')->assertRedirect(route('onboarding.details'));
    }

    /**
     * A teljes folyamat: jelszó-megerősítés (a POST /password/confirm
     * route-nak a Laravel nem ad nevet), majd az e-mail-cím módosítása.
     */
    public function test_an_unverified_user_without_a_profile_can_correct_a_mistyped_email_address(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->withoutProfile()->create(['password' => Hash::make('secret-password')]);

        $this->actingAs($user)->post('/password/confirm', ['password' => 'secret-password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->patch(route('account.email.update'), [
            'email' => 'corrected@example.com',
            'email_confirmation' => 'corrected@example.com',
            'current_password' => 'secret-password',
        ])->assertRedirect(route('account.edit'));

        $this->assertSame('corrected@example.com', $user->fresh()->pending_email);
    }

    /**
     * A "nincs profil" eredményt a Profile::cachedByUserId() cache-eli - a
     * profil létrejötte után a következő kérésnek már látnia kell.
     */
    public function test_a_user_is_let_through_once_the_profile_is_created_after_a_redirect(): void
    {
        $user = User::factory()->withoutProfile()->create();
        $this->actingAs($user)->get('/home')->assertRedirect(route('onboarding.details'));

        Profile::factory()->for($user)->create();

        $this->actingAs($user)->get('/home')->assertOk();
    }

    /**
     * A middleware és a navbar avatarja is a profilt kéri - egy oldalbetöltés
     * a meleg cache-ből egyszer olvassa (Profile::cachedMany() memo).
     */
    public function test_a_page_load_reads_the_cached_profile_once(): void
    {
        $user = User::factory()->create();
        Profile::cachedByUserId($user->id);
        $this->app->forgetScopedInstances();
        $profileReads = 0;
        Event::listen(CacheHit::class, function (CacheHit $event) use ($user, &$profileReads): void {
            if ($event->key === Profile::cacheKey($user->id)) {
                $profileReads++;
            }
        });

        $this->actingAs($user)->get('/home')->assertOk();

        $this->assertSame(1, $profileReads);
    }
}
