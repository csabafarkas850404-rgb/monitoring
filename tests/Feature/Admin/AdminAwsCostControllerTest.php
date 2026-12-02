<?php

namespace Tests\Feature\Admin;

use App\Models\DailyStat;
use App\Models\User;
use App\Services\LocalizedPriceService;
use Aws\CommandInterface;
use Aws\CostExplorer\CostExplorerClient;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Number;
use Tests\TestCase;

class AdminAwsCostControllerTest extends TestCase
{
    use RefreshDatabase;

    private MockHandler $costMock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-10-15 12:00:00'));

        config()->set('aws-cost.enabled', true);
        config()->set('aws-cost.region', 'us-east-1');
        config()->set('aws-cost.tag_key', null);
        config()->set('aws-cost.tag_value', null);

        $this->costMock = new MockHandler;
        $this->app->instance(CostExplorerClient::class, new CostExplorerClient([
            'version' => 'latest',
            'region' => 'us-east-1',
            'credentials' => ['key' => 'test', 'secret' => 'test'],
            'handler' => $this->costMock,
        ]));
    }

    /**
     * @param  array<string, string>  $amountsByService
     */
    private function costResult(array $amountsByService): Result
    {
        $groups = [];

        foreach ($amountsByService as $service => $amount) {
            $groups[] = ['Keys' => [$service], 'Metrics' => ['UnblendedCost' => ['Amount' => $amount, 'Unit' => 'USD']]];
        }

        return new Result(['ResultsByTime' => [['TimePeriod' => ['Start' => '2026-09-01', 'End' => '2026-10-01'], 'Total' => [], 'Groups' => $groups, 'Estimated' => false]]]);
    }

    private function accessDenied(): callable
    {
        return fn (CommandInterface $command) => new AwsException('raw', $command, ['code' => 'AccessDeniedException', 'message' => 'not authorized']);
    }

    /**
     * A gomb markupja: az oldal admin-leíró kártyája (docs oldal) ugyanezeket a
     * feliratokat szövegesen is tartalmazza, ezért a puszta felirat nem elég.
     */
    private function buttonMarkup(string $label): string
    {
        return '<i class="bi bi-cloud-arrow-down"></i> '.e($label);
    }

    private function billingAdmin(): User
    {
        return User::factory()->billingAdmin()->create();
    }

    public function test_only_billing_permission_users_can_open_it(): void
    {
        foreach ([User::factory()->create(), User::factory()->useradmin()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.aws-cost.index'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.aws-cost.refresh'))->assertForbidden();
        }

        $this->assertCount(0, $this->costMock);
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.aws-cost.index'))->assertRedirect(route('login'));
        $this->post(route('admin.aws-cost.refresh'))->assertRedirect(route('login'));
    }

    public function test_opening_the_page_never_calls_aws(): void
    {
        // A mock sora üres: ha az oldal megnyitása AWS-t hívna, a lekérdezés
        // hibára futna, és a hibaüzenet megjelenne.
        foreach ([$this->billingAdmin(), User::factory()->admin()->create()] as $admin) {
            foreach (['2026-09', '2026-10', 'garbage', null] as $month) {
                $this->actingAs($admin)
                    ->get(route('admin.aws-cost.index', array_filter(['month' => $month])))
                    ->assertOk()
                    ->assertSee(__('aws-cost.not_fetched'))
                    ->assertDontSee('Mock queue is empty');
            }
        }

        $this->assertCount(0, $this->costMock);
    }

    public function test_the_fetch_button_shows_the_cost_and_asks_for_confirmation(): void
    {
        $this->actingAs($this->billingAdmin())
            ->get(route('admin.aws-cost.index', ['month' => '2026-09']))
            ->assertOk()
            ->assertSee('action="'.route('admin.aws-cost.refresh').'"', false)
            ->assertSee($this->buttonMarkup(__('aws-cost.fetch_button')), false)
            ->assertSee(__('aws-cost.paid_note'))
            ->assertSee('onsubmit="return confirm(', false);
    }

    public function test_it_shows_the_setup_and_still_the_revenue_when_the_query_is_disabled(): void
    {
        config()->set('aws-cost.enabled', false);

        DailyStat::create([
            'date' => '2026-09-10',
            'payments_by_currency' => ['HUF' => ['count' => 2, 'unique_users' => 2, 'volume' => 1500000]],
        ]);

        $this->actingAs($this->billingAdmin())
            ->get(route('admin.aws-cost.index', ['month' => '2026-09']))
            ->assertOk()
            ->assertSee(__('aws-cost.setup.disabled'))
            ->assertSee('AWS_COST_EXPLORER_ENABLED=true')
            ->assertSee('ce:GetCostAndUsage')
            ->assertDontSee('action="'.route('admin.aws-cost.refresh').'"', false)
            ->assertSee(app(LocalizedPriceService::class)->formatAmount(1500000, 'HUF'));

        $this->assertCount(0, $this->costMock);
    }

    public function test_a_disabled_query_cannot_be_started_and_makes_no_request(): void
    {
        config()->set('aws-cost.enabled', false);

        $this->actingAs($this->billingAdmin())
            ->post(route('admin.aws-cost.refresh'), ['month' => '2026-09'])
            ->assertRedirect(route('admin.aws-cost.index', ['month' => '2026-09']))
            ->assertSessionHas('error', __('aws-cost.setup.disabled'));

        $this->assertCount(0, $this->costMock);
    }

    public function test_pressing_the_button_fetches_and_stores_the_cost_next_to_the_gross_revenue_of_the_month(): void
    {
        DailyStat::create([
            'date' => '2026-09-10',
            'payments_by_currency' => [
                'HUF' => ['count' => 3, 'unique_users' => 3, 'volume' => 1500000],
                'EUR' => ['count' => 1, 'unique_users' => 1, 'volume' => 2000],
            ],
        ]);
        DailyStat::create([
            'date' => '2026-09-20',
            'payments_by_currency' => ['HUF' => ['count' => 1, 'unique_users' => 1, 'volume' => 500000]],
        ]);
        // Másik hónap: nem szabad belekerülnie.
        DailyStat::create([
            'date' => '2026-10-02',
            'payments_by_currency' => ['HUF' => ['count' => 9, 'unique_users' => 9, 'volume' => 777777700]],
        ]);

        $this->costMock->append($this->costResult(['Amazon Aurora' => '30.0', 'Amazon DynamoDB' => '10.0']));

        $admin = $this->billingAdmin();

        $this->actingAs($admin)
            ->post(route('admin.aws-cost.refresh'), ['month' => '2026-09'])
            ->assertRedirect(route('admin.aws-cost.index', ['month' => '2026-09']))
            ->assertSessionHas('success');

        $prices = app(LocalizedPriceService::class);

        $this->actingAs($admin)
            ->get(route('admin.aws-cost.index', ['month' => '2026-09']))
            ->assertOk()
            ->assertDontSee(__('aws-cost.setup.disabled'))
            ->assertSee('Amazon Aurora')
            ->assertSee('Amazon DynamoDB')
            ->assertSee(Number::currency(40.0, 'USD', app()->getLocale()))
            ->assertSee($this->buttonMarkup(__('aws-cost.refresh_button')), false)
            ->assertDontSee(__('aws-cost.not_fetched'))
            ->assertSee($prices->formatAmount(2000000, 'HUF'))
            ->assertSee($prices->formatAmount(2000, 'EUR'))
            ->assertSee(__('aws-cost.revenue_payments', ['count' => 4]))
            ->assertDontSee($prices->formatAmount(777777700, 'HUF'))
            ->assertDontSee(__('aws-cost.estimated_hint'))
            ->assertSee('value="2026-09" selected', false);

        // A további megtekintések az eltárolt értéket mutatják, AWS-hívás nélkül.
        $this->actingAs($admin)->get(route('admin.aws-cost.index', ['month' => '2026-09']))->assertOk()->assertSee('Amazon Aurora');
        $this->assertCount(0, $this->costMock);
    }

    public function test_pressing_the_button_again_replaces_the_stored_cost(): void
    {
        $admin = $this->billingAdmin();

        $this->costMock->append($this->costResult(['Amazon S3' => '5.0']));
        $this->actingAs($admin)->post(route('admin.aws-cost.refresh'), ['month' => '2026-09']);

        $this->costMock->append($this->costResult(['Amazon SES' => '2.0']));
        $this->actingAs($admin)->post(route('admin.aws-cost.refresh'), ['month' => '2026-09']);

        $this->actingAs($admin)->get(route('admin.aws-cost.index', ['month' => '2026-09']))
            ->assertSee('Amazon SES')
            ->assertDontSee('Amazon S3');
    }

    public function test_the_current_month_is_marked_as_estimated(): void
    {
        $admin = $this->billingAdmin();

        $this->costMock->append($this->costResult(['Amazon S3' => '1.5']));
        $this->actingAs($admin)->post(route('admin.aws-cost.refresh'), ['month' => '2026-10']);

        $this->actingAs($admin)
            ->get(route('admin.aws-cost.index'))
            ->assertOk()
            ->assertSee('Amazon S3')
            ->assertSee(__('aws-cost.estimated_hint'));
    }

    public function test_an_unknown_month_falls_back_to_the_current_month(): void
    {
        $admin = $this->billingAdmin();

        $this->actingAs($admin)
            ->get(route('admin.aws-cost.index', ['month' => '1999-01']))
            ->assertOk()
            ->assertSee('value="2026-10" selected', false);

        $this->costMock->append($this->costResult(['Amazon S3' => '1.0']));

        $this->actingAs($admin)
            ->post(route('admin.aws-cost.refresh'), ['month' => '1999-01'])
            ->assertRedirect(route('admin.aws-cost.index', ['month' => '2026-10']));
    }

    public function test_a_failed_fetch_is_reported_with_the_aws_error(): void
    {
        $this->costMock->append($this->accessDenied());

        $this->actingAs($this->billingAdmin())
            ->post(route('admin.aws-cost.refresh'), ['month' => '2026-09'])
            ->assertRedirect(route('admin.aws-cost.index', ['month' => '2026-09']))
            ->assertSessionHas('error', __('aws-cost.setup.error', ['error' => 'AccessDeniedException: not authorized']));
    }

    public function test_a_failed_fetch_keeps_the_previously_stored_cost_and_shows_the_setup_help(): void
    {
        $admin = $this->billingAdmin();

        $this->costMock->append($this->costResult(['Amazon S3' => '5.0']));
        $this->actingAs($admin)->post(route('admin.aws-cost.refresh'), ['month' => '2026-09']);

        $this->costMock->append($this->accessDenied());

        $this->actingAs($admin)
            ->followingRedirects()
            ->post(route('admin.aws-cost.refresh'), ['month' => '2026-09'])
            ->assertOk()
            ->assertSee('Amazon S3')
            ->assertSee(__('aws-cost.setup.error', ['error' => 'AccessDeniedException: not authorized']))
            ->assertSee('AWS_COST_EXPLORER_ENABLED=true');
    }
}
