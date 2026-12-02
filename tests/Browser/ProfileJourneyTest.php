<?php

namespace Tests\Browser;

use App\Enums\Gender;
use App\Enums\LookingFor;
use App\Models\Profile;
use App\Services\MatchesService;
use Illuminate\Support\Facades\Storage;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Egy user a saját profilját alakítja: becenév, keresett nem, profilkép
 * (feltöltés, illusztrált avatar, eltávolítás) és ezek hatása másokra.
 */
class ProfileJourneyTest extends DuskTestCase
{
    public function test_a_user_edits_their_profile_and_invalid_input_is_rejected(): void
    {
        $user = $this->createCompliantUser(['name' => 'Régi Név']);
        $user->profile->update(['gender' => Gender::Female, 'looking_for' => LookingFor::Male]);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/profile');
            $this->acceptCookies($browser);

            // A nem és a születési dátum nem módosítható.
            $browser->assertMissing('input[name="gender"]')
                ->assertMissing('input[name="birthdate"]');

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

            // Érvényes módosítás: új becenév (a keresett nem a Felfedezés szűrőjében állítható).
            $browser->type('#name', 'Új Név')
                ->press(__('profile.save_button'))
                ->waitForText(__('profile.profile_updated'))
                ->assertSeeIn('nav', 'Új Név');

            $this->assertSame([], $this->javascriptErrors($browser));
        });

        $this->assertSame('Új Név', $user->fresh()->name);
        $this->assertSame(LookingFor::Male, Profile::where('user_id', $user->id)->first()->looking_for);
    }

    public function test_a_user_chooses_an_illustrated_avatar_and_removes_it_again(): void
    {
        $user = $this->createCompliantUser();
        $user->profile->update(['gender' => Gender::Female, 'avatar_path' => null, 'illustrated_avatar_key' => null]);

        $this->browse(function (Browser $browser) use ($user) {
            $browser->loginAs($user)->visit('/profile');
            $this->acceptCookies($browser);

            // A választás csak jelölés: a Mentés gomb a kiválasztásig inaktív, és csak annak megnyomására mentődik.
            $thumb = '[data-illustrated-set]:not(.d-none) [data-illustrated-avatar]';
            $thumbSrc = $browser->script("return document.querySelector('$thumb').getAttribute('src');")[0];

            $browser->assertDisabled('[data-save-illustrated]')
                ->assertVisible('[data-avatar-placeholder]')
                ->scrollIntoView($thumb)
                ->click($thumb)
                ->assertEnabled('[data-save-illustrated]')
                ->pause(400);

            // Az előnézet azonnal a kiválasztott avatarra vált (mentés nélkül), a Mégse visszaállítja.
            $this->assertSame($thumbSrc, $browser->script("return document.querySelector('[data-avatar-preview]').getAttribute('src');")[0]);
            $this->assertNull($user->profile()->first()->illustrated_avatar_key, 'Mentés nélkül nem változhat a profilkép.');

            $browser->click('[data-cancel-illustrated]')
                ->assertMissing('[data-avatar-preview]')
                ->assertVisible('[data-avatar-placeholder]')
                ->assertDisabled('[data-save-illustrated]')
                ->click($thumb)
                ->assertEnabled('[data-save-illustrated]');

            $browser->click('[data-save-illustrated]')
                ->waitUsing(10, 250, fn () => $user->profile()->first()->illustrated_avatar_key !== null, 'Az illusztrált avatar nem mentődött.');

            // Mentés után a gomb újra inaktív (nincs függő választás).
            $browser->waitUsing(5, 100, fn () => (bool) $browser->script("return document.querySelector('[data-save-illustrated]').disabled")[0], 'A Mentés gomb nem lett újra inaktív.');

            $browser->refresh()
                ->waitFor('[data-avatar-preview]')
                ->assertVisible('[data-remove-avatar]');

            $browser->scrollIntoView('[data-remove-avatar]')
                ->press(__('profile.avatar_remove_button'))
                ->acceptDialog()
                ->waitForText(__('profile.avatar_removed'));

            $this->assertSame([], $this->javascriptErrors($browser));
        });

        $profile = $user->profile()->first();
        $this->assertNull($profile->avatar_path);
        $this->assertNull($profile->illustrated_avatar_key);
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
        $user->profile->update(['avatar_path' => null, 'illustrated_avatar_key' => null]);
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

    public function test_the_chosen_avatar_is_what_other_people_see_on_the_match_card(): void
    {
        $viewer = $this->createCompliantUser();
        $owner = $this->createCompliantUser(['name' => 'Avatáros Ági']);
        $owner->profile->update(['avatar_path' => null]);
        app(MatchesService::class)->createMatch($viewer->id, $owner->id);

        $this->browse(function (Browser $browser) use ($viewer) {
            $browser->loginAs($viewer)->visit('/matches');
            $this->acceptCookies($browser);

            // Profilkép nélkül a kezdőbetű jelenik meg, nem törött kép.
            $browser->waitFor('.match-card')->assertSeeIn('.match-card', 'Avatáros Ági');
            $broken = $browser->script("return Array.from(document.querySelectorAll('.match-card img')).filter(function (i) { return i.complete && i.naturalWidth === 0; }).length;")[0];
            $this->assertSame(0, $broken);
        });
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
