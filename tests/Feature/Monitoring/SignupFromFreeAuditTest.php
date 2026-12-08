<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Http\Controllers\PublicToolController;
use App\Domain\Monitoring\Jobs\RunMonitorAuditJob;
use App\Domain\Monitoring\Jobs\RunMonitorCheckJob;
use App\Domain\Monitoring\Models\Monitor;
use App\Enums\SubscriptionPlan;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\Monitoring\GivesPlans;
use Tests\TestCase;

class SignupFromFreeAuditTest extends TestCase
{
    use GivesPlans, RefreshDatabase;

    private function register(User $user, ?string $url): void
    {
        $this->withSession($url === null ? [] : [PublicToolController::SESSION_KEY => $url])->get('/faq');
        event(new Registered($user));
    }

    public function test_the_audited_address_becomes_a_monitor_on_registration(): void
    {
        Queue::fake();
        $user = $this->userOn(SubscriptionPlan::Free);

        $this->register($user, 'https://example.com/shop');

        $monitor = Monitor::sole();
        $this->assertSame($user->id, $monitor->user_id);
        $this->assertSame('example.com', $monitor->name);
        $this->assertSame('https://example.com/shop', $monitor->url);
        $this->assertSame(300, $monitor->check_interval_seconds);
        Queue::assertPushedOn('checks', RunMonitorCheckJob::class);
        Queue::assertPushedOn('checks', RunMonitorAuditJob::class);
        $this->assertNull(session(PublicToolController::SESSION_KEY));
        $this->assertStringContainsString('example.com', (string) session('success'));
    }

    public function test_nothing_happens_without_an_audited_address_or_with_an_unsafe_one(): void
    {
        Queue::fake();

        $this->register($this->userOn(SubscriptionPlan::Free), null);
        $this->register($this->userOn(SubscriptionPlan::Free), 'ftp://example.com/');
        $this->register($this->userOn(SubscriptionPlan::Free), 'not a url');

        $this->assertDatabaseCount('monitors', 0);
    }

    public function test_the_plan_limit_and_duplicates_are_respected(): void
    {
        Queue::fake();
        $user = $this->userOn(SubscriptionPlan::Free);
        Monitor::factory()->for($user)->count(2)->create();

        $this->register($user, 'https://example.com/');
        $this->assertSame(2, Monitor::where('user_id', $user->id)->count());

        $other = $this->userOn(SubscriptionPlan::Standard);
        Monitor::factory()->for($other)->create(['url' => 'https://example.com/']);
        $this->register($other, 'https://example.com/');
        $this->assertSame(1, Monitor::where('user_id', $other->id)->count());
    }
}
