<?php

namespace Tests\Feature\Api;

use App\Models\ReportedError;
use App\Models\User;
use App\Services\JwtService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Az api/* kérések egységes hibaformátuma ({message, error[, errors]}), és
 * hogy a webes kérések válasza ettől változatlan marad.
 */
class ApiErrorFormatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('api')->group(function () {
            Route::get('/api/v1/__test/model/{user}', fn (User $user) => $user->id);
            Route::get('/api/v1/__test/throws', fn () => throw new RuntimeException('secret internal detail'));
            Route::get('/api/v1/__test/forbidden', fn () => abort(403));
            Route::get('/api/v1/__test/authenticated-forbidden', fn () => abort(403))->middleware('jwt.auth');
            Route::get('/api/v1/__test/forbidden-message', fn () => abort(403, 'Egyedi tiltás.'));
            Route::get('/api/v1/__test/throttled', fn () => 'ok')->middleware('throttle:2,1');
            Route::get('/api/v1/__test/unauthenticated', fn () => throw new AuthenticationException);
            Route::get('/api/v1/__test/authorize', fn () => throw new AuthorizationException);
            Route::post('/api/v1/__test/validate', fn (Request $request) => $request->validate(['name' => 'required', 'age' => 'integer']));
        });
    }

    public function test_an_unknown_api_path_is_a_localized_not_found_error(): void
    {
        $this->getJson('/api/v1/does-not-exist', ['Accept-Language' => 'de'])
            ->assertNotFound()
            ->assertExactJson(['message' => trans('api-errors.not_found', [], 'de'), 'error' => 'not_found']);
    }

    public function test_the_error_format_does_not_need_the_json_accept_header(): void
    {
        $this->get('/api/v1/does-not-exist', ['Accept' => 'text/html'])
            ->assertNotFound()
            ->assertJsonPath('error', 'not_found');
    }

    public function test_a_missing_model_is_a_not_found_error(): void
    {
        $this->getJson('/api/v1/__test/model/999999')
            ->assertNotFound()
            ->assertExactJson(['message' => __('api-errors.not_found'), 'error' => 'not_found']);
    }

    public function test_a_wrong_http_method_is_a_method_not_allowed_error(): void
    {
        $this->getJson('/api/v1/auth/login')
            ->assertStatus(405)
            ->assertJsonPath('error', 'method_not_allowed')
            ->assertJsonPath('message', __('api-errors.method_not_allowed'));
    }

    public function test_a_validation_failure_lists_the_field_errors(): void
    {
        $this->postJson('/api/v1/__test/validate', ['age' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'validation_failed')
            ->assertJsonPath('message', __('api-errors.validation_failed'))
            ->assertJsonValidationErrors(['name', 'age']);
    }

    public function test_the_login_validation_failure_uses_the_unified_format(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonPath('error', 'validation_failed')
            ->assertJsonValidationErrors(['email' => __('auth.failed')]);
    }

    public function test_a_missing_token_keeps_the_jwt_middleware_error_code(): void
    {
        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertExactJson(['message' => __('api-auth.token_missing'), 'error' => 'token_missing']);
    }

    public function test_an_authentication_exception_is_an_unauthenticated_error(): void
    {
        $this->getJson('/api/v1/__test/unauthenticated')
            ->assertUnauthorized()
            ->assertExactJson(['message' => __('api-errors.unauthenticated'), 'error' => 'unauthenticated']);
    }

    public function test_a_forbidden_error_uses_the_localized_default_message(): void
    {
        $this->getJson('/api/v1/__test/forbidden')
            ->assertForbidden()
            ->assertExactJson(['message' => __('api-errors.forbidden'), 'error' => 'forbidden']);
        $this->getJson('/api/v1/__test/authorize')
            ->assertForbidden()
            ->assertExactJson(['message' => __('api-errors.forbidden'), 'error' => 'forbidden']);
    }

    public function test_a_forbidden_error_keeps_a_message_given_by_the_application(): void
    {
        $this->getJson('/api/v1/__test/forbidden-message')
            ->assertForbidden()
            ->assertExactJson(['message' => 'Egyedi tiltás.', 'error' => 'forbidden']);
    }

    public function test_a_throttled_request_is_a_too_many_requests_error_with_retry_after(): void
    {
        $this->getJson('/api/v1/__test/throttled')->assertOk();
        $this->getJson('/api/v1/__test/throttled')->assertOk();

        $response = $this->getJson('/api/v1/__test/throttled')
            ->assertStatus(429)
            ->assertExactJson(['message' => __('api-errors.too_many_requests'), 'error' => 'too_many_requests']);
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
    }

    public function test_the_light_throttle_is_a_too_many_requests_error_with_retry_after(): void
    {
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->getJson('/api/v1/app/config')->assertOk();
        }

        $response = $this->getJson('/api/v1/app/config')
            ->assertStatus(429)
            ->assertJsonPath('error', 'too_many_requests');
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
    }

    public function test_a_server_error_never_leaks_details_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);

        $response = $this->getJson('/api/v1/__test/throws')
            ->assertStatus(500)
            ->assertExactJson(['message' => __('api-errors.server_error'), 'error' => 'server_error']);
        $this->assertStringNotContainsString('secret internal detail', $response->getContent());
    }

    public function test_a_server_error_is_still_reported_to_the_error_reporter(): void
    {
        $this->getJson('/api/v1/__test/throws')->assertStatus(500);

        $this->assertSame('secret internal detail', ReportedError::sole()->message);
    }

    public function test_the_error_message_follows_the_authenticated_users_token_locale(): void
    {
        $user = User::factory()->create(['locale' => 'fr']);
        $token = app(JwtService::class)->generate($user, (string) Str::uuid())->token;

        $this->withToken($token)->getJson('/api/v1/__test/authenticated-forbidden', ['Accept-Language' => ''])
            ->assertForbidden()
            ->assertJsonPath('message', trans('api-errors.forbidden', [], 'fr'));
    }

    public function test_a_json_request_to_a_web_route_keeps_the_framework_error_format(): void
    {
        $this->getJson('/does-not-exist')
            ->assertNotFound()
            ->assertJsonMissingPath('error');
    }
}
