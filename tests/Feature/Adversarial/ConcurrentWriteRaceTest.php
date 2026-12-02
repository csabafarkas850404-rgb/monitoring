<?php

namespace Tests\Feature\Adversarial;

use App\Enums\AppealStatus;
use App\Enums\ReportReason;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserReport;
use App\Models\UserReportAppeal;
use App\Notifications\ConfirmEmailChangeNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\IssuesApiTokens;
use Tests\Concerns\SeedsLegalCompliance;
use Tests\TestCase;

/**
 * Versenyhelyzetek (dupla kattintás, két fül, párhuzamos kérés) az
 * "ellenőrzés, majd írás" mintájú végpontokon.
 *
 * A PHPUnit egy folyamatban, SQLite-on fut, valódi párhuzamos kérés itt nem
 * indítható. A tesztek ezért determinisztikusan állítják elő azt az
 * átlapolást, amit két egyidejű kérés adna: a vizsgált kérés ellenőrzése
 * (validáció, exists()) még a régi állapotot látja, a "másik kérés" írása
 * pedig egy modell-eseményből, közvetlenül a vizsgált kérés saját írása
 * előtt kerül az adatbázisba. Így minden futás ugyanazt az esetet járja be,
 * amelyet élesben csak az időzítés szerencséje hozna elő.
 */
class ConcurrentWriteRaceTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase, SeedsLegalCompliance;

    /**
     * A "másik kérés" írása egyszer fut le, a megadott modell első mentése
     * (creating vagy updating) előtt.
     *
     * @param  class-string<Model>  $model
     */
    private function competingWriteBefore(string $model, string $event, callable $write): void
    {
        $done = false;

        $model::{$event}(function () use (&$done, $write): void {
            if ($done) {
                return;
            }

            $done = true;
            $write();
        });
    }

    private function insertCompetingUser(string $email): void
    {
        DB::table('users')->insert([
            'name' => 'Másik kérés',
            'email' => $email,
            'password' => Hash::make('Password123!'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function registrationPayload(string $email): array
    {
        return [
            'email' => $email,
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'country_code' => 'HU',
            'privacy_policy' => 1,
            'terms' => 1,
        ];
    }

    public function test_a_parallel_api_registration_with_the_same_email_gets_a_validation_error_not_a_server_error(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();
        $this->competingWriteBefore(User::class, 'creating', fn () => $this->insertCompetingUser('dupla@example.com'));

        $this->postJson('/api/v1/auth/register', $this->registrationPayload('dupla@example.com'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        // (A versengő beszúrás a tesztben ugyanabban a tranzakcióban fut, ezért vele együtt
        // visszagördül - élesben a másik kérés sora megmarad.)
        $this->assertDatabaseMissing('users', ['email' => 'dupla@example.com', 'name' => 'Elek']);
    }

    public function test_a_parallel_web_registration_with_the_same_email_gets_a_validation_error_not_a_server_error(): void
    {
        Notification::fake();
        $this->seedLegalCompliance();
        $this->competingWriteBefore(User::class, 'creating', fn () => $this->insertCompetingUser('dupla@example.com'));

        $this->from('/register')->post('/register', $this->registrationPayload('dupla@example.com'))
            ->assertRedirect('/register')
            ->assertSessionHasErrors('email');

        // (A versengő beszúrás a tesztben ugyanabban a tranzakcióban fut, ezért vele együtt
        // visszagördül - élesben a másik kérés sora megmarad.)
        $this->assertDatabaseMissing('users', ['email' => 'dupla@example.com', 'name' => 'Elek']);
        $this->assertGuest();
    }

    public function test_a_double_submitted_web_onboarding_form_moves_on_instead_of_failing(): void
    {
        $user = User::factory()->withoutProfile()->create();
        $this->competingWriteBefore(Profile::class, 'creating', fn () => DB::table('profiles')->insert([
            'user_id' => $user->id,
            'gender' => 'male',
            'birthdate' => '1990-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $this->actingAs($user)
            ->post(route('onboarding.details.store'), ['name' => 'Elek', 'birthdate' => '1990-01-01', 'gender' => 'male'])
            ->assertRedirect(route('onboarding.avatar'));

        $this->assertSame(1, Profile::where('user_id', $user->id)->count());
    }

    public function test_a_double_submitted_api_onboarding_request_succeeds_instead_of_failing(): void
    {
        $user = User::factory()->withoutProfile()->create();
        $this->competingWriteBefore(Profile::class, 'creating', fn () => DB::table('profiles')->insert([
            'user_id' => $user->id,
            'gender' => 'male',
            'birthdate' => '1990-01-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $this->postJson(
            '/api/v1/onboarding/details',
            ['name' => 'Elek', 'birthdate' => '1990-01-01', 'gender' => 'male'],
            ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']],
        )->assertSuccessful();

        $this->assertSame(1, Profile::where('user_id', $user->id)->count());
    }

    public function test_a_double_submitted_appeal_leaves_a_single_pending_appeal(): void
    {
        $user = User::factory()->create();
        $report = UserReport::create([
            'reporter_id' => User::factory()->create()->id,
            'reported_user_id' => $user->id,
            'reason' => ReportReason::Spam,
        ]);
        $user->forceFill(['suspended_at' => now(), 'suspended_by_report_id' => $report->id])->save();
        $this->competingWriteBefore(UserReportAppeal::class, 'creating', fn () => DB::table('user_report_appeals')->insert([
            'user_id' => $user->id,
            'user_report_id' => $report->id,
            'message' => 'A másik fül beküldése',
            'status' => AppealStatus::Pending->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $this->actingAs($user)->post(route('appeal.store'), ['message' => 'Dupla kattintás'])->assertRedirect();

        $this->assertSame(1, UserReportAppeal::where('user_id', $user->id)->where('status', AppealStatus::Pending->value)->count());
    }

    public function test_confirming_an_email_change_while_the_address_is_being_registered_reports_it_as_taken(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'regi@example.com', 'password' => Hash::make('Jelszo123!')]);
        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/email', ['email' => 'uj@example.com', 'email_confirmation' => 'uj@example.com', 'current_password' => 'Jelszo123!']);
        $confirmationUrl = null;
        Notification::assertSentOnDemand(
            ConfirmEmailChangeNotification::class,
            function (ConfirmEmailChangeNotification $notification, array $channels, AnonymousNotifiable $notifiable) use (&$confirmationUrl): bool {
                $confirmationUrl = $notification->confirmationUrl;

                return true;
            },
        );
        $this->competingWriteBefore(User::class, 'updating', fn () => $this->insertCompetingUser('uj@example.com'));

        $this->actingAs($user)->get($confirmationUrl)
            ->assertRedirect(route('account.edit'))
            ->assertSessionHas('error', __('account.email_change_taken'));

        $this->assertSame('regi@example.com', $user->fresh()->email);
    }
}
