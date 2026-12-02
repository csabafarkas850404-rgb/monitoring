<?php

namespace Tests\Feature\Adversarial;

use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\ConfirmEmailChangeNotification;
use App\Services\RefreshTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IssuesApiTokens;
use Tests\TestCase;

/**
 * Elavult állapotból indított kérések (lejárt link, törölt fiók tokenje,
 * törölt partner) és idegen erőforrások: amit a szokásos útvonal nem jár be,
 * mert a felület ezeket a lépéseket nem kínálja fel.
 */
class StaleStateAndOwnershipTest extends TestCase
{
    use IssuesApiTokens, RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->accessTokenFor($user)['token']];
    }

    private function guestTicket(string $email): SupportTicket
    {
        return SupportTicket::create([
            'guest_email' => $email,
            'original_locale' => 'hu',
            'original_body' => 'Vendégként kérem a visszatérítést.',
        ]);
    }

    /**
     * A vendég jegyénél a megadott cím nincs ellenőrizve, ezért a "saját
     * jegyeim" lista csak megerősített címnél mutatja (lásd
     * User::visibleSupportTickets()). A fióktörlésnek ugyanezt a szabályt
     * kell követnie: aki a címet nem erősítette meg, annak a törlése nem
     * viheti el a cím valódi gazdájának vendég-jegyeit.
     */
    public function test_deleting_an_account_with_an_unverified_email_keeps_the_guest_tickets_of_that_address(): void
    {
        Http::fake();
        $ticket = $this->guestTicket('aldozat@example.com');
        $attacker = User::factory()->unverified()->create(['email' => 'aldozat@example.com']);

        $this->withHeaders($this->confirmedHeadersFor($attacker))
            ->deleteJson('/api/v1/account', ['acknowledge_deletion' => true])
            ->assertNoContent();

        $this->assertDatabaseHas('support_tickets', ['id' => $ticket->id]);
    }

    public function test_deleting_an_account_with_a_verified_email_removes_the_guest_tickets_of_that_address(): void
    {
        Http::fake();
        $ticket = $this->guestTicket('sajat@example.com');
        $owner = User::factory()->create(['email' => 'sajat@example.com']);

        $this->withHeaders($this->confirmedHeadersFor($owner))
            ->deleteJson('/api/v1/account', ['acknowledge_deletion' => true])
            ->assertNoContent();

        $this->assertDatabaseMissing('support_tickets', ['id' => $ticket->id]);
    }

    /**
     * A megerősítő link 60 percig él. Ha lejárt, a user ugyanarra a címre
     * kéri újra: a válasz ekkor is "elküldtük" - levélnek is mennie kell.
     */
    public function test_requesting_the_same_new_email_again_after_the_link_expired_sends_a_new_link(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'regi@example.com', 'password' => Hash::make('Jelszo123!')]);
        $request = fn () => $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->patch('/account/email', ['email' => 'uj@example.com', 'email_confirmation' => 'uj@example.com', 'current_password' => 'Jelszo123!'])
            ->assertSessionHas('success');

        $request();
        $this->travel(61)->minutes();
        $request();

        Notification::assertSentOnDemandTimes(ConfirmEmailChangeNotification::class, 2);
    }

    public function test_a_second_delete_request_with_the_same_token_is_refused_without_a_server_error(): void
    {
        Http::fake();
        $user = User::factory()->create();
        $headers = $this->confirmedHeadersFor($user);

        $this->withHeaders($headers)->deleteJson('/api/v1/account', ['acknowledge_deletion' => true])->assertNoContent();
        $this->withHeaders($headers)->deleteJson('/api/v1/account', ['acknowledge_deletion' => true])->assertUnauthorized();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function readEndpoints(): array
    {
        return [
            'account' => ['/api/v1/account'],
            'profile' => ['/api/v1/profile'],
            'discover' => ['/api/v1/discover'],
            'discover filter' => ['/api/v1/discover/filter'],
            'matches' => ['/api/v1/matches'],
            'notifications' => ['/api/v1/notifications'],
            'unread counts' => ['/api/v1/unread-counts'],
            'subscription' => ['/api/v1/subscription'],
            'support tickets' => ['/api/v1/support/tickets'],
        ];
    }

    /**
     * A törlést végző eszköz tokenje tiltólistára kerül; a user MÁSIK
     * eszközén lévő, még le nem járt access token ettől még érvényes aláírású.
     * A csak a token claimjeiből válaszoló /auth/me a lejáratig (5 perc)
     * dokumentáltan tovább válaszol (lásd /admin/docs/api), ezért nincs a
     * listában: itt az adatot olvasó végpontok szerepelnek.
     */
    #[DataProvider('readEndpoints')]
    public function test_the_access_token_of_another_device_stops_working_once_the_account_is_deleted(string $uri): void
    {
        Http::fake();
        $user = User::factory()->create();
        $otherDevice = $this->bearer($user);

        $this->withHeaders($this->confirmedHeadersFor($user))
            ->deleteJson('/api/v1/account', ['acknowledge_deletion' => true])
            ->assertNoContent();

        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->withHeaders(['User-Agent' => 'Mozilla/5.0', ...$otherDevice])->getJson($uri)->assertUnauthorized();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function actionsOnAnotherUser(): array
    {
        return [
            'like' => ['POST', '/api/v1/matches/%d', []],
            'block' => ['POST', '/api/v1/users/%d/block', []],
            'report' => ['POST', '/api/v1/users/%d/report', ['reason' => 'spam']],
            'chat list' => ['GET', '/api/v1/chat/%d/messages', []],
            'chat send' => ['POST', '/api/v1/chat/%d/messages', ['body' => 'Szia!']],
            'chat read' => ['POST', '/api/v1/chat/%d/read', []],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('actionsOnAnotherUser')]
    public function test_an_action_aimed_at_a_deleted_account_is_refused(string $method, string $uri, array $payload): void
    {
        $user = User::factory()->create();
        $deleted = User::factory()->create();
        $deleted->delete();

        $response = $this->json($method, sprintf($uri, $deleted->id), $payload, $this->bearer($user));

        $this->assertContains($response->status(), [403, 404, 422], "Váratlan státusz: {$response->status()}");
    }

    public function test_a_refresh_token_cannot_be_rotated_by_another_users_session(): void
    {
        $owner = User::factory()->create();
        $issued = app(RefreshTokenService::class)->issue($owner);
        [$familyId, $secret] = explode('.', $issued->plainTextToken);

        // Az access token "sid" claimje a family_id: aki látja, az még nem tud
        // hozzá érvényes aláírást készíteni, és a kitalált token a jogos
        // tulajdonos családját sem vonhatja vissza.
        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $familyId.'.'.$secret.'.'.str_repeat('0', 64)])
            ->assertUnauthorized();

        $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $issued->plainTextToken])->assertOk();
    }
}
