<?php

namespace Tests\Feature\AuditLog;

use App\Jobs\RecordHybridAuditLogJob;
use App\Models\LegalCountry;
use App\Models\LegalDocument;
use App\Models\LegalDocumentCountry;
use App\Models\LegalRegion;
use App\Models\Subscription;
use App\Models\User;
use App\Traits\HasQueuedAudits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/**
 * A HasQueuedAudits traitet nem a valódi App\Models\User-re tesszük fel
 * (az más teszteket is érintene) - egy test-lokális subclass-szal
 * kapcsoljuk be, ugyanazon a már migrált "users" táblán.
 */
class AuditableUser extends User
{
    use HasQueuedAudits;

    protected $table = 'users';
}

class HasQueuedAuditsTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_model_dispatches_an_audit_job_with_all_attributes_as_new_values(): void
    {
        Bus::fake();

        // User::factory()->raw(): a UserFactory alapértelmezéseit adja
        // vissza tömbként, perzisztálás nélkül - így AuditableUser::create()
        // tényleg az AuditableUser osztályon fut le (nem a factory guessel
        // rossz osztálynevet).
        $attributes = User::factory()->raw(['name' => 'Teszt Elek']);
        // A remember_token nem tömegesen kitölthető, ezért forceFill().
        $user = (new AuditableUser)->forceFill($attributes);
        $user->save();

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) use ($user) {
            return $job->auditableType === AuditableUser::class
                && $job->auditableId === (string) $user->id
                && $job->event === 'created'
                && $job->oldValues === []
                && ($job->newValues['name'] ?? null) === 'Teszt Elek';
        });
    }

    public function test_updating_a_model_only_audits_the_fields_that_actually_changed(): void
    {
        $user = User::factory()->create(['name' => 'Eredeti Név']);

        Bus::fake();
        AuditableUser::find($user->id)->update(['name' => 'Új Név']);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) {
            return $job->event === 'updated'
                && $job->oldValues === ['name' => 'Eredeti Név']
                && $job->newValues === ['name' => 'Új Név'];
        });
    }

    public function test_updating_a_model_without_actual_changes_does_not_dispatch_a_job(): void
    {
        $user = User::factory()->create(['name' => 'Ugyanaz']);

        Bus::fake();
        AuditableUser::find($user->id)->update(['name' => 'Ugyanaz']);

        Bus::assertNotDispatched(RecordHybridAuditLogJob::class);
    }

    /**
     * A remember_token cseréje ("emlékezz rám" belépés, kilépés) a belépés
     * mechanikája - maga a belépés/kilépés külön auditált.
     */
    public function test_a_save_that_only_rotates_the_remember_token_dispatches_no_job(): void
    {
        $user = User::factory()->create();

        Bus::fake();
        AuditableUser::find($user->id)->forceFill(['remember_token' => 'uj-token'])->save();

        Bus::assertNotDispatched(RecordHybridAuditLogJob::class);
    }

    public function test_a_save_that_also_rotates_the_remember_token_audits_only_the_other_fields(): void
    {
        $user = User::factory()->create();

        Bus::fake();
        AuditableUser::find($user->id)->forceFill(['password' => bcrypt('uj-jelszo'), 'remember_token' => 'uj-token'])->save();

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) {
            return $job->event === 'updated'
                && $job->newValues === ['password' => '[REDACTED]'];
        });
    }

    public function test_updating_only_a_hidden_field_still_dispatches_a_job_with_a_redacted_value(): void
    {
        // Fontos: a jelszóváltozás TÉNYE önmagában is releváns audit-jel
        // (pl. "mikor változott meg valakinek a jelszava") - ezért ez NEM
        // egy no-op, csak az érték kerül redaktálásra. Lásd
        // App\Support\AuditRedaction.
        $user = User::factory()->create();

        Bus::fake();
        AuditableUser::find($user->id)->update(['password' => bcrypt('valami-mas-jelszo')]);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) {
            return $job->event === 'updated'
                && $job->newValues === ['password' => '[REDACTED]']
                && $job->oldValues === ['password' => '[REDACTED]'];
        });
    }

    public function test_deleting_a_model_dispatches_an_audit_job_with_all_attributes_as_old_values(): void
    {
        $user = User::factory()->create(['name' => 'Törlendő']);

        Bus::fake();
        AuditableUser::find($user->id)->delete();

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) use ($user) {
            return $job->event === 'deleted'
                && $job->auditableId === (string) $user->id
                && ($job->oldValues['name'] ?? null) === 'Törlendő'
                && $job->newValues === [];
        });
    }

    public function test_audited_values_never_expose_the_real_hidden_attribute_values(): void
    {
        $user = User::factory()->create();

        Bus::fake();
        AuditableUser::find($user->id)->delete();

        Bus::assertDispatched(RecordHybridAuditLogJob::class, function (RecordHybridAuditLogJob $job) use ($user) {
            // A kulcs jelen van (tudjuk, hogy volt jelszó), az ÉRTÉKE nem.
            return $job->oldValues['password'] === '[REDACTED]'
                && $job->oldValues['remember_token'] === '[REDACTED]'
                && ! in_array($user->password, $job->oldValues, true);
        });
    }

    /**
     * A Cashier saját Subscription modellje helyett az App\Models\Subscription
     * (lásd AppServiceProvider) - az előfizetés változásai így naplózódnak.
     */
    public function test_a_subscription_change_is_audited(): void
    {
        $user = User::factory()->create();
        $subscription = $user->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_audit_test',
            'stripe_status' => 'active',
            'stripe_price' => 'price_basic',
            'quantity' => 1,
        ]);
        Bus::fake([RecordHybridAuditLogJob::class]);

        $subscription->update(['stripe_status' => 'canceled']);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->auditableType === Subscription::class
            && $job->auditableId === (string) $subscription->id
            && $job->event === 'updated'
            && $job->oldValues === ['stripe_status' => 'active']
            && $job->newValues === ['stripe_status' => 'canceled']);
    }

    /**
     * Egy teljes jogi dokumentum szövege akár több tíz KB - az audit-
     * bejegyzésbe csak a hash-e kerül (lásd LegalDocumentCountry::auditHashedAttributes()).
     */
    public function test_a_hashed_attribute_is_logged_as_its_hash_instead_of_its_value(): void
    {
        $region = LegalRegion::create(['name' => 'Europe', 'code' => 'EU']);
        $country = LegalCountry::create(['legal_region_id' => $region->id, 'name' => 'Hungary', 'code' => 'HU', 'default_locale' => 'hu']);
        $document = LegalDocument::create(['type' => 'terms', 'legal_region_id' => $region->id, 'version' => 1, 'is_published' => true]);
        Bus::fake([RecordHybridAuditLogJob::class]);

        LegalDocumentCountry::create([
            'legal_document_id' => $document->id,
            'legal_country_id' => $country->id,
            'title' => 'ÁSZF',
            'content' => 'A teljes szöveg',
            'url' => 'https://example.test/terms',
        ]);

        Bus::assertDispatched(RecordHybridAuditLogJob::class, fn (RecordHybridAuditLogJob $job): bool => $job->auditableType === LegalDocumentCountry::class
            && $job->event === 'created'
            && $job->newValues['title'] === 'ÁSZF'
            && $job->newValues['content'] === 'sha256:'.hash('sha256', 'A teljes szöveg'));
    }
}
