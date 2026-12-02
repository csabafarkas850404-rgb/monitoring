<?php

namespace Tests\Feature\AuditLog;

use App\Jobs\RecordHybridAuditLogJob;
use App\Jobs\RedactUserAuditTrailJob;
use App\Models\DynamoAuditLog;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\PhoneCodeService;
use App\Services\UserAuditTrailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

/**
 * A fiók törlésekor (GDPR 17. cikk) a user audit-előzményéből a személyes
 * adatok eltűnnek - valódi DynamoDB Local ellen.
 */
class RedactUserAuditTrailJobTest extends TestCase
{
    use RefreshDatabase;

    private array $createdAuditableKeys = [];

    protected function tearDown(): void
    {
        foreach ($this->createdAuditableKeys as $key) {
            DynamoAuditLog::where('auditable_key', $key)->get()->each(fn (DynamoAuditLog $item) => $item->delete());
        }

        Redis::del(RecordHybridAuditLogJob::S3_BUFFER_KEY);

        parent::tearDown();
    }

    public function test_it_redacts_every_email_field_of_the_users_entries(): void
    {
        $user = User::factory()->create(['email' => uniqid('redact-', true).'@example.com']);
        $auditId = $this->writeEntry(User::class, (string) $user->id, 'updated', [
            'email' => $user->email,
            'pending_email' => 'new-address@example.com',
            'locale' => 'hu',
        ]);

        $this->redact($user);

        $entry = DynamoAuditLog::where('auditable_key', DynamoAuditLog::auditableKey(User::class, $user->id))->get()->firstWhere('audit_id', $auditId);
        $newValues = $entry->new_values;
        ksort($newValues);
        // A DynamoDB map nem őrzi a kulcsok sorrendjét.
        $this->assertSame(['email' => '[REDACTED]', 'locale' => 'hu', 'pending_email' => '[REDACTED]'], $newValues);
    }

    /**
     * A zárolás és az SMS-kód bejegyzéseinek kulcsa maga az email cím / a
     * telefonszám hash-e - ezeket nem kitakarni, hanem törölni kell.
     */
    public function test_it_deletes_the_auth_events_keyed_by_the_users_email_or_phone_but_not_others(): void
    {
        $user = User::factory()->create(['email' => uniqid('redact-', true).'@example.com']);
        $user->setVerifiedPhone('+36301234567');
        $user->save();
        $phoneKey = PhoneCodeService::AUDIT_ID_PREFIX.$user->phone_hash;
        $otherEmail = uniqid('other-', true).'@example.com';
        $this->writeEntry(UserAuditTrailService::AUTH_EVENT_TYPE, $user->email, 'login_lockout');
        $this->writeEntry(UserAuditTrailService::AUTH_EVENT_TYPE, $phoneKey, 'phone_code_failed');
        $this->writeEntry(UserAuditTrailService::AUTH_EVENT_TYPE, $otherEmail, 'login_lockout');

        $this->redact($user);

        $auditLogService = app(AuditLogService::class);
        $this->assertCount(0, $auditLogService->historyFor(UserAuditTrailService::AUTH_EVENT_TYPE, $user->email));
        $this->assertCount(0, $auditLogService->historyFor(UserAuditTrailService::AUTH_EVENT_TYPE, $phoneKey));
        $this->assertCount(1, $auditLogService->historyFor(UserAuditTrailService::AUTH_EVENT_TYPE, $otherEmail));
    }

    private function redact(User $user): void
    {
        (new RedactUserAuditTrailJob($user->id, app(UserAuditTrailService::class)->resolveAllIds($user)))
            ->handle(app(AuditLogService::class));
    }

    /**
     * @param  array<string, mixed>  $newValues
     */
    private function writeEntry(string $type, string $id, string $event, array $newValues = []): string
    {
        $this->createdAuditableKeys[] = DynamoAuditLog::auditableKey($type, $id);
        $job = new RecordHybridAuditLogJob($type, $id, $event, null, null, [], $newValues, now()->toRfc3339String(true));
        $job->handle();

        return $job->auditId;
    }
}
