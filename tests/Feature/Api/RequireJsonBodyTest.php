<?php

namespace Tests\Feature\Api;

use App\Http\Middleware\RequireJsonBody;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * App\Http\Middleware\RequireJsonBody és a config/cors.php: az API-ra idegen
 * oldalról nem küldhető "simple request" (űrlap-kódolt törzs), és semmilyen
 * útvonal nem ad CORS-engedélyt.
 */
class RequireJsonBodyTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    public function test_a_form_encoded_body_is_rejected_with_415_in_the_api_error_format(): void
    {
        $this->call('POST', '/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'x'], server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_ACCEPT_LANGUAGE' => 'de'])
            ->assertStatus(415)
            ->assertExactJson(['message' => trans('api-errors.unsupported_media_type', [], 'de'), 'error' => 'unsupported_media_type']);
    }

    public function test_a_plain_text_body_is_rejected(): void
    {
        $this->call('POST', '/api/v1/auth/login', server: ['CONTENT_TYPE' => 'text/plain'], content: '{"email":"a@example.com"}')
            ->assertStatus(415);
    }

    public function test_a_post_without_a_content_type_but_with_form_input_is_rejected(): void
    {
        $this->post('/api/v1/auth/login', ['email' => 'a@example.com'])->assertStatus(415);
    }

    public function test_input_in_the_query_string_of_a_non_json_post_is_rejected(): void
    {
        $this->call('POST', '/api/v1/auth/login?email=a@example.com&password=x')->assertStatus(415);
    }

    public function test_json_content_types_are_accepted(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com'])->assertUnprocessable();
        $this->call('POST', '/api/v1/auth/login', server: ['CONTENT_TYPE' => 'application/json; charset=utf-8'], content: '{}')->assertUnprocessable();
        $this->call('POST', '/api/v1/auth/login', server: ['CONTENT_TYPE' => 'application/vnd.api+json'], content: '{}')->assertUnprocessable();
    }

    public function test_a_post_without_any_input_passes_whatever_the_content_type(): void
    {
        $this->post('/api/v1/auth/logout')->assertUnauthorized();
    }

    public function test_get_requests_are_not_affected(): void
    {
        $this->get('/api/v1/faq?locale=hu')->assertOk();
    }

    public function test_the_internal_service_endpoints_still_accept_json(): void
    {
        config(['services.internal.secret' => 'test-internal-secret']);

        $this->postJson('/api/internal/chat/push-fallback', [], ['X-Internal-Secret' => 'test-internal-secret'])->assertUnprocessable();
        $this->call('POST', '/api/internal/chat/push-fallback', ['a' => 1], server: ['HTTP_X_INTERNAL_SECRET' => 'test-internal-secret'])->assertStatus(415);
    }

    public function test_the_avatar_upload_route_accepts_multipart_form_data(): void
    {
        // Az avatar a saját lemezére megy (Profile::AVATAR_DISK), nem az alapértelmezettre:
        // hamisítás nélkül a teszt valódi S3-hívást próbálna.
        Storage::fake(Profile::AVATAR_DISK);
        $headers = ['Authorization' => 'Bearer '.$this->accessTokenFor(User::factory()->create())['token'], 'Accept' => 'application/json'];

        $this->post('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('a.jpg', 100, 100)], $headers + ['Content-Type' => 'multipart/form-data'])
            ->assertStatus(200);
    }

    public function test_the_avatar_upload_route_does_not_accept_a_form_encoded_body(): void
    {
        $headers = ['Authorization' => 'Bearer '.$this->accessTokenFor(User::factory()->create())['token'], 'Accept' => 'application/json'];

        $this->post('/api/v1/profile/avatar', ['avatar' => 'x'], $headers + ['Content-Type' => 'application/x-www-form-urlencoded'])
            ->assertStatus(415);
    }

    public function test_other_routes_do_not_accept_multipart_form_data(): void
    {
        $this->post('/api/v1/auth/login', ['email' => 'a@example.com'], ['Content-Type' => 'multipart/form-data'])->assertStatus(415);
    }

    public function test_the_multipart_allowlist_contains_only_existing_named_routes(): void
    {
        foreach (RequireJsonBody::MULTIPART_ROUTES as $name) {
            $this->assertTrue(Route::has($name), $name.' nem létező route-név.');
        }
    }

    public function test_a_foreign_origin_preflight_gets_no_cors_headers(): void
    {
        $response = $this->call('OPTIONS', '/api/v1/auth/login', server: [
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
        ]);

        $this->assertNoCorsHeaders($response);
    }

    public function test_a_foreign_origin_request_gets_no_cors_headers(): void
    {
        $this->assertNoCorsHeaders($this->call('GET', '/api/v1/faq', server: ['HTTP_ORIGIN' => 'https://evil.example']));
        $this->assertNoCorsHeaders($this->call('POST', '/api/v1/auth/login', server: ['HTTP_ORIGIN' => 'https://evil.example', 'CONTENT_TYPE' => 'application/x-www-form-urlencoded'], content: 'email=a'));
    }

    private function assertNoCorsHeaders($response): void
    {
        foreach (array_keys($response->headers->all()) as $header) {
            $this->assertStringStartsNotWith('access-control-', $header, 'Váratlan CORS-fejléc: '.$header);
        }
    }
}
