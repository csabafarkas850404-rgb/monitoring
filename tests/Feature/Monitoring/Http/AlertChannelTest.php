<?php

namespace Tests\Feature\Monitoring\Http;

use App\Domain\Monitoring\Enums\AlertChannelType;
use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Notifications\AlertChannelTestNotification;
use App\Domain\Monitoring\Notifications\AlertChannelVerificationNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AlertChannelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $channel = AlertChannel::factory()->create();

        $this->get(route('alert-channels.index'))->assertRedirect(route('login'));
        $this->post(route('alert-channels.store'), ['name' => 'x', 'address' => 'a@example.com'])->assertRedirect(route('login'));
        $this->delete(route('alert-channels.destroy', $channel))->assertRedirect(route('login'));
        $this->get(URL::signedRoute('alert-channels.verify', $channel))->assertRedirect(route('login'));
    }

    public function test_the_index_lists_only_the_users_own_channels_with_their_status(): void
    {
        $user = User::factory()->create();
        AlertChannel::factory()->for($user)->create(['name' => 'Ops team', 'config' => ['address' => 'ops@example.com']]);
        AlertChannel::factory()->for($user)->unverified()->create(['name' => 'Waiting', 'config' => ['address' => 'wait@example.com']]);
        AlertChannel::factory()->create(['name' => 'Foreign', 'config' => ['address' => 'foreign@example.com']]);

        $this->actingAs($user)->withHeader('Accept-Language', 'en')->get(route('alert-channels.index'))
            ->assertOk()
            ->assertSee('Ops team')
            ->assertSee('ops@example.com')
            ->assertSee('Awaiting verification')
            ->assertSee('Verified')
            ->assertDontSee('Foreign')
            ->assertDontSee('foreign@example.com');
    }

    public function test_the_accounts_own_address_is_verified_immediately_without_a_mail(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);

        $this->actingAs($user)->post(route('alert-channels.store'), ['name' => 'Me', 'address' => 'Owner@Example.com'])
            ->assertRedirect(route('alert-channels.index'))
            ->assertSessionHas('success');

        $channel = AlertChannel::sole();
        $this->assertTrue($channel->is_verified);
        $this->assertSame(AlertChannelType::Email, $channel->type);
        $this->assertSame('owner@example.com', $channel->config['address']);
        Notification::assertNothingSentTo(new AnonymousNotifiable);
    }

    public function test_another_address_waits_for_verification_and_gets_a_signed_link(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('alert-channels.store'), ['name' => 'Ops', 'address' => 'ops@example.com'])
            ->assertRedirect(route('alert-channels.index'));

        $channel = AlertChannel::sole();
        $this->assertFalse($channel->is_verified);
        $this->assertSame($user->id, $channel->user_id);
        Notification::assertSentOnDemand(AlertChannelVerificationNotification::class, function (AlertChannelVerificationNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($channel): bool {
            $this->assertSame('ops@example.com', $notifiable->routes['mail']);
            $this->assertStringContainsString("/alert-channels/{$channel->id}/verify", $notification->url);
            $this->assertStringContainsString('signature=', $notification->url);

            return true;
        });
    }

    public function test_the_address_is_stored_encrypted(): void
    {
        $this->actingAs(User::factory()->create())->post(route('alert-channels.store'), ['name' => 'Ops', 'address' => 'secret.ops@example.com']);

        $raw = (string) DB::table('alert_channels')->value('config');

        $this->assertStringNotContainsString('secret.ops', $raw);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'missing name' => [['name' => '', 'address' => 'a@example.com'], 'name'],
            'missing address' => [['name' => 'x', 'address' => ''], 'address'],
            'not an email' => [['name' => 'x', 'address' => 'not-an-email'], 'address'],
            'name too long' => [['name' => str_repeat('a', 101), 'address' => 'a@example.com'], 'name'],
        ];
    }

    /**
     * @param  array<string, string>  $input
     */
    #[DataProvider('invalidInput')]
    public function test_it_rejects_invalid_input(array $input, string $field): void
    {
        $this->actingAs(User::factory()->create())->post(route('alert-channels.store'), $input)->assertSessionHasErrors($field);

        $this->assertDatabaseCount('alert_channels', 0);
    }

    public function test_the_same_address_cannot_be_added_twice_but_another_user_may_use_it(): void
    {
        $user = User::factory()->create();
        AlertChannel::factory()->for($user)->create(['config' => ['address' => 'ops@example.com']]);

        $this->actingAs($user)->post(route('alert-channels.store'), ['name' => 'Again', 'address' => 'OPS@example.com'])->assertSessionHasErrors('address');
        $this->actingAs(User::factory()->create())->post(route('alert-channels.store'), ['name' => 'Theirs', 'address' => 'ops@example.com'])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('alert_channels', 2);
    }

    public function test_the_owner_verifies_through_the_signed_link(): void
    {
        $user = User::factory()->create();
        $channel = AlertChannel::factory()->for($user)->unverified()->create();

        $this->actingAs($user)->get(URL::temporarySignedRoute('alert-channels.verify', now()->addDay(), ['channel' => $channel->id]))
            ->assertRedirect(route('alert-channels.index'))
            ->assertSessionHas('success');

        $this->assertTrue($channel->fresh()->is_verified);
    }

    public function test_verification_needs_a_valid_unexpired_signature_and_the_owner(): void
    {
        $owner = User::factory()->create();
        $channel = AlertChannel::factory()->for($owner)->unverified()->create();

        $this->actingAs($owner)->get(route('alert-channels.verify', $channel))->assertForbidden();
        $this->actingAs($owner)->get(URL::temporarySignedRoute('alert-channels.verify', now()->subMinute(), ['channel' => $channel->id]))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(URL::signedRoute('alert-channels.verify', $channel))->assertForbidden();

        $this->assertFalse($channel->fresh()->is_verified);
    }

    public function test_the_test_message_goes_only_to_verified_channels(): void
    {
        $user = User::factory()->create();
        $verified = AlertChannel::factory()->for($user)->create(['config' => ['address' => 'ops@example.com']]);
        $pending = AlertChannel::factory()->for($user)->unverified()->create(['config' => ['address' => 'wait@example.com']]);

        $this->actingAs($user)->post(route('alert-channels.test', $verified))->assertRedirect()->assertSessionHas('success');
        $this->actingAs($user)->post(route('alert-channels.test', $pending))->assertRedirect()->assertSessionHas('error');

        Notification::assertSentOnDemandTimes(AlertChannelTestNotification::class, 1);
        Notification::assertSentOnDemand(AlertChannelTestNotification::class, fn ($n, $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'ops@example.com');
    }

    public function test_the_verification_mail_can_be_resent_only_while_pending(): void
    {
        $user = User::factory()->create();
        $pending = AlertChannel::factory()->for($user)->unverified()->create();
        $verified = AlertChannel::factory()->for($user)->create();

        $this->actingAs($user)->post(route('alert-channels.resend', $pending))->assertRedirect()->assertSessionHas('success');
        $this->actingAs($user)->post(route('alert-channels.resend', $verified))->assertRedirect()->assertSessionHas('success');

        Notification::assertSentOnDemandTimes(AlertChannelVerificationNotification::class, 1);
    }

    public function test_deleting_a_channel_detaches_it_from_monitors(): void
    {
        $user = User::factory()->create();
        $channel = AlertChannel::factory()->for($user)->create();
        $monitor = Monitor::factory()->for($user)->create();
        $monitor->alertChannels()->attach($channel);

        $this->actingAs($user)->delete(route('alert-channels.destroy', $channel))->assertRedirect(route('alert-channels.index'));

        $this->assertModelMissing($channel);
        $this->assertDatabaseCount('monitor_alert_channel', 0);
        $this->assertModelExists($monitor);
    }

    public function test_another_users_channel_is_forbidden_on_every_action(): void
    {
        $channel = AlertChannel::factory()->unverified()->create();
        $stranger = User::factory()->create();

        $this->actingAs($stranger);
        $this->delete(route('alert-channels.destroy', $channel))->assertForbidden();
        $this->post(route('alert-channels.test', $channel))->assertForbidden();
        $this->post(route('alert-channels.resend', $channel))->assertForbidden();

        $this->assertModelExists($channel);
        Notification::assertNothingSentTo(new AnonymousNotifiable);
    }
}
