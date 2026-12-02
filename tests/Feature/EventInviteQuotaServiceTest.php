<?php

namespace Tests\Feature;

use App\Enums\EventInvitePlan;
use App\Exceptions\DailyEventInviteLimitReachedException;
use App\Exceptions\MonthlyEventInviteLimitReachedException;
use App\Models\User;
use App\Services\EventInviteQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Tests\TestCase;

class EventInviteQuotaServiceTest extends TestCase
{
    use RefreshDatabase;

    private EventInviteQuotaService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(EventInviteQuotaService::class);
    }

    public function test_a_free_user_gets_the_free_plan_limits(): void
    {
        $user = User::factory()->create();

        $this->assertSame(3, EventInvitePlan::forUser($user)->monthlyInviteLimit());
        $this->assertSame(1, EventInvitePlan::forUser($user)->dailyInviteLimit());
    }

    public function test_usage_counters_start_at_zero(): void
    {
        $user = User::factory()->create();

        $this->assertSame(0, $this->service->getUsage($user)['sent_today']);
        $this->assertSame(0, $this->service->getUsage($user)['sent_this_month']);
        $this->assertSame(0, $this->service->getUsage($user)['received_today']);
        $this->assertSame(0, $this->service->getUsage($user)['received_this_month']);
    }

    public function test_record_sent_invite_increments_both_daily_and_monthly_counters(): void
    {
        $user = User::factory()->create();
        $user->subscriptions()->create([
            'type' => 'event_invites',
            'stripe_id' => 'sub_test_standard',
            'stripe_status' => 'active',
            'stripe_price' => 'price_event_invite_standard_test',
            'quantity' => 1,
        ]);
        config(['services.stripe.event_invite_plans.standard' => 'price_event_invite_standard_test']);

        $this->service->recordSentInvite($user);

        $this->assertSame(1, $this->service->getUsage($user)['sent_today']);
        $this->assertSame(1, $this->service->getUsage($user)['sent_this_month']);
        $this->assertSame(0, $this->service->getUsage($user)['received_today']);
    }

    public function test_record_sent_invite_throws_and_rolls_back_when_the_daily_limit_is_reached(): void
    {
        $user = User::factory()->create(); // Free: napi 1, havi 3

        $this->service->recordSentInvite($user); // 1/1 napi - még OK

        $this->expectException(DailyEventInviteLimitReachedException::class);

        try {
            $this->service->recordSentInvite($user); // 2/1 napi - túllépi
        } finally {
            // A sikertelen próbálkozás nem fogyaszthat keretet - a
            // számlálóknak vissza kell állniuk az előző (1/1) állapotra.
            $this->assertSame(1, $this->service->getUsage($user)['sent_today']);
            $this->assertSame(1, $this->service->getUsage($user)['sent_this_month']);
        }
    }

    public function test_record_sent_invite_throws_and_rolls_back_when_the_monthly_limit_is_reached(): void
    {
        $user = User::factory()->create(); // Free: napi 1, havi 3
        Cache::put('event_invites:sent:monthly:'.$user->id.':'.now()->format('Y-m'), 3, now()->endOfMonth());

        $this->expectException(MonthlyEventInviteLimitReachedException::class);

        try {
            $this->service->recordSentInvite($user); // napi OK (1/1), havi túllépi (4/3)
        } finally {
            $this->assertSame(0, $this->service->getUsage($user)['sent_today']);
            $this->assertSame(3, $this->service->getUsage($user)['sent_this_month']);
        }
    }

    private function givePlatinumSubscription(User $user): void
    {
        $user->subscriptions()->create([
            'type' => 'event_invites',
            'stripe_id' => 'sub_test_platinum_'.$user->id,
            'stripe_status' => 'active',
            'stripe_price' => 'price_event_invite_platinum_test',
            'quantity' => 1,
        ]);
        config(['services.stripe.event_invite_plans.platinum' => 'price_event_invite_platinum_test']);
    }

    /**
     * A Platinum napi kerete (5/nap) attól függetlenül érvényesül, hogy a
     * havi kerete (100) messze nincs elérve.
     */
    public function test_platinum_enforces_the_daily_limit(): void
    {
        $user = User::factory()->create();
        $this->givePlatinumSubscription($user);

        for ($i = 0; $i < 5; $i++) {
            $this->service->recordSentInvite($user);
        }

        $this->assertSame(5, $this->service->getUsage($user)['sent_today']);

        $this->expectException(DailyEventInviteLimitReachedException::class);
        $this->service->recordSentInvite($user);
    }

    /**
     * A Platinum havi 100-as kerete NEM korlátlan - lásd
     * App\Enums\EventInvitePlan::monthlyInviteLimit() - ez a teszt a havi
     * számlálót előre a limitre állítja, hogy ne kelljen 100 valódi
     * napot/increment-et szimulálni a napi limit miatt.
     */
    public function test_platinum_enforces_the_monthly_limit(): void
    {
        $user = User::factory()->create();
        $this->givePlatinumSubscription($user);
        Cache::put('event_invites:sent:monthly:'.$user->id.':'.now()->format('Y-m'), 100, now()->endOfMonth());

        $this->expectException(MonthlyEventInviteLimitReachedException::class);
        $this->service->recordSentInvite($user);
    }

    public function test_reserve_slot_for_invite_increments_the_senders_sent_and_the_recipients_received_counters(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();

        $this->service->reserveSlotForInvite($sender, $recipient);

        $this->assertSame(1, $this->service->getUsage($sender)['sent_today']);
        $this->assertSame(1, $this->service->getUsage($sender)['sent_this_month']);
        $this->assertSame(1, $this->service->getUsage($recipient)['received_today']);
        $this->assertSame(1, $this->service->getUsage($recipient)['received_this_month']);
        $this->assertSame(0, $this->service->getUsage($sender)['received_today']);
        $this->assertSame(0, $this->service->getUsage($recipient)['sent_today']);
    }

    public function test_usage_returns_all_four_counters_of_the_user(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $this->service->reserveSlotForInvite($sender, $recipient);

        $usage = $this->service->getUsage($sender);

        $this->assertSame(['sent_today' => 1, 'sent_this_month' => 1, 'received_today' => 0, 'received_this_month' => 0], $usage);
    }

    /**
     * Ha a FOGADÓ oldala hiúsul meg (betelt a kerete), a KÜLDŐ oldalán már
     * megtörtént increment-et is vissza kell vonni - egy sikertelen
     * próbálkozás egyik félnél sem fogyaszthat keretet.
     */
    public function test_reserve_slot_for_invite_rolls_back_the_senders_counter_when_the_recipients_limit_is_reached(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create(); // Free: napi 1 kapott

        $this->service->recordReceivedInvite($recipient); // 1/1 napi kapott - betelt

        try {
            $this->service->reserveSlotForInvite($sender, $recipient);
            $this->fail('DailyEventInviteLimitReachedException-t kellett volna dobnia.');
        } catch (DailyEventInviteLimitReachedException) {
            // várt
        }

        $this->assertSame(0, $this->service->getUsage($sender)['sent_today']);
        $this->assertSame(1, $this->service->getUsage($recipient)['received_today']);
    }

    public function test_reserve_slot_for_invite_rejects_inviting_yourself(): void
    {
        $user = User::factory()->create();

        $this->expectException(InvalidArgumentException::class);

        $this->service->reserveSlotForInvite($user, $user);
    }
}
