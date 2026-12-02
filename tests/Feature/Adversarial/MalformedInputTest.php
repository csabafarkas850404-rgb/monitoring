<?php

namespace Tests\Feature\Adversarial;

use App\Http\Middleware\LightThrottle;
use App\Http\Middleware\ThrottleByEmail;
use App\Models\DynamoMessage;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\DynamoUserNotification;
use App\Models\User;
use App\Models\UserLocation;
use App\Services\MatchesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\SeedsLegalCompliance;
use Tests\TestCase;

/**
 * Hibás és szélsőséges bemenetek: minden végpont minden mezőjébe sorra
 * bekerül egy-egy váratlan érték (tömb szöveg helyett, negatív és tört szám,
 * túl hosszú szöveg, vezérlőkarakter, emoji, SQL/XSS minta). A válasz lehet
 * siker, validációs hiba vagy elutasítás, de szerverhiba (5xx) nem: az azt
 * jelenti, hogy a bemenet ellenőrzés nélkül jutott el egy típusos hívásig
 * vagy az adatbázisig.
 */
class MalformedInputTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase, SeedsLegalCompliance;

    private User $user;

    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake();
        Notification::fake();
        Artisan::call('locations:create-table');
        $this->withoutMiddleware([LightThrottle::class, ThrottleByEmail::class, ThrottleRequests::class, ThrottleRequestsWithRedis::class]);
        $this->seedLegalCompliance();

        $this->user = User::factory()->create(['email' => 'tesztelo@example.com']);
        $this->partner = User::factory()->create();
        app(MatchesService::class)->createMatch($this->user->id, $this->partner->id);
    }

    protected function tearDown(): void
    {
        UserLocation::query()->delete();
        DynamoMessage::all()->each(fn (DynamoMessage $message) => $message->delete());
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        DynamoUserLike::all()->each(fn (DynamoUserLike $like) => $like->delete());
        DynamoUserNotification::all()->each(fn (DynamoUserNotification $notification) => $notification->delete());

        foreach (User::withTrashed()->pluck('id') as $userId) {
            Redis::del("chat:unread_count:{$userId}", "notifications:unread_count:{$userId}");
        }

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private static function hostileValues(): array
    {
        return [
            'null' => null,
            'üres szöveg' => '',
            'csak szóköz' => "  \t ",
            'üres tömb' => [],
            'lista' => ['a', 'b'],
            'beágyazott tömb' => ['a' => ['b' => ['c' => 'd']]],
            'nulla' => 0,
            'negatív' => -1,
            'tört' => 1.5,
            'igaz' => true,
            'hamis' => false,
            'legnagyobb egész' => PHP_INT_MAX,
            'túl nagy szám szövegként' => '99999999999999999999999',
            'exponenciális' => '1e400',
            'nagyon hosszú' => str_repeat('A', 70000),
            'null bájt' => "a\0b",
            'emoji' => '😀👨‍👩‍👧‍👦🏳️‍🌈',
            'jobbról-balra jel' => "\u{202E}gnp.exe",
            'kombináló jelek' => 'Z'.str_repeat("\u{0351}\u{0301}", 200),
            'SQL' => "' OR '1'='1' -- ",
            'XSS' => '<script>alert(1)</script>"><img src=x onerror=alert(1)>',
            'sablon' => '{{7*7}}${7*7}@php',
            'útvonal' => '../../../../etc/passwd',
            'teljes szélességű' => 'ｔｅｓｔ＠ｅｘａｍｐｌｅ．ｃｏｍ',
            'dátumnak látszó' => '0000-00-00',
            'távoli dátum' => '9999-12-31',
        ];
    }

    /**
     * Minden mezőt sorra kicserél a baseline-ban, és összegyűjti az 5xx válaszokat.
     *
     * @param  array<string, mixed>  $baseline
     * @param  array<string, string>  $headers
     * @return list<string>
     */
    private function serverErrorsFor(string $method, string $uri, array $baseline, array $headers, bool $json): array
    {
        $failures = [];
        $uri = str_replace('{partner}', (string) $this->partner->id, $uri);

        foreach (array_keys($baseline) as $field) {
            foreach (self::hostileValues() as $label => $value) {
                $payload = [...$baseline, $field => $value];
                $response = $json
                    ? $this->json($method, $uri, $payload, $headers)
                    : $this->call($method, $uri, $payload);

                if ($response->status() >= 500) {
                    $failures[] = sprintf('%s %s [%s = %s] → %d: %s', $method, $uri, $field, $label, $response->status(), mb_substr((string) $response->exception?->getMessage(), 0, 160));
                }
            }
        }

        return $failures;
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3?: string}>
     */
    public static function apiEndpoints(): array
    {
        return [
            'login' => ['POST', '/api/v1/auth/login', ['email' => 'tesztelo@example.com', 'password' => 'password'], 'guest'],
            'register' => ['POST', '/api/v1/auth/register', ['email' => 'uj@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'country_code' => 'HU', 'terms' => 1, 'privacy_policy' => 1, 'marketing_consent' => 1], 'guest'],
            'refresh' => ['POST', '/api/v1/auth/refresh', ['refresh_token' => 'a.b.c'], 'guest'],
            'email resend' => ['POST', '/api/v1/auth/email/resend', ['email' => 'tesztelo@example.com'], 'guest'],
            'email verify' => ['POST', '/api/v1/auth/email/verify', ['id' => 1, 'hash' => str_repeat('a', 40), 'expires' => 1, 'signature' => 'x', 'password' => 'x', 'activation_token' => str_repeat('a', 64)], 'guest'],
            'password forgot' => ['POST', '/api/v1/auth/password/forgot', ['email' => 'tesztelo@example.com'], 'guest'],
            'password reset' => ['POST', '/api/v1/auth/password/reset', ['token' => 'x', 'email' => 'tesztelo@example.com', 'encrypted_email' => 'x', 'password' => 'Password123!', 'password_confirmation' => 'Password123!'], 'guest'],
            'phone verify' => ['POST', '/api/v1/auth/phone/verify', ['challenge_id' => str_repeat('a', 40), 'code' => '123456'], 'guest'],
            'phone complete' => ['POST', '/api/v1/auth/phone/complete', ['registration_token' => str_repeat('a', 64), 'name' => 'Elek', 'email' => 'uj@example.com', 'birthdate' => '1990-01-01', 'gender' => 'male', 'country_code' => 'HU', 'terms' => 1], 'guest'],
            'social complete' => ['POST', '/api/v1/auth/social/complete', ['registration_token' => str_repeat('a', 64), 'name' => 'Elek', 'email' => 'uj@example.com', 'birthdate' => '1990-01-01', 'gender' => 'male', 'country_code' => 'HU', 'terms' => 1], 'guest'],
            'link send' => ['POST', '/api/v1/auth/link/send', ['email' => 'tesztelo@example.com'], 'guest'],
            'link consume' => ['POST', '/api/v1/auth/link/consume', ['token' => str_repeat('a', 64), 'challenge_id' => str_repeat('a', 40)], 'guest'],
            'confirm' => ['POST', '/api/v1/auth/confirm', ['password' => 'password', 'code' => '123456']],
            'logout' => ['POST', '/api/v1/auth/logout', ['all_devices' => false, 'push_token' => 'x']],
            'locale' => ['PUT', '/api/v1/account/locale', ['locale' => 'hu']],
            'profile' => ['PATCH', '/api/v1/profile', ['name' => 'Elek', 'gender' => 'male', 'birthdate' => '1990-01-01']],
            'illustrated avatar' => ['POST', '/api/v1/profile/avatar/illustrated', ['key' => 'male-1']],
            'avatar upload' => ['POST', '/api/v1/profile/avatar', ['avatar' => 'x']],
            'onboarding' => ['POST', '/api/v1/onboarding/details', ['name' => 'Elek', 'birthdate' => '1990-01-01', 'gender' => 'male']],
            'location' => ['POST', '/api/v1/location', ['latitude' => 47.49, 'longitude' => 19.04, 'explicit' => true]],
            'manual location' => ['POST', '/api/v1/location/manual', ['city_id' => 1]],
            'discover filter' => ['PUT', '/api/v1/discover/filter', ['looking_for' => 'everyone', 'age_min' => 18, 'age_max' => 40, 'distance_max' => 10]],
            'report' => ['POST', '/api/v1/users/{partner}/report', ['reason' => 'spam', 'description' => 'x']],
            'chat send' => ['POST', '/api/v1/chat/{partner}/messages', ['body' => 'Szia!']],
            'legal region' => ['POST', '/api/v1/legal/region', ['location_type' => 'default']],
            'legal accept' => ['POST', '/api/v1/legal/accept', ['terms' => true, 'terms_version' => 1, 'marketing_consent' => true, 'marketing_consent_version' => 1]],
            'account email' => ['PATCH', '/api/v1/account/email', ['email' => 'masik@example.com'], 'confirmed'],
            'account password' => ['PATCH', '/api/v1/account/password', ['password' => 'Password123!'], 'confirmed'],
            'email confirm' => ['POST', '/api/v1/account/email/confirm', ['id' => 1, 'hash' => str_repeat('a', 40), 'expires' => 1, 'signature' => 'x']],
            'location sharing' => ['PATCH', '/api/v1/account/location-sharing', ['enabled' => true]],
            'account phone verify' => ['POST', '/api/v1/account/phone/verify', ['challenge_id' => str_repeat('a', 40), 'code' => '123456'], 'confirmed'],
            'support ticket' => ['POST', '/api/v1/support/tickets', ['category_key' => null, 'subject' => 'Tárgy', 'body' => 'Szöveg', 'chat_transcript' => [['role' => 'user', 'content' => 'x']]]],
            'matches list' => ['GET', '/api/v1/matches', ['cursor' => 'x', 'limit' => 10]],
            'notifications list' => ['GET', '/api/v1/notifications', ['cursor' => 'x', 'limit' => 10]],
            'tickets list' => ['GET', '/api/v1/support/tickets', ['cursor' => 'x', 'limit' => 10]],
            'chat list' => ['GET', '/api/v1/chat/{partner}/messages', ['before' => 'x', 'after' => 'y']],
            'cities' => ['GET', '/api/v1/location/cities', ['country' => 'HU']],
            'avatars' => ['GET', '/api/v1/profile/avatars', ['gender' => 'male']],
        ];
    }

    /**
     * @param  array<string, mixed>  $baseline
     */
    #[DataProvider('apiEndpoints')]
    public function test_an_api_endpoint_answers_a_hostile_field_value_without_a_server_error(string $method, string $uri, array $baseline, string $auth = 'bearer'): void
    {
        $headers = match ($auth) {
            'guest' => [],
            'confirmed' => $this->confirmedHeadersFor($this->user),
            default => ['Authorization' => 'Bearer '.$this->accessTokenFor($this->user)['token']],
        };

        $this->assertSame([], $this->serverErrorsFor($method, $uri, $baseline, $headers, json: true));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3?: bool}>
     */
    public static function webEndpoints(): array
    {
        return [
            'login' => ['POST', '/login', ['email' => 'tesztelo@example.com', 'password' => 'password'], true],
            'register' => ['POST', '/register', ['email' => 'uj@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!', 'country_code' => 'HU', 'terms' => 1, 'privacy_policy' => 1], true],
            'password email' => ['POST', '/password/email', ['email' => 'tesztelo@example.com'], true],
            'password reset' => ['POST', '/password/reset', ['token' => 'x', 'email' => 'tesztelo@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!'], true],
            'login link' => ['POST', '/login/link', ['email' => 'tesztelo@example.com'], true],
            'guest support report' => ['POST', '/support/report', ['guest_email' => 'vendeg@example.com', 'subject' => 'Tárgy', 'body' => 'Szöveg', 'category_key' => '', 'chat_transcript' => '[{"role":"user","content":"x"}]'], true],
            'support report' => ['POST', '/support/report', ['subject' => 'Tárgy', 'body' => 'Szöveg', 'category_key' => '', 'chat_transcript' => '[{"role":"user","content":"x"}]']],
            'profile' => ['PATCH', '/profile', ['name' => 'Elek', 'gender' => 'male', 'birthdate' => '1990-01-01']],
            'onboarding' => ['POST', '/onboarding/details', ['name' => 'Elek', 'birthdate' => '1990-01-01', 'gender' => 'male']],
            'billing' => ['POST', '/billing', ['name' => 'Teszt Elek', 'email' => 'szamla@example.com', 'country_code' => 'HU', 'post_code' => '1011', 'city' => 'Budapest', 'address_line' => 'Fő utca 1.', 'state' => '']],
            'discover filter' => ['PUT', '/discover/filter', ['looking_for' => 'everyone', 'age_min' => 18, 'age_max' => 40, 'distance_max' => 10]],
            'location' => ['POST', '/location', ['latitude' => 47.49, 'longitude' => 19.04, 'explicit' => 1]],
            'manual location' => ['POST', '/location/manual', ['city_id' => 1]],
            'report' => ['POST', '/users/{partner}/report', ['reason' => 'spam', 'description' => 'x']],
            'chat send' => ['POST', '/chat/{partner}/messages', ['body' => 'Szia!']],
            'chat list' => ['GET', '/chat/{partner}/messages', ['before' => 'x', 'after' => 'y']],
            'subscription checkout' => ['POST', '/payment/subscription', ['plan' => 'nincs-ilyen', 'immediate_performance' => 1]],
            'event invite checkout' => ['POST', '/payment/event-invite-subscription', ['plan' => 'nincs-ilyen', 'immediate_performance' => 1]],
            'payment status' => ['GET', '/payment/success', ['payment_record_id' => 'x']],
            'payment cancel' => ['GET', '/payment/cancel', ['payment_record_id' => 'x']],
            'appeal' => ['POST', '/appeal', ['message' => 'x']],
            'account password' => ['PATCH', '/account/password', ['current_password' => 'password', 'password' => 'Password123!', 'password_confirmation' => 'Password123!']],
            'account email' => ['PATCH', '/account/email', ['email' => 'masik@example.com', 'email_confirmation' => 'masik@example.com', 'current_password' => 'password']],
            'location sharing' => ['PATCH', '/account/location-sharing', ['enabled' => 1]],
            'compliance accept' => ['POST', '/compliance/accept', ['terms' => 1, 'marketing_consent' => 1]],
            'compliance region' => ['POST', '/compliance/region', ['location_type' => 'default']],
            'password confirm' => ['POST', '/password/confirm', ['password' => 'password', 'code' => '123456']],
            'mfa verify' => ['POST', '/mfa/verify', ['method' => 'totp', 'code' => '123456']],
            'withdrawal' => ['POST', '/subscription/withdrawal', ['confirm' => 1]],
        ];
    }

    /**
     * @param  array<string, mixed>  $baseline
     */
    #[DataProvider('webEndpoints')]
    public function test_a_web_endpoint_answers_a_hostile_field_value_without_a_server_error(string $method, string $uri, array $baseline, bool $guest = false): void
    {
        if (! $guest) {
            $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()]);
        }

        $this->assertSame([], $this->serverErrorsFor($method, $uri, $baseline, [], json: false));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function endpointsWithAnIdInThePath(): array
    {
        return [
            'like' => ['POST', '/api/v1/matches/%s'],
            'unmatch' => ['POST', '/api/v1/matches/%s/unmatch'],
            'block' => ['POST', '/api/v1/users/%s/block'],
            'unblock' => ['DELETE', '/api/v1/users/%s/block'],
            'chat list' => ['GET', '/api/v1/chat/%s/messages'],
            'chat read' => ['POST', '/api/v1/chat/%s/read'],
            'ticket' => ['GET', '/api/v1/support/tickets/%s'],
            'notification read' => ['POST', '/api/v1/notifications/%s/read'],
            'social account' => ['DELETE', '/api/v1/account/social/%s'],
            'qr show' => ['GET', '/api/v1/qr/invitations/%s'],
            'qr accept' => ['POST', '/api/v1/qr/invitations/%s/accept'],
        ];
    }

    #[DataProvider('endpointsWithAnIdInThePath')]
    public function test_a_hostile_path_segment_is_refused_without_a_server_error(string $method, string $uri): void
    {
        $headers = $this->confirmedHeadersFor($this->user);
        $segments = [
            '0', '-1', '1.5', '999999999999999999', '9999999999999999999', '99999999999999999999999999', 'abc', '1%20OR%201=1', '%00',
            '%EF%BC%91%EF%BC%92', '1e3', '0x1A', '+1', '01', str_repeat('9', 300), str_repeat('a', 32), str_repeat('0', 32),
            '0000000000000%2300000000-0000-0000-0000-000000000000', (string) $this->user->id,
        ];
        $failures = [];

        foreach ($segments as $segment) {
            $response = $this->json($method, sprintf($uri, $segment), [], $headers);

            if ($response->status() >= 500) {
                $failures[] = sprintf('%s %s → %d: %s', $method, sprintf($uri, $segment), $response->status(), mb_substr((string) $response->exception?->getMessage(), 0, 160));
            }
        }

        $this->assertSame([], $failures);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function jsonBodyEndpoints(): array
    {
        return [
            'login' => ['POST', '/api/v1/auth/login'],
            'register' => ['POST', '/api/v1/auth/register'],
            'refresh' => ['POST', '/api/v1/auth/refresh'],
            'profile' => ['PATCH', '/api/v1/profile'],
            'chat send' => ['POST', '/api/v1/chat/{partner}/messages'],
            'support ticket' => ['POST', '/api/v1/support/tickets'],
            'discover filter' => ['PUT', '/api/v1/discover/filter'],
            'stripe webhook' => ['POST', '/stripe/webhook'],
        ];
    }

    /**
     * A kérés törzse maga váratlan: nem objektum, hibás vagy mélyen ágyazott JSON.
     */
    #[DataProvider('jsonBodyEndpoints')]
    public function test_a_request_body_that_is_not_a_json_object_is_refused_without_a_server_error(string $method, string $uri): void
    {
        config(['cashier.webhook.secret' => 'whsec_test_secret']);
        $uri = str_replace('{partner}', (string) $this->partner->id, $uri);
        $server = $this->transformHeadersToServerVars([
            'Authorization' => 'Bearer '.$this->accessTokenFor($this->user)['token'],
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Stripe-Signature' => 't=1,v1=abc',
        ]);
        $bodies = [
            'lista' => '[1,2,3]',
            'szöveg' => '"szoveg"',
            'szám' => '42',
            'null' => 'null',
            'csonka' => '{"email":',
            'üres' => '',
            'mély' => str_repeat('{"a":', 600).'1'.str_repeat('}', 600),
            'ismételt kulcs' => '{"email":"a@example.com","email":["x"]}',
            'érvénytelen UTF-8' => "{\"body\":\"\xC3\x28\"}",
        ];
        $failures = [];

        foreach ($bodies as $label => $body) {
            $response = $this->call($method, $uri, [], [], [], $server, $body);

            if ($response->status() >= 500) {
                $failures[] = sprintf('%s %s [%s] → %d: %s', $method, $uri, $label, $response->status(), mb_substr((string) $response->exception?->getMessage(), 0, 160));
            }
        }

        $this->assertSame([], $failures);
    }
}
