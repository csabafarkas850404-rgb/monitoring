<?php

namespace Tests\Feature\Internal;

use App\Models\ReportedError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExternalErrorReportControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.internal.secret' => 'test-internal-secret']);
    }

    private function postReport(array $payload, ?string $secret = 'test-internal-secret')
    {
        $headers = $secret !== null ? ['X-Internal-Secret' => $secret] : [];

        return $this->postJson('/api/internal/errors/report', $payload, $headers);
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'exception_class' => 'TypeError',
            'message' => "Cannot read properties of undefined (reading 'foo')",
            'file' => 'src/ws/wsServer.js',
            'line' => 139,
            'context' => 'ws.message',
            'trace_id' => 'instance-abc',
        ], $overrides);
    }

    public function test_a_request_without_the_secret_header_is_rejected(): void
    {
        $response = $this->postReport($this->validPayload(), secret: null);

        $response->assertStatus(403);
    }

    public function test_a_request_with_the_wrong_secret_is_rejected(): void
    {
        $response = $this->postReport($this->validPayload(), secret: 'wrong-secret');

        $response->assertStatus(403);
    }

    public function test_it_validates_the_required_fields(): void
    {
        $response = $this->postReport([]);

        $response->assertStatus(422);
    }

    public function test_it_creates_a_reported_error_with_source_booker_node(): void
    {
        $response = $this->postReport($this->validPayload());

        $response->assertOk();
        $response->assertJson(['ok' => true]);

        $this->assertDatabaseHas('reported_errors', [
            'source' => 'booker-node',
            'exception_class' => 'TypeError',
            'file' => 'src/ws/wsServer.js',
            'line' => 139,
            'route_name' => 'ws.message',
            'trace_id' => 'instance-abc',
            'status' => 'OPEN',
        ]);
    }

    public function test_repeated_reports_with_the_same_class_file_and_line_do_not_duplicate(): void
    {
        $this->postReport($this->validPayload())->assertOk();
        $this->postReport($this->validPayload(['message' => 'Different message text']))->assertOk();

        $this->assertSame(1, ReportedError::where('source', 'booker-node')->count());
    }

    public function test_it_stores_the_stack_trace_sent_by_the_node_service(): void
    {
        $trace = "at handle (src/ws/wsServer.js:139:9)\nat run (src/index.js:10:3)";

        $this->postReport($this->validPayload(['stack_trace' => $trace]))->assertOk();

        $this->assertSame($trace, ReportedError::sole()->stack_trace);
    }

    public function test_the_stack_trace_is_optional_and_limited_in_size(): void
    {
        $this->postReport($this->validPayload())->assertOk();
        $this->assertNull(ReportedError::sole()->stack_trace);

        $this->postReport($this->validPayload(['stack_trace' => str_repeat('a', 20001)]))->assertStatus(422);
    }

    public function test_the_message_is_stored_masked(): void
    {
        $this->postReport($this->validPayload(['message' => 'Hiba: jane.doe@example.com tokennel']))->assertOk();

        $this->assertStringNotContainsString('jane.doe@example.com', ReportedError::sole()->message);
        $this->assertStringContainsString('[email]', ReportedError::sole()->message);
    }
}
