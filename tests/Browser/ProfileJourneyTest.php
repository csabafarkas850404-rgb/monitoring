<?php

namespace Tests\Browser;

use App\Models\Profile;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Egy user a saját profilját alakítja: név, fióktípus (cég/magánszemély), cégadatok és profilkép (feltöltés,
 * eltávolítás).
 */
class ProfileJourneyTest extends DuskTestCase
{
    public function test_a_user_edits_their_profile_and_invalid_input_is_rejected(): void
    {
        $user = $this->createCompliantUser(['name' => 'Régi Név']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/profile');
            $this->acceptCookies($browser);

            // Születési dátumot a profil már nem kér.
            $browser->assertMissing('input[name="birthdate"]');

            // Üres becenév: a natív required helyett a szerver-oldali szabály látszik.
            $browser->script("document.getElementById('name').removeAttribute('required');");
            $browser->clear('#name')
                ->press(__('profile.save_button'))
                ->waitForText($this->requiredFieldMessage('name', mb_strtolower(__('profile.name_label'))));
            $this->assertSame('Régi Név', $user->fresh()->name);

            // Túl hosszú becenév.
            $browser->script("document.getElementById('name').removeAttribute('maxlength');");
            $browser->type('#name', str_repeat('Ö', 300))
                ->press(__('profile.save_button'));
            // A korábbi (kötelező mező) hiba .invalid-feedback eleme a régi oldalon még
            // ott van, ezért az új oldal konkrét hibaszövegére várunk.
            $browser->waitForText($this->validationMessage('name', 'validation.max.string', ['max' => 255], mb_strtolower(__('profile.name_label'))));
            $this->assertSame('Régi Név', $user->fresh()->name);

            // Érvényes módosítás: új becenév.
            $browser->type('#name', 'Új Név')
                ->press(__('profile.save_button'))
                ->waitForText(__('profile.profile_updated'))
                ->assertSeeIn('nav', 'Új Név');

            $this->assertSame([], $this->javascriptErrors($browser));
        });

        $this->assertSame('Új Név', $user->fresh()->name);
    }

    public function test_switching_to_a_company_shows_the_company_fields_and_requires_the_company_name(): void
    {
        $user = $this->createCompliantUser(['name' => 'Cég Elek']);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/profile');
            $this->acceptCookies($browser);

            $browser->assertMissing('#company-fields')
                ->radio('account_type', 'company')
                ->waitFor('#company-fields')
                ->assertVisible('#company_name');

            // A natív required helyett a szerver-oldali szabály látszik.
            $browser->script("document.getElementById('company_name').removeAttribute('required');");
            $browser->press(__('profile.save_button'))
                ->waitFor('#company_name.is-invalid');

            $browser->type('#company_name', 'Dusk Kft.')
                ->press(__('profile.save_button'))
                ->waitForText(__('profile.profile_updated'));

            $this->assertSame([], $this->javascriptErrors($browser));
        });

        $this->assertSame('Dusk Kft.', $user->fresh()->profile->company_name);
    }

    public function test_a_non_image_file_is_rejected_and_a_photo_opens_the_cropper(): void
    {
        $user = $this->createCompliantUser();
        $user->profile->update(['avatar_path' => null]);
        $png = $this->samplePngBase64();

        $this->browse(function (Browser $browser) use ($user, $png) {
            $browser->loginAs($user)->visit('/profile');
            $this->acceptCookies($browser);

            // Nem kép: a felület hibát mutat, a profilkép nem változik.
            $this->chooseFile($browser, 'szoveg.txt', 'text/plain', base64_encode('ez nem kep'));
            $browser->waitFor('[data-avatar-error]:not(.d-none)');
            $this->assertNull($user->profile()->first()->avatar_path);

            // Valódi kép: a vágó megnyílik, a "Mégse" visszaállítja az alapállapotot.
            $browser->refresh();
            $this->chooseFile($browser, 'arc.png', 'image/png', $png);
            $browser->waitFor('[data-editor]:not(.d-none)')
                ->click('[data-cancel-avatar]')
                ->waitUntilMissing('[data-editor]:not(.d-none)');
            $this->assertNull($user->profile()->first()->avatar_path);

            $this->assertSame([], $this->javascriptErrors($browser));
        });
    }

    /**
     * Valódi S3-feltöltés (Profile::AVATAR_DISK) - lásd tests/Browser/env/local.s3.env;
     * hozzáférés nélkül (pl. CI) kimarad. A teszt a végén a felületről eltávolítja a
     * képet, így a feltöltött objektum nem marad a bucketben.
     */
    public function test_an_uploaded_photo_is_saved_shown_and_removed_from_storage(): void
    {
        if (! config('filesystems.disks.'.Profile::AVATAR_DISK.'.key')) {
            $this->markTestSkipped('Nincs S3-hozzáférés a Dusk-környezetben (tests/Browser/env/local.s3.env).');
        }

        $user = $this->createCompliantUser();
        $user->profile->update(['avatar_path' => null]);
        $png = $this->samplePngBase64();
        $path = null;

        try {
            $this->browse(function (Browser $browser) use ($user, $png, &$path) {
                $browser->loginAs($user)->visit('/profile');
                $this->acceptCookies($browser);

                $this->chooseFile($browser, 'arc.png', 'image/png', $png);
                $browser->waitFor('[data-editor]:not(.d-none)')
                    ->click('[data-save-avatar]')
                    ->waitUsing(20, 250, fn () => $user->profile()->first()->avatar_path !== null, 'A feltöltött profilkép nem mentődött.');

                $path = $user->profile()->first()->avatar_path;
                $this->assertTrue(Storage::disk(Profile::AVATAR_DISK)->exists($path));

                // Újratöltve a kép megjelenik és be is töltődik (nem törött).
                $browser->refresh()->waitFor('[data-avatar-preview]');
                $browser->waitUsing(10, 250, fn () => (bool) $browser->script("var i = document.querySelector('[data-avatar-preview]'); return i.complete && i.naturalWidth > 0;")[0], 'A feltöltött profilkép nem töltődik be.');

                // Eltávolítás a felületről: az S3-objektum is törlődik.
                $browser->scrollIntoView('[data-remove-avatar]')
                    ->press(__('profile.avatar_remove_button'))
                    ->acceptDialog()
                    ->waitForText(__('profile.avatar_removed'));

                $this->assertSame([], $this->javascriptErrors($browser));
            });

            $this->assertNull($user->profile()->first()->avatar_path);
            $this->assertFalse(Storage::disk(Profile::AVATAR_DISK)->exists($path));
        } finally {
            if ($path !== null) {
                Storage::disk(Profile::AVATAR_DISK)->delete($path);
            }
        }
    }

    private function chooseFile(Browser $browser, string $name, string $mime, string $base64): void
    {
        $browser->script(
            'var bin = atob('.json_encode($base64).'); var bytes = new Uint8Array(bin.length);'
            .'for (var i = 0; i < bin.length; i++) { bytes[i] = bin.charCodeAt(i); }'
            .'var dt = new DataTransfer(); dt.items.add(new File([bytes], '.json_encode($name).', {type: '.json_encode($mime).'}));'
            ."var input = document.querySelector('[data-file-input]'); input.files = dt.files; input.dispatchEvent(new Event('change', {bubbles: true}));"
        );
    }

    private function samplePngBase64(): string
    {
        $image = imagecreatetruecolor(300, 300);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 120, 60));
        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean());
    }
}
