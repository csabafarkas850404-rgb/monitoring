<?php

namespace Tests\Feature;

use App\Models\DynamoAuditLog;
use App\Models\LoggedEvent;
use App\Models\ReportedError;
use App\Models\User;
use App\Traits\HasQueuedAudits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AdminAuditLogControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

    }

    /**
     * A test_index_shows_the_history_for_the_selected_entity() saját maga
     * hoz létre egy audit_logs bejegyzést - itt a pontos auditable_key
     * alapján töröljük vissza, NEM DynamoAuditLog::all()-lal (az a teljes
     * táblát Scan-elné, ami a valós fejlesztői/audit forgalommal teli
     * táblán könnyen memóriakorlátba ütközik - lásd
     * RecordHybridAuditLogJobTest ugyanezt a mintát).
     */
    protected function tearDown(): void
    {
        foreach ([User::class.'#'.$this->auditTargetUserId, ...$this->extraAuditableKeys] as $auditableKey) {
            DynamoAuditLog::where('auditable_key', $auditableKey)
                ->get()
                ->each(fn (DynamoAuditLog $entry) => $entry->delete());
        }

        parent::tearDown();
    }

    private ?int $auditTargetUserId = null;

    /** @var list<string> */
    private array $extraAuditableKeys = [];

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/audit-logs')->assertRedirect(route('login'));
    }

    public function test_a_non_admin_user_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/admin/audit-logs')->assertForbidden();
    }

    public function test_index_renders_without_a_search(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get('/admin/audit-logs');

        $response->assertOk();
        $response->assertViewIs('admin.audit-logs.index');
    }

    public function test_index_shows_the_history_for_the_selected_entity(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();
        $this->auditTargetUserId = $target->id;

        DynamoAuditLog::create([
            'auditable_key' => User::class.'#'.$target->id,
            'sort_key' => now()->toIso8601String().'#'.'test-audit-id',
            'audit_id' => 'test-audit-id',
            'auditable_type' => User::class,
            'auditable_id' => (string) $target->id,
            'event' => 'updated',
            'user_id' => $admin->id,
            'ip_address' => '127.0.0.1',
            'old_values' => ['name' => 'Régi Név'],
            'new_values' => ['name' => 'Új Név'],
            'created_at' => now()->toIso8601String(),
            'ttl' => now()->addDays(30)->timestamp,
        ]);

        $response = $this->actingAs($admin)->get('/admin/audit-logs?'.http_build_query([
            'type' => User::class,
            'id' => (string) $target->id,
        ]));

        $response->assertOk();
        $response->assertSee('updated');
        $response->assertSee('Régi Név');
        $response->assertSee('Új Név');
    }

    /**
     * A modellhez nem kötött auth-események (zárolás, SMS-kód, érvénytelen
     * belépési link) is kereshetők, és a bejegyzés forrása, böngészője és
     * az átjelentkezett admin is látszik.
     */
    public function test_index_shows_auth_events_with_their_source_device_and_impersonator(): void
    {
        $admin = User::factory()->admin()->create();
        $email = uniqid('audit-index-', true).'@example.com';
        $this->extraAuditableKeys[] = 'AuthEvent#'.$email;
        DynamoAuditLog::create([
            'auditable_key' => 'AuthEvent#'.$email,
            'sort_key' => now()->toRfc3339String(true).'#test-auth-event',
            'audit_id' => 'test-auth-event',
            'auditable_type' => 'AuthEvent',
            'auditable_id' => $email,
            'event' => 'login_lockout',
            'user_id' => null,
            'ip_address' => '203.0.113.9',
            'impersonator_id' => 77,
            'user_agent' => 'AuditTest/1.0',
            'trace_id' => 'trace-123',
            'source' => 'web:login',
            'old_values' => [],
            'new_values' => [],
            'created_at' => now()->toRfc3339String(true),
            'ttl' => now()->addDays(30)->timestamp,
        ]);

        $response = $this->actingAs($admin)->get('/admin/audit-logs?'.http_build_query(['type' => 'AuthEvent', 'id' => $email]));

        $response->assertOk();
        $response->assertSeeInOrder(['login_lockout', __('admin.audit_logs.impersonated_by', ['id' => 77]), 'AuditTest/1.0', 'web:login', 'trace-123']);
    }

    /**
     * Minden HasQueuedAudits-ot használó modell auditja visszanézhető legyen - korábban a
     * WithdrawalRequest auditja íródott, de a típusa nem volt választható.
     *
     * @return array<string, array{class-string}>
     */
    public static function auditedModels(): array
    {
        return collect(glob(dirname(__DIR__, 2).'/app/Models/*.php'))
            ->map(fn (string $path) => 'App\\Models\\'.basename($path, '.php'))
            ->filter(fn (string $class) => in_array(HasQueuedAudits::class, class_uses_recursive($class), true))
            ->mapWithKeys(fn (string $class) => [class_basename($class) => [$class]])
            ->all();
    }

    #[DataProvider('auditedModels')]
    public function test_every_audited_model_can_be_selected_as_a_type(string $class): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get('/admin/audit-logs?'.http_build_query(['type' => $class, 'id' => '1']));

        $response->assertSessionHasNoErrors();
        $response->assertOk();
    }

    #[TestWith([ReportedError::class])]
    #[TestWith([LoggedEvent::class])]
    public function test_the_resolution_of_an_error_can_be_looked_up(string $class): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get('/admin/audit-logs?'.http_build_query(['type' => $class, 'id' => '1']));

        $response->assertSessionHasNoErrors();
        $response->assertOk();
    }

    public function test_index_rejects_an_unknown_type(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get('/admin/audit-logs?'.http_build_query([
            'type' => 'App\\Models\\NotAnAuditableModel',
            'id' => '1',
        ]));

        $response->assertSessionHasErrors('type');
    }

    /**
     * Az export a BOM utáni CSV-sorokra bontva (a JSON-oszlopokban nincs
     * sortörés).
     *
     * @return list<list<string>>
     */
    private function csvRows(TestResponse $response): array
    {
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        return array_map(
            fn (string $line): array => str_getcsv($line, ',', '"', ''),
            explode("\n", trim(substr($content, 3))),
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedAuthEvent(array $attributes): string
    {
        $email = uniqid('audit-export-', true).'@example.com';
        $this->extraAuditableKeys[] = 'AuthEvent#'.$email;
        DynamoAuditLog::create(array_merge([
            'auditable_key' => 'AuthEvent#'.$email,
            'sort_key' => now()->toRfc3339String(true).'#test-export-event',
            'audit_id' => 'test-export-event',
            'auditable_type' => 'AuthEvent',
            'auditable_id' => $email,
            'event' => 'login_failed',
            'user_id' => null,
            'ip_address' => '203.0.113.9',
            'user_agent' => 'AuditTest/1.0',
            'source' => 'web:login',
            'trace_id' => 'trace-export',
            'old_values' => [],
            'new_values' => ['attempted_email' => '[REDACTED]'],
            'created_at' => now()->toRfc3339String(true),
            'ttl' => now()->addDays(30)->timestamp,
        ], $attributes));

        return $email;
    }

    public function test_export_downloads_the_selected_entitys_history_as_a_csv_file(): void
    {
        $this->travelTo('2026-10-04 12:00:00');
        $admin = User::factory()->admin()->create();
        $email = $this->seedAuthEvent([]);

        $response = $this->actingAs($admin)->get('/admin/audit-logs/export?'.http_build_query(['type' => 'AuthEvent', 'id' => $email]));

        $response->assertDownload('audit-log-2026-10-04-120000.csv');
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $rows = $this->csvRows($response);
        $this->assertCount(2, $rows);
        $this->assertSame(__('admin.audit_logs.event'), $rows[0][3]);
        $this->assertSame([
            '2026.10.04. 12:00:00.000', __('admin.audit_logs.types.auth_event'), $email, 'login_failed', '-', '-', '203.0.113.9',
            'AuditTest/1.0', 'web:login', 'trace-export', '[]', '{"attempted_email":"[REDACTED]"}',
        ], $rows[1]);
    }

    /**
     * A user_agent bárki által megadható kérésfejléc - Excelben egy "="-vel
     * kezdődő cella képletként futna (CSV-injekció).
     */
    public function test_export_neutralizes_spreadsheet_formulas_in_user_supplied_fields(): void
    {
        $admin = User::factory()->admin()->create();
        $email = $this->seedAuthEvent(['user_agent' => '=HYPERLINK("https://evil.example","Kattints")']);

        $response = $this->actingAs($admin)->get('/admin/audit-logs/export?'.http_build_query(['type' => 'AuthEvent', 'id' => $email]));

        $rows = $this->csvRows($response);
        $this->assertSame('\'=HYPERLINK("https://evil.example","Kattints")', $rows[1][7]);
        $this->assertSame('-', $rows[1][4]);
    }

    public function test_export_by_user_includes_the_users_audit_history(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create(['name' => 'Export Elek']);
        $this->auditTargetUserId = $target->id;

        $response = $this->actingAs($admin)->get('/admin/audit-logs/export?'.http_build_query([
            'user_query' => $target->email,
            'user_type' => 'all',
        ]));

        $rows = $this->csvRows($response);
        $createdRow = collect($rows)->first(fn (array $row): bool => $row[2] === (string) $target->id && $row[3] === 'created');
        $this->assertNotNull($createdRow);
    }

    public function test_export_without_a_filter_contains_only_the_header_row(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get('/admin/audit-logs/export');

        $this->assertCount(1, $this->csvRows($response));
    }

    public function test_a_non_admin_user_cannot_export(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/admin/audit-logs/export')->assertForbidden();
    }
}
