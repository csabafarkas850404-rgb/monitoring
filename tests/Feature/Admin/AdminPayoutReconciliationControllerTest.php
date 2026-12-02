<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Stripe\BalanceTransaction;
use Stripe\Collection as StripeCollection;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Payout;
use Stripe\StripeClient;
use Tests\TestCase;

/**
 * Lásd App\Http\Controllers\Admin\AdminPayoutReconciliationController: a
 * jogosultságot a route-csoport (admin.permission:billing) adja.
 */
class AdminPayoutReconciliationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.payout-reconciliation.index'))->assertRedirect(route('login'));
    }

    public function test_a_regular_user_and_a_non_billing_admin_are_forbidden(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.payout-reconciliation.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->useradmin()->create())
            ->get(route('admin.payout-reconciliation.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->useradmin()->create())
            ->get(route('admin.payout-reconciliation.show', 'po_1'))
            ->assertForbidden();
    }

    public function test_billing_admin_and_superadmin_can_open_the_index(): void
    {
        config(['cashier.secret' => null]);

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.payout-reconciliation.index'))
            ->assertOk();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.payout-reconciliation.index'))
            ->assertOk();
    }

    public function test_the_index_does_not_call_stripe_without_a_secret_key(): void
    {
        config(['cashier.secret' => null]);
        $this->app->bind(StripeClient::class, fn () => throw new \LogicException('Stripe must not be called'));

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.payout-reconciliation.index'))
            ->assertOk()
            ->assertSee(__('admin.payout_reconciliation.stripe_not_configured'));
    }

    public function test_the_index_lists_the_payouts_with_a_next_page_link(): void
    {
        config(['cashier.secret' => 'sk_test_x']);
        $stripe = $this->fakeStripe();
        $stripe->payouts->shouldReceive('all')->once()
            ->with(['limit' => 25, 'starting_after' => 'po_cursor'])
            ->andReturn(StripeCollection::constructFrom([
                'object' => 'list',
                'has_more' => true,
                'data' => [$this->payoutData('po_listed_1'), $this->payoutData('po_listed_2')],
            ]));

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.payout-reconciliation.index', ['starting_after' => 'po_cursor']))
            ->assertOk()
            ->assertSee('po_listed_1')
            ->assertSee(route('admin.payout-reconciliation.show', 'po_listed_2'), false)
            ->assertSee(route('admin.payout-reconciliation.index', ['starting_after' => 'po_listed_2']), false);
    }

    public function test_the_index_shows_the_stripe_error_instead_of_failing(): void
    {
        config(['cashier.secret' => 'sk_test_x']);
        $stripe = $this->fakeStripe();
        $stripe->payouts->shouldReceive('all')->andThrow(ApiConnectionException::factory('network down'));

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.payout-reconciliation.index'))
            ->assertOk()
            ->assertSee('network down');
    }

    public function test_the_show_page_renders_the_reconciliation(): void
    {
        $stripe = $this->fakeStripe();
        $stripe->payouts->shouldReceive('retrieve')->with('po_shown')->andReturn(Payout::constructFrom($this->payoutData('po_shown', 9700)));
        $stripe->balanceTransactions->shouldReceive('all')->andReturn($this->pages([
            BalanceTransaction::constructFrom([
                'id' => 'txn_1', 'object' => 'balance_transaction', 'amount' => 10000, 'fee' => 300, 'net' => 9700,
                'currency' => 'huf', 'created' => 1699990000, 'description' => 'Charge', 'type' => 'charge',
                'source' => ['id' => 'ch_1', 'object' => 'charge', 'payment_intent' => 'pi_without_invoice'],
            ]),
        ]));

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.payout-reconciliation.show', 'po_shown'))
            ->assertOk()
            ->assertSee('po_shown')
            ->assertSee('pi_without_invoice')
            ->assertSee(__('admin.payout_reconciliation.discrepancy_ok'))
            ->assertSee(__('admin.payout_reconciliation.invoice_missing'))
            ->assertSee(__('admin.payout_reconciliation.unmatched_warning', ['count' => 1]));
    }

    public function test_the_show_page_flags_a_net_mismatch(): void
    {
        $stripe = $this->fakeStripe();
        $stripe->payouts->shouldReceive('retrieve')->andReturn(Payout::constructFrom($this->payoutData('po_off', 123456)));
        $stripe->balanceTransactions->shouldReceive('all')->andReturn($this->pages([]));

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.payout-reconciliation.show', 'po_off'))
            ->assertOk()
            ->assertSee(__('admin.payout_reconciliation.discrepancy_mismatch'));
    }

    public function test_an_unknown_payout_redirects_to_the_index_with_the_error(): void
    {
        $stripe = $this->fakeStripe();
        $stripe->payouts->shouldReceive('retrieve')->andThrow(InvalidRequestException::factory('No such payout: po_nope'));

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.payout-reconciliation.show', 'po_nope'))
            ->assertRedirect(route('admin.payout-reconciliation.index'))
            ->assertSessionHas('error', __('admin.payout_reconciliation.fetch_failed', ['error' => 'No such payout: po_nope']));
    }

    public function test_a_stripe_failure_while_loading_the_transactions_redirects_with_the_error(): void
    {
        $stripe = $this->fakeStripe();
        $stripe->payouts->shouldReceive('retrieve')->andReturn(Payout::constructFrom($this->payoutData('po_x')));
        $stripe->balanceTransactions->shouldReceive('all')->andThrow(ApiConnectionException::factory('timeout'));

        $this->actingAs(User::factory()->billingAdmin()->create())
            ->get(route('admin.payout-reconciliation.show', 'po_x'))
            ->assertRedirect(route('admin.payout-reconciliation.index'))
            ->assertSessionHas('error');
    }

    /**
     * @return array<string, mixed>
     */
    private function payoutData(string $id, int $amount = 5000): array
    {
        return [
            'id' => $id, 'object' => 'payout', 'amount' => $amount, 'currency' => 'huf',
            'arrival_date' => 1700000000, 'created' => 1699990000, 'status' => 'paid',
            'method' => 'standard', 'automatic' => true, 'statement_descriptor' => null, 'description' => null,
        ];
    }

    /**
     * @param  list<BalanceTransaction>  $transactions
     */
    private function pages(array $transactions): object
    {
        $page = Mockery::mock();
        $page->shouldReceive('autoPagingIterator')->andReturnUsing(function () use ($transactions) {
            yield from $transactions;
        });

        return $page;
    }

    private function fakeStripe(): object
    {
        $stripe = Mockery::mock(StripeClient::class);
        $stripe->payouts = Mockery::mock();
        $stripe->balanceTransactions = Mockery::mock();
        $this->app->bind(StripeClient::class, fn () => $stripe);

        return $stripe;
    }
}
