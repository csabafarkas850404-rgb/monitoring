<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ExternalApiLog\ExternalApiLogEntry;
use App\Support\ExternalApiLog\ExternalApiLogStorage;
use App\Support\ExternalApiLog\ExternalApiRequestLogContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminExternalApiLogControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        (new ExternalApiLogStorage)->clear();

        parent::tearDown();
    }

    private function seedEntry(string $traceId = 'trace-1', string $uri = '/admin/refunds', ?float $startTime = null): void
    {
        (new ExternalApiLogStorage)->save(new ExternalApiRequestLogContext(
            traceId: $traceId,
            method: 'POST',
            uri: $uri,
            actionName: null,
            startTime: $startTime ?? microtime(true),
            durationMs: 42.0,
            entries: [
                new ExternalApiLogEntry(
                    service: 'stripe',
                    direction: 'outgoing',
                    method: 'POST',
                    url: 'https://api.stripe.com/v1/refunds',
                    requestHeaders: [],
                    requestBody: null,
                    responseStatus: 200,
                    responseHeaders: [],
                    responseBody: null,
                    timeMs: 42.0,
                    timestamp: microtime(true),
                ),
            ],
        ));
    }

    public function test_index_lists_an_entry(): void
    {
        $admin = User::factory()->admin()->create();
        $this->seedEntry();

        $response = $this->actingAs($admin)->get('/admin/external-api-log');

        $response->assertOk();
        $response->assertSee('/admin/refunds');
        $response->assertSee('Stripe');
    }

    public function test_show_renders_the_full_entry_details(): void
    {
        $admin = User::factory()->admin()->create();
        $this->seedEntry('trace-show');

        $response = $this->actingAs($admin)->get('/admin/external-api-log/trace-show');

        $response->assertOk();
        $response->assertSee('https://api.stripe.com/v1/refunds');
    }

    public function test_show_404s_for_an_unknown_trace_id(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get('/admin/external-api-log/does-not-exist');

        $response->assertNotFound();
    }

    public function test_clear_removes_every_entry(): void
    {
        $admin = User::factory()->admin()->create();
        $this->seedEntry('trace-a');
        $this->seedEntry('trace-b');

        $response = $this->actingAs($admin)->delete('/admin/external-api-log');

        $response->assertRedirect(route('admin.external-api-log.index'));
        $this->assertSame([], (new ExternalApiLogStorage)->paginate(10)['items']);
    }

    public function test_the_list_links_to_the_older_page_with_a_cursor(): void
    {
        config(['external-api-log.per_page' => 1]);
        $admin = User::factory()->admin()->create();
        $this->seedEntry('trace-old', '/older-request', now()->subMinute()->getTimestamp());
        $this->seedEntry('trace-new', '/newer-request', now()->getTimestamp());
        $nextCursor = (new ExternalApiLogStorage)->paginate(1)['nextCursor'];

        $firstPage = $this->actingAs($admin)->get('/admin/external-api-log');
        $olderPage = $this->actingAs($admin)->get('/admin/external-api-log?cursor='.$nextCursor);

        $firstPage->assertSee('/newer-request')->assertDontSee('/older-request');
        $firstPage->assertSee(route('admin.external-api-log.index', ['cursor' => $nextCursor]), false);
        $olderPage->assertSee('/older-request')->assertDontSee('/newer-request');
    }

    public function test_a_non_billing_admin_is_forbidden(): void
    {
        $userAdmin = User::factory()->useradmin()->create();

        $response = $this->actingAs($userAdmin)->get('/admin/external-api-log');

        $response->assertForbidden();
    }
}
