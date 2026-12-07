<?php

namespace Tests\Feature\Monitoring;

use App\Domain\Monitoring\Models\AlertChannel;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Models\StatusPage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MonitoringPoliciesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{class-string<Model>}>
     */
    public static function ownedModels(): array
    {
        return [
            'monitor' => [Monitor::class],
            'alert channel' => [AlertChannel::class],
            'status page' => [StatusPage::class],
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    #[DataProvider('ownedModels')]
    public function test_the_owner_can_view_update_and_delete(string $modelClass): void
    {
        $owner = User::factory()->create();
        $model = $modelClass::factory()->for($owner)->create();

        foreach (['view', 'update', 'delete'] as $ability) {
            $this->assertTrue(Gate::forUser($owner)->allows($ability, $model), "{$modelClass}::{$ability}");
        }
        $this->assertTrue(Gate::forUser($owner)->allows('viewAny', $modelClass));
        $this->assertTrue(Gate::forUser($owner)->allows('create', $modelClass));
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    #[DataProvider('ownedModels')]
    public function test_another_user_is_denied_with_403(string $modelClass): void
    {
        $model = $modelClass::factory()->create();
        $stranger = User::factory()->create();

        foreach (['view', 'update', 'delete'] as $ability) {
            $response = Gate::forUser($stranger)->inspect($ability, $model);

            $this->assertTrue($response->denied(), "{$modelClass}::{$ability}");
        }

        $this->expectException(AuthorizationException::class);
        Gate::forUser($stranger)->authorize('view', $model);
    }
}
