<?php

namespace Tests\Feature\Admin;

use App\Enums\AiUsageFeature;
use App\Models\User;
use Aws\CloudWatch\CloudWatchClient;
use Aws\Ecs\EcsClient;
use Aws\MockHandler;
use Aws\Result;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminAwsMonitoringControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('aws-monitoring.enabled', false);
    }

    public function test_a_non_admin_user_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.aws-monitoring.index'))->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.aws-monitoring.ask'), ['message' => 'Szia'])->assertForbidden();
    }

    public function test_index_shows_the_runbook_and_setup_when_monitoring_is_disabled(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.aws-monitoring.index'))
            ->assertOk()
            ->assertSee(__('aws-monitoring.setup.disabled'))
            ->assertSee(__('aws-monitoring.components.aurora.title'))
            ->assertSee('cloudwatch:GetMetricData');
    }

    public function test_index_renders_live_metrics_with_their_status(): void
    {
        config()->set('aws-monitoring.enabled', true);
        config()->set('aws-monitoring.region', 'eu-central-1');
        config()->set('aws-monitoring.ecs_cluster', 'monitoring');
        config()->set('aws-monitoring.components.web.dimensions', ['ClusterName' => 'monitoring', 'ServiceName' => 'monitoring-web']);
        config()->set('aws-monitoring.components.web.ecs_service', 'monitoring-web');

        $clientConfig = ['version' => 'latest', 'region' => 'eu-central-1', 'credentials' => ['key' => 'test', 'secret' => 'test']];
        $this->app->instance(CloudWatchClient::class, new CloudWatchClient($clientConfig + ['handler' => new MockHandler([
            new Result(['MetricDataResults' => [['Id' => 'm0', 'Values' => [40, 92.5]], ['Id' => 'm1', 'Values' => [50]]]]),
        ])]));
        $this->app->instance(EcsClient::class, new EcsClient($clientConfig + ['handler' => new MockHandler([
            new Result(['services' => [['serviceName' => 'monitoring-web', 'runningCount' => 2, 'desiredCount' => 2, 'pendingCount' => 0]]]),
        ])]));

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.aws-monitoring.index'))
            ->assertOk()
            ->assertDontSee(__('aws-monitoring.setup.disabled'))
            ->assertSee(__('aws-monitoring.status.critical'))
            ->assertSee(__('aws-monitoring.ecs_tasks', ['running' => 2, 'desired' => 2]))
            ->assertSee('class="sparkline sparkline-critical', false);
    }

    public function test_ask_answers_with_the_runbook_and_the_question_in_the_prompt(): void
    {
        config()->set('services.anthropic.api_key', 'test-key');
        Http::preventStrayRequests();
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [['type' => 'text', 'text' => 'Emeld a maximum ACU-t.']],
                'usage' => ['input_tokens' => 3000, 'output_tokens' => 80],
            ]),
        ]);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.aws-monitoring.ask'), [
                'message' => 'Bírja a dupla forgalmat?',
                'history' => [
                    ['role' => 'user', 'content' => 'Mi a helyzet?'],
                    ['role' => 'assistant', 'content' => 'Minden rendben.'],
                ],
            ])
            ->assertOk()
            ->assertJson(['reply' => 'Emeld a maximum ACU-t.']);

        Http::assertSent(fn (Request $request) => str_contains($request['system'], __('aws-monitoring.components.aurora.title', [], 'hu'))
            && str_contains($request['system'], 'nincs beállítva')
            && str_contains($request['messages'][0]['content'], 'Admin: Mi a helyzet?')
            && str_contains($request['messages'][0]['content'], 'Új kérdés: Bírja a dupla forgalmat?'));

        $this->assertDatabaseHas('ai_token_usage_logs', ['feature' => AiUsageFeature::InfraAdvisor->value]);
    }

    public function test_ask_returns_no_reply_when_the_ai_is_not_configured(): void
    {
        config()->set('services.anthropic.api_key', null);
        Http::preventStrayRequests();

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.aws-monitoring.ask'), ['message' => 'Szia'])
            ->assertOk()
            ->assertJson(['reply' => null]);
    }

    public function test_ask_validates_the_message(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->postJson(route('admin.aws-monitoring.ask'), ['message' => ''])
            ->assertJsonValidationErrors('message');
    }

    /**
     * A frissítés CloudWatch-lekérdezést indít (fizetős) - percenként legfeljebb 10.
     */
    public function test_refreshing_is_rate_limited(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (range(1, 10) as $attempt) {
            $this->actingAs($admin)->post(route('admin.aws-monitoring.refresh'))->assertRedirect();
        }

        $this->actingAs($admin)->post(route('admin.aws-monitoring.refresh'))->assertTooManyRequests();
    }
}
