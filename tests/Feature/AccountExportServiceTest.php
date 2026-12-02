<?php

namespace Tests\Feature;

use App\Contracts\SubscriptionRepository;
use App\DTOs\SubscriptionData;
use App\Enums\Gender;
use App\Models\DynamoPaymentRecord;
use App\Models\DynamoUserLike;
use App\Models\DynamoUserMatch;
use App\Models\ErrorSubscription;
use App\Models\ReportedError;
use App\Models\User;
use App\Services\AccountExportService;
use App\Services\MatchesService;
use App\Services\PaymentRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountExportServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Az export kulcsai (pl. "profil") az aktuális nyelv fordításai - a
     * tesztek a magyar kimenetet ellenőrzik, ezért a nyelvet rögzítjük, hogy
     * ne függjön a .env APP_LOCALE-jától (a CI a .env.example "en"-jével fut).
     */
    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('hu');
    }

    protected function tearDown(): void
    {
        DynamoUserMatch::all()->each(fn (DynamoUserMatch $match) => $match->delete());
        DynamoUserLike::all()->each(fn (DynamoUserLike $like) => $like->delete());
        DynamoPaymentRecord::all()->each(fn (DynamoPaymentRecord $record) => $record->delete());

        parent::tearDown();
    }

    /**
     * A writeTo() kimenetének visszaolvasása: ugyanaz a struktúra, amit a job fájlba ír.
     *
     * @return array<string, mixed>
     */
    private function export(User $user): array
    {
        $stream = fopen('php://temp', 'w+b');
        app(AccountExportService::class)->writeTo($user, $stream);
        rewind($stream);

        return json_decode(stream_get_contents($stream), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_export_includes_the_profile(): void
    {
        $user = User::factory()->create(['name' => 'Teszt Elek']);
        $user->profile->update(['gender' => Gender::Female, 'birthdate' => '1990-05-15']);

        $data = $this->export($user);

        $this->assertSame('Teszt Elek', $data['profil']['nev']);
        $this->assertSame($user->email, $data['profil']['email']);
        $this->assertSame('female', $data['profil']['neme']);
        $this->assertSame('1990-05-15', $data['profil']['szuletesi_datum']);
    }

    public function test_export_includes_payment_history(): void
    {
        $user = User::factory()->create();
        app(PaymentRecordService::class)->createPending($user->id, PaymentRecordService::TYPE_ONE_TIME);

        $data = $this->export($user);

        $this->assertCount(1, $data['fizetesi_elozmenyek']);
    }

    public function test_export_includes_matches(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        app(MatchesService::class)->createMatch($userA->id, $userB->id);

        $data = $this->export($userA);

        $this->assertCount(1, $data['matchek_es_uzenetek']);
        $this->assertSame($userB->id, $data['matchek_es_uzenetek'][0]['matchelt_felhasznalo_id']);
    }

    public function test_export_includes_the_likes_the_user_sent(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        DynamoUserLike::record($userA->id, $userB->id);
        DynamoUserLike::record($userB->id, $userA->id);

        $data = $this->export($userA);

        $this->assertCount(1, $data['leadott_lajkok']);
        $this->assertSame($userB->id, $data['leadott_lajkok'][0]['lajkolt_felhasznalo_id']);
    }

    public function test_export_only_includes_the_given_users_data(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        app(PaymentRecordService::class)->createPending($otherUser->id, PaymentRecordService::TYPE_ONE_TIME);

        $data = $this->export($user);

        $this->assertCount(0, $data['fizetesi_elozmenyek']);
    }

    public function test_export_includes_the_error_subscriptions(): void
    {
        $user = User::factory()->create();
        $error = ReportedError::create(['signature' => 'sig-export', 'route_name' => 'chat.index', 'exception_class' => 'RuntimeException', 'message' => 'm', 'file' => 'f.php', 'line' => 1, 'status' => 'RESOLVED']);
        ErrorSubscription::create(['reported_error_id' => $error->id, 'user_id' => $user->id, 'email' => $user->email, 'locale' => 'hu', 'resolution_message' => 'Javítottuk.']);
        ErrorSubscription::create(['reported_error_id' => $error->id, 'user_id' => null, 'email' => 'mas@example.com', 'locale' => 'en']);

        $data = $this->export($user);

        $this->assertSame([[
            'email' => $user->email,
            'nyelv' => 'hu',
            'oldal' => 'chat.index',
            'statusz' => 'RESOLVED',
            'javitasi_uzenet' => 'Javítottuk.',
            'letrehozva' => $data['hibaertesites_feliratkozasok'][0]['letrehozva'],
        ]], $data['hibaertesites_feliratkozasok']);
    }

    public function test_export_finds_guest_error_subscriptions_by_a_mixed_case_email(): void
    {
        $user = User::factory()->create(['email' => 'Mixed.Export@Example.com']);
        $error = ReportedError::create(['signature' => 'sig-mixed', 'route_name' => 'chat.index', 'exception_class' => 'RuntimeException', 'message' => 'm', 'file' => 'f.php', 'line' => 1, 'status' => 'OPEN']);
        $guest = app(SubscriptionRepository::class)->create(new SubscriptionData($error->id, null, 'MIXED.EXPORT@example.com', 'hu'));
        ErrorSubscription::create(['reported_error_id' => $error->id, 'user_id' => null, 'email' => 'mas@example.com', 'locale' => 'en']);

        $data = $this->export($user);

        $this->assertSame('mixed.export@example.com', $guest->email);
        $this->assertSame(['mixed.export@example.com'], array_column($data['hibaertesites_feliratkozasok'], 'email'));
    }
}
