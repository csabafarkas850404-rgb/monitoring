<?php

namespace Tests\Browser;

use App\Services\PaymentRecordService;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * A fizetési rekord id-je (App\Support\SortableId) "#"-et tartalmaz, ezért az
 * URL-ekben kódolni kell (a route() helper is ezt teszi).
 *
 * A Stripe-ról visszatérő oldalak (success/cancel), egy fizetési előzmény
 * részletei és az elállási oldal. A Stripe Checkout maga nem tesztelhető
 * innen - a fizetési rekordot a teszt a PaymentRecordService-szel hozza létre
 * (DynamoDB "_dusk" tábla, lásd DuskTestCase).
 */
class PaymentPagesTest extends DuskTestCase
{
    public function test_the_success_page_shows_the_confirmation(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/payment/success');
            $this->acceptCookies($browser);

            $browser->assertSee(__('payment.success_title'))
                ->assertSee(__('payment.success_message'))
                ->assertSeeLink(__('payment.back'));
        });
    }

    /**
     * A csomag kiválasztása nem indít fizetést: a "Fizetés indítása" szekció inaktív, amíg nincs
     * csomag kiválasztva, és a gombja a kérés checkbox-ának kipipálásáig letiltott. A Stripe-ra
     * átirányító beküldést a teszt nem indítja el.
     */
    public function test_the_checkout_section_activates_after_choosing_a_plan_and_ticking_the_consent(): void
    {
        // Az elállási joggal rendelkező (EU) usernek jelenik meg a kérés checkbox-a.
        $user = $this->createCompliantUser(['default_country_code' => 'HU']);
        $submitIsDisabled = fn (Browser $browser): bool => (bool) $browser->script("return document.querySelector('#checkout-subscription [data-checkout-submit]').disabled")[0];

        $this->browse(function (Browser $browser) use ($user, $submitIsDisabled) {
            $browser->loginAs($user)->visit('/payment');
            $this->acceptCookies($browser);

            $browser->waitForText(__('payment.checkout.pick_plan_hint'))
                ->assertDontSee(__('payment.checkout.consent_checkbox', ['days' => 14]));

            $browser->click('label[for="plan-subscription-standard"]')
                ->waitForText(__('payment.checkout.consent_checkbox', ['days' => 14]))
                ->assertDontSee(__('payment.checkout.pick_plan_hint'));
            $this->assertTrue($submitIsDisabled($browser));

            $browser->check('#checkout-subscription-consent');
            $this->assertFalse($submitIsDisabled($browser));

            // Másik csomagra váltva a kérést újra meg kell erősíteni.
            $browser->click('label[for="plan-subscription-premium"]');
            $this->assertTrue($submitIsDisabled($browser));
        });
    }

    public function test_a_payment_history_item_shows_its_details(): void
    {
        $user = $this->createCompliantUser();
        $record = app(PaymentRecordService::class)->log($user->id, 'subscription', 'succeeded', ['amount' => 1990, 'currency' => 'huf']);

        $this->browse(function (Browser $browser) use ($user, $record) {
            $browser->loginAs($user)->visit('/payment/history/'.rawurlencode($record->id));
            $this->acceptCookies($browser);

            $browser->waitForText(__('payment.details.title'))
                ->assertSee(__('payment.status_labels.succeeded'))
                ->assertSeeLink(__('payment.back_to_history'));
        });
    }

    public function test_another_users_payment_history_item_is_not_found(): void
    {
        $owner = $this->createCompliantUser();
        $user = $this->createCompliantUser();
        $record = app(PaymentRecordService::class)->log($owner->id, 'subscription', 'succeeded');

        $this->browse(function (Browser $browser) use ($user, $record) {
            $browser->loginAs($user)->visit('/payment/history/'.rawurlencode($record->id))
                ->assertSee('404');
        });
    }

    public function test_cancelling_the_checkout_cancels_the_pending_record_and_returns_to_the_plans(): void
    {
        $user = $this->createCompliantUser();
        $record = app(PaymentRecordService::class)->createPending($user->id, 'subscription');

        $this->browse(function (Browser $browser) use ($user, $record) {
            $browser->loginAs($user)->visit('/payment/cancel?payment_record_id='.rawurlencode($record->id));
            $this->acceptCookies($browser);

            $browser->waitForLocation('/payment')
                ->waitForText(__('payment.checkout_cancelled'));
        });

        $this->assertSame('canceled', app(PaymentRecordService::class)->findForUser($user->id, $record->id)->status);
    }

    public function test_the_withdrawal_page_redirects_back_without_an_eligible_subscription(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/subscription/withdrawal');
            $this->acceptCookies($browser);

            $browser->waitForLocation('/subscription')
                ->waitForText(__('subscription.withdrawal_not_available'));
        });
    }
}
