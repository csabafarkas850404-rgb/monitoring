<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Models\Monitor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class LoadTestCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_requires_an_existing_user_and_a_public_url(): void
    {
        $this->artisan('monitors:load-test')->expectsOutputToContain('--user')->assertFailed();
        $this->artisan('monitors:load-test', ['--user' => 'nobody@example.com', '--url' => 'https://example.com'])->assertFailed();
        $this->artisan('monitors:load-test', ['--user' => User::factory()->create()->id, '--url' => 'not-a-url'])->expectsOutputToContain('--url')->assertFailed();
        $this->assertSame(0, Monitor::query()->count());
    }

    public function test_it_creates_due_monitors_dispatches_them_and_cleans_up(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $other = Monitor::factory()->create(['name' => 'Real monitor']);

        // A fake queue nem futtat jobot: nincs eredmény, ezért a próba időkorláton kudarcot jelez, de a monitorok létrejönnek és kiküldésre kerülnek.
        $exit = Artisan::call('monitors:load-test', ['--user' => $user->email, '--url' => 'https://example.com/', '--monitors' => 3, '--timeout' => 0]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('4 ellenőrzés kiküldve', Artisan::output()); // a 3 próba-monitor + a már esedékes valódi monitor

        $this->assertSame(3, Monitor::query()->where('user_id', $user->id)->where('name', 'like', 'loadtest-%')->count());

        $this->artisan('monitors:load-test', ['--user' => $user->id, '--cleanup' => true])->expectsOutputToContain('3 próba-monitor törölve')->assertSuccessful();

        $this->assertSame(0, Monitor::query()->withTrashed()->where('user_id', $user->id)->count());
        $this->assertTrue($other->fresh()->exists);
    }

    public function test_it_refuses_to_run_in_production_without_force(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('monitors:load-test', ['--user' => User::factory()->create()->id, '--url' => 'https://example.com'])
            ->expectsOutputToContain('--force')
            ->assertFailed();
    }
}
