<?php

namespace Tests\Browser;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class AccountDeletionTest extends DuskTestCase
{
    /**
     * A törléshez nincs közbenső jelszó-megerősítő oldal (lásd a
     * routes/web.php account.destroy megjegyzését): a megerősítő ablak
     * jelölőnégyzete után a törlés azonnal lefut.
     */
    public function test_a_user_can_delete_their_account_after_confirming(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/account');
            $this->acceptCookies($browser);

            // A "Fiók törlése" gomb egy Bootstrap modált nyit (lásd
            // resources/views/account/edit.blade.php #delete-account-modal),
            // a tényleges törlés a modál saját submit gombjával indul.
            $this->submitDeleteModal($browser);

            $browser->waitForLocation('/login')
                ->assertGuest();
        });

        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    private function submitDeleteModal(Browser $browser): void
    {
        $this->openDeleteModal($browser)
            ->within('#delete-account-modal', function (Browser $modal) {
                // A törléshez a megerősítő jelölőnégyzet is kell (acknowledge_deletion).
                $modal->assertSee(__('account.delete_confirm'))
                    ->check('acknowledge_deletion')
                    ->click('.modal-footer button[type="submit"]');
            });
    }

    public function test_dismissing_the_confirmation_keeps_the_account(): void
    {
        $user = $this->createCompliantUser();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/account');
            $this->acceptCookies($browser);

            $this->openDeleteModal($browser)
                ->within('#delete-account-modal', function (Browser $modal) {
                    $modal->press(__('account.delete_cancel_button'));
                })
                ->waitUntilMissing('#delete-account-modal.show')
                ->assertPathIs('/account')
                ->assertAuthenticatedAs($user);
        });

        $this->assertDatabaseHas('users', ['id' => $user->id, 'deleted_at' => null]);
    }

    /**
     * A "Fiók törlése" gomb egy Bootstrap modált nyit (#delete-account-modal).
     * A gomb az oldal alján, a látható terület szélén van, ezért előbb
     * odagörgetünk; utána a Bootstrap saját "shown.bs.modal" eseményét várjuk
     * meg - a beúszó animáció alatt a modál a bezárást figyelmen kívül hagyja,
     * a szöveg láthatósága ezért nem elég jel.
     */
    private function openDeleteModal(Browser $browser): Browser
    {
        // A jelzőt minden nyitás előtt visszaállítjuk: Turbo Drive alatt a
        // window egy navigáción (pl. a jelszó-megerősítés után) túl is él.
        $browser->script(
            "window.deleteModalShown = false; document.getElementById('delete-account-modal').addEventListener('shown.bs.modal', function () { window.deleteModalShown = true; }, { once: true });"
        );

        return $browser->scrollIntoView('[data-bs-target="#delete-account-modal"]')
            ->click('[data-bs-target="#delete-account-modal"]')
            ->waitUntil('window.deleteModalShown === true');
    }
}
