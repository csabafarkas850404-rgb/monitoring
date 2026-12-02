<?php

namespace Tests\Browser;

use App\DTOs\BillingAddressData;
use App\Models\BillingAccount;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class BillingFormTest extends DuskTestCase
{
    public function test_a_user_can_save_their_billing_details(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/billing');
            $this->acceptCookies($browser);

            $browser->type('name', 'Teszt Kft.')
                ->select('country_code', 'HU')
                ->type('post_code', '1010')
                ->type('city', 'Budapest')
                ->type('address_line', 'Nagy Lajos u. 12.')
                ->press(__('billing.save_button'))
                ->waitForText(__('billing.saved'))
                ->assertPathIs('/billing');
        });

        $this->assertDatabaseHas('billing_accounts', [
            'user_id' => $user->id,
            'name' => 'Teszt Kft.',
        ]);
        $this->assertSame('1010', BillingAccount::where('user_id', $user->id)->sole()->billing_address->postCode);
    }

    public function test_the_form_is_prefilled_with_existing_billing_details(): void
    {
        $user = $this->createCompliantUser();
        BillingAccount::create([
            'user_id' => $user->id,
            'name' => 'Meglévő Kft.',
            'billing_address' => new BillingAddressData('HU', '1010', 'Budapest', 'Régi utca 1.'),
        ]);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/billing');
            $this->acceptCookies($browser);

            $browser->assertInputValue('name', 'Meglévő Kft.')
                ->assertInputValue('city', 'Budapest');
        });
    }

    public function test_missing_required_fields_show_validation_errors(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/billing');
            $this->acceptCookies($browser);

            $browser->type('name', 'Teszt Kft.')
                ->clear('post_code')
                ->clear('city')
                ->clear('address_line')
                // A három mezőn lévő natív HTML5 `required` (lásd
                // resources/views/billing/edit.blade.php) enélkül a
                // böngésző a saját "Please fill out this field" buborékjával
                // blokkolná a submitot, még mielőtt a szerverhez érne a
                // kérés - itt viszont kifejezetten a szerveroldali Laravel-
                // validációs üzenetet akarjuk ellenőrizni.
                ->script(
                    "['post_code', 'city', 'address_line'].forEach("
                    ."function (name) { document.getElementsByName(name)[0].removeAttribute('required'); }"
                    .');'
                );

            $browser->press(__('billing.save_button'))
                ->waitForText($this->requiredFieldMessage('post_code'))
                ->assertPathIs('/billing');
        });

        $this->assertDatabaseMissing('billing_accounts', ['user_id' => $user->id]);
    }
}
