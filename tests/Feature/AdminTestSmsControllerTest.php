<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class AdminTestSmsControllerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_non_admin_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.test.sms.index'))->assertForbidden();
    }

    public function test_it_is_not_found_in_production(): void
    {
        $this->actingAs($this->admin());
        $this->app['env'] = 'production';

        $this->get(route('admin.test.sms.index'))->assertNotFound();
    }

    public function test_admin_sees_the_active_driver_and_allowed_countries(): void
    {
        config(['login.sms.driver' => 'log', 'login.sms.allowed_countries' => ['HU']]);

        $this->actingAs($this->admin())->get(route('admin.test.sms.index'))
            ->assertOk()
            ->assertSee('log')
            ->assertSee('HU');
    }

    public function test_it_sends_the_test_sms_to_a_normalized_number(): void
    {
        config(['login.sms.allowed_countries' => ['HU']]);

        $this->mock(SmsSender::class, function (MockInterface $mock) {
            $mock->shouldReceive('send')->once()->with('+36301234567', \Mockery::type('string'));
        });

        $this->actingAs($this->admin())
            ->post(route('admin.test.sms.send'), ['phone' => '06 30 123 4567'])
            ->assertSessionHas('success');
    }

    public function test_it_rejects_an_invalid_number(): void
    {
        $this->mock(SmsSender::class, fn (MockInterface $mock) => $mock->shouldNotReceive('send'));

        $this->actingAs($this->admin())
            ->post(route('admin.test.sms.send'), ['phone' => '123'])
            ->assertSessionHasErrors('phone');
    }

    public function test_it_rejects_a_number_from_a_country_that_is_not_allowed(): void
    {
        config(['login.sms.allowed_countries' => ['HU']]);

        $this->mock(SmsSender::class, fn (MockInterface $mock) => $mock->shouldNotReceive('send'));

        $this->actingAs($this->admin())
            ->post(route('admin.test.sms.send'), ['phone' => '+4915112345678'])
            ->assertSessionHasErrors('phone');
    }

    public function test_it_shows_the_sender_error(): void
    {
        config(['login.sms.allowed_countries' => ['HU']]);

        $this->mock(SmsSender::class, function (MockInterface $mock) {
            $mock->shouldReceive('send')->once()->andThrow(new RuntimeException('SNS SMS-küldés sikertelen (AuthorizationError)'));
        });

        $this->actingAs($this->admin())
            ->post(route('admin.test.sms.send'), ['phone' => '+36301234567'])
            ->assertSessionHas('error');
    }

    /**
     * A környezet-ellenőrzés route-middleware (nem a konstruktorban): productionben a
     * route-lista is lefut, és vendégnek is 404 jár, nem belépési átirányítás.
     */
    public function test_in_production_the_route_list_works_and_a_guest_gets_not_found(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('route:list', ['--path' => 'admin/test'])->assertSuccessful();
        $this->get(route('admin.test.sms.index'))->assertNotFound();
    }
}
