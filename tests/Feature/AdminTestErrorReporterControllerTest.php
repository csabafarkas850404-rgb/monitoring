<?php

namespace Tests\Feature;

use App\Exceptions\ErrorReporterTestException;
use App\Models\ReportedError;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTestErrorReporterControllerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_non_admin_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.test.error-reporter.index'))->assertForbidden();
    }

    public function test_it_is_not_found_in_production(): void
    {
        $this->actingAs($this->admin());
        $this->app['env'] = 'production';

        $this->get(route('admin.test.error-reporter.index'))->assertNotFound();
    }

    public function test_the_web_trigger_records_the_error_and_shows_the_subscription_page(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.test.error-reporter.web'))
            ->assertStatus(500)
            ->assertSee(route('error-reporter.subscribe'), false);

        $this->assertDatabaseHas('reported_errors', ['exception_class' => ErrorReporterTestException::class]);
    }

    public function test_the_json_trigger_records_the_error_without_the_error_page(): void
    {
        $this->actingAs($this->admin())
            ->getJson(route('admin.test.error-reporter.json'))
            ->assertStatus(500)
            ->assertDontSee(route('error-reporter.subscribe'), false);

        $this->assertDatabaseHas('reported_errors', ['exception_class' => ErrorReporterTestException::class]);
    }

    public function test_the_index_lists_the_recorded_test_errors(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.test.error-reporter.web'));

        $this->actingAs($admin)->get(route('admin.test.error-reporter.index'))
            ->assertOk()
            ->assertSee('Teszt hiba: weboldal (HTML) kérés');

        $this->assertSame(1, ReportedError::count());
    }

    public function test_test_errors_are_excluded_from_the_automatic_fix_dispatch(): void
    {
        $this->assertContains(ErrorReporterTestException::class, config('services.github_dispatch.exclude_exception_classes'));
    }
}
