<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\IllustratedAvatar;
use App\Enums\LookingFor;
use App\Models\Profile;
use App\Models\User;
use App\Services\AvatarService;
use App\Services\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get('/profile')->assertRedirect(route('login'));
    }

    public function test_edit_renders_for_a_user_with_an_incomplete_profile(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->actingAs($user)->get('/profile')->assertOk();
    }

    /**
     * A /profile eredetileg csak a kötelező onboarding-lépés volt (lásd
     * EnsureProfileIsComplete) és kész profilnál visszairányított a
     * /account-ra - mostantól önálló, mindig elérhető oldal marad a
     * profilkép és a név/nem kezelésére, kész profilnál sem irányít el.
     */
    public function test_edit_renders_normally_even_when_the_profile_is_already_complete(): void
    {
        $user = User::factory()->create();
        $user->profile()->updateOrCreate([], ['gender' => Gender::Male]);

        $this->actingAs($user)->get('/profile')->assertOk();
    }

    public function test_update_saves_the_name_and_gender(): void
    {
        $user = User::factory()->withoutProfile()->create(['name' => 'Régi Név']);

        $response = $this->actingAs($user)->withSession([Profile::SESSION_BIRTHDATE_KEY => '2000-01-15'])->patch('/profile', [
            'name' => 'Új Név',
            'gender' => Gender::Female->value,
        ]);

        $response->assertRedirect(route('profile.edit'));
        $this->assertSame('Új Név', $user->fresh()->name);
        $this->assertSame(Gender::Female, $user->fresh()->profile->gender);
    }

    public function test_edit_shows_the_birthdate_still_pending_in_the_session(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->actingAs($user)
            ->withSession([Profile::SESSION_BIRTHDATE_KEY => '2000-01-15'])
            ->get('/profile')
            ->assertOk()
            ->assertSee('2000.01.15.')
            ->assertDontSee('name="birthdate"', false);
    }

    /**
     * Ha a regisztrációkor megadott dátum sehol sincs meg (pl. a session
     * lejárt a profil első mentése előtt), itt kell bekérni - különben a
     * user sosem tudná megadni.
     */
    public function test_update_requires_and_saves_the_birthdate_when_it_is_missing_everywhere(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->actingAs($user)->get('/profile')->assertSee('name="birthdate"', false);

        $this->actingAs($user)->patch('/profile', [
            'name' => $user->name,
            'gender' => Gender::Male->value,
        ])->assertSessionHasErrors('birthdate');

        $this->actingAs($user)->patch('/profile', [
            'name' => $user->name,
            'gender' => Gender::Male->value,
            'birthdate' => now()->subYears(User::MINIMUM_AGE_YEARS - 1)->toDateString(),
        ])->assertSessionHasErrors('birthdate');

        $this->actingAs($user)->patch('/profile', [
            'name' => $user->name,
            'gender' => Gender::Male->value,
            'birthdate' => '1990-05-20',
        ])->assertRedirect(route('profile.edit'));

        $this->assertSame('1990-05-20', $user->fresh()->profile->birthdate->toDateString());
    }

    /**
     * A "kit keresel" a Felfedezés szűrőjének része (lásd
     * DiscoverControllerTest), a profil-oldal mentése nem írja át - és nem
     * is törli.
     */
    public function test_update_leaves_the_looking_for_preference_untouched(): void
    {
        $user = User::factory()->create();
        $user->profile()->update(['gender' => Gender::Male, 'looking_for' => LookingFor::Male]);

        $this->actingAs($user)->patch('/profile', [
            'name' => $user->name,
            'looking_for' => LookingFor::Female->value,
        ])->assertRedirect(route('profile.edit'));

        $this->assertSame(LookingFor::Male, $user->fresh()->profile->looking_for);
    }

    public function test_the_profile_form_has_no_looking_for_field(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')->assertOk()->assertDontSee('name="looking_for"', false);
    }

    public function test_update_requires_a_name(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $response = $this->actingAs($user)->patch('/profile', [
            'name' => '',
            'gender' => Gender::Male->value,
        ]);

        $response->assertSessionHasErrors('name');
    }

    /**
     * A nem a születési dátumhoz hasonlóan csak egyszer, az onboarding
     * során állítható be - utána a name szerkeszthető marad, de a gender
     * mezőt a controller figyelmen kívül hagyja, még ha a request
     * tartalmaz is (esetleg preparált) gender értéket.
     */
    public function test_update_does_not_change_an_already_set_gender(): void
    {
        $user = User::factory()->create();
        $user->profile()->update(['gender' => Gender::Male]);

        $response = $this->actingAs($user)->patch('/profile', [
            'name' => 'Új Név',
            'gender' => Gender::Female->value,
        ]);

        $response->assertRedirect(route('profile.edit'));
        $this->assertSame('Új Név', $user->fresh()->name);
        $this->assertSame(Gender::Male, $user->fresh()->profile->gender);
    }

    public function test_update_does_not_require_gender_once_it_is_already_set(): void
    {
        $user = User::factory()->create();
        $user->profile()->update(['gender' => Gender::Male]);

        $response = $this->actingAs($user)->patch('/profile', ['name' => 'Új Név']);

        $response->assertSessionDoesntHaveErrors('gender');
        $this->assertSame('Új Név', $user->fresh()->name);
    }

    public function test_edit_page_shows_the_gender_as_readonly_once_it_is_set(): void
    {
        $user = User::factory()->create();
        $user->profile()->update(['gender' => Gender::Female]);

        $response = $this->actingAs($user)->get('/profile');

        $response->assertOk();
        $response->assertDontSee('name="gender"', false);
        $response->assertSee(__('profile.gender_female'));
    }

    /**
     * A 10 illusztrált avatar MINDENKI számára közös, statikus SVG
     * (public/images/avatars/) - kiválasztáskor emiatt NEM keletkezik
     * felhasználónkénti másolat a diszken, csak a kulcs kerül a profilba
     * (lásd Profile::avatarUrl()).
     */
    public function test_selecting_an_illustrated_avatar_stores_the_key_and_returns_its_url(): void
    {
        Storage::fake('s3_avatars');
        $user = User::factory()->create();
        $user->profile()->updateOrCreate([], ['gender' => Gender::Male]);

        $response = $this->actingAs($user)->postJson('/profile/avatar/illustrated', ['key' => 'male-3']);

        $response->assertOk();
        $this->assertSame(asset('images/avatars/male-3.svg'), $response->json('avatarUrl'));

        $this->assertSame(IllustratedAvatar::Male3, $user->profile->fresh()->illustrated_avatar_key);
        $this->assertEmpty(Storage::disk('s3_avatars')->allFiles('avatars'));
    }

    public function test_a_failed_save_keeps_the_old_avatar_file_when_selecting_an_illustrated_one(): void
    {
        Storage::fake('s3_avatars');
        $user = User::factory()->create();
        Storage::disk('s3_avatars')->put('avatars/regi.webp', 'kep');
        $user->profile()->updateOrCreate([], ['gender' => Gender::Male, 'avatar_path' => 'avatars/regi.webp']);
        Profile::saving(function (): never {
            throw new RuntimeException('A mentés elhasalt.');
        });

        $thrown = false;

        try {
            app(AvatarService::class)->selectIllustrated($user, IllustratedAvatar::Male3);
        } catch (RuntimeException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
        Storage::disk('s3_avatars')->assertExists('avatars/regi.webp');
    }

    public function test_selecting_an_illustrated_avatar_deletes_the_old_uploaded_file_after_the_save(): void
    {
        Storage::fake('s3_avatars');
        $user = User::factory()->create();
        Storage::disk('s3_avatars')->put('avatars/regi.webp', 'kep');
        $user->profile()->updateOrCreate([], ['gender' => Gender::Male, 'avatar_path' => 'avatars/regi.webp']);

        app(AvatarService::class)->selectIllustrated($user, IllustratedAvatar::Male3);

        Storage::disk('s3_avatars')->assertMissing('avatars/regi.webp');
        $this->assertNull($user->profile->fresh()->avatar_path);
    }

    public function test_a_failed_profile_save_rolls_back_the_name_change(): void
    {
        $user = User::factory()->create(['name' => 'Régi Név']);
        $user->profile->forceFill(['gender' => null])->save();
        $profile = $user->profile()->firstOrFail();
        $thrown = false;
        Profile::saving(function (): never {
            throw new RuntimeException('A mentés elhasalt.');
        });

        try {
            app(ProfileService::class)->update($user, $profile, ['name' => 'Új Név', 'gender' => 'male']);
        } catch (RuntimeException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
        $this->assertSame('Régi Név', $user->fresh()->name);
    }

    public function test_a_generated_cheeky_avatar_can_be_selected(): void
    {
        $user = User::factory()->create();
        $user->profile()->updateOrCreate([], ['gender' => Gender::Female]);

        $this->actingAs($user)->postJson('/profile/avatar/illustrated', ['key' => 'female-cheeky-dark-7'])
            ->assertOk()
            ->assertJson(['avatarUrl' => asset('images/avatars/female-cheeky-dark-7.svg')]);

        $this->assertSame(IllustratedAvatar::FemaleCheekyDark7, $user->profile->fresh()->illustrated_avatar_key);
    }

    public function test_every_illustrated_avatar_has_its_svg_file_and_appears_in_the_picker(): void
    {
        foreach (IllustratedAvatar::cases() as $avatar) {
            $this->assertFileExists(public_path("images/avatars/{$avatar->value}.svg"));
        }

        foreach (['male', 'female'] as $gender) {
            $grouped = IllustratedAvatar::groupedForGender($gender);

            $this->assertSame(['classic', 'cheeky'], array_keys($grouped));
            $this->assertCount(30, $grouped['classic']);
            $this->assertCount(30, $grouped['cheeky']);
        }

        $user = User::factory()->create();
        $user->profile()->updateOrCreate([], ['gender' => Gender::Male]);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('data-key="male-30"', false)
            ->assertSee('data-key="male-cheeky-light-15"', false)
            ->assertSee(__('profile.avatar_group_classic'))
            ->assertSee(__('profile.avatar_group_cheeky'));
    }

    /**
     * Egy korábban ténylegesen feltöltött fotót le kell tudnia cserélnie
     * illusztrált avatarra - a régi fájlnak el kell tűnnie, és az
     * avatar_path-nak is ki kell ürülnie (a kettő kölcsönösen kizárja
     * egymást, lásd Profile::avatarUrl()).
     */
    public function test_selecting_an_illustrated_avatar_replaces_a_previously_uploaded_photo(): void
    {
        Storage::fake('s3_avatars');
        $user = User::factory()->create();
        Storage::disk('s3_avatars')->put('avatars/'.$user->id.'-abc123.jpg', 'fake-jpg-content');
        $user->profile()->updateOrCreate([], ['gender' => Gender::Female, 'avatar_path' => 'avatars/'.$user->id.'-abc123.jpg']);

        $this->actingAs($user)->postJson('/profile/avatar/illustrated', ['key' => 'female-2'])->assertOk();

        Storage::disk('s3_avatars')->assertMissing('avatars/'.$user->id.'-abc123.jpg');

        $profile = $user->profile->fresh();
        $this->assertSame(IllustratedAvatar::Female2, $profile->illustrated_avatar_key);
        $this->assertNull($profile->avatar_path);
    }

    public function test_an_unknown_illustrated_avatar_key_is_rejected(): void
    {
        $user = User::factory()->create();
        $user->profile()->update(['illustrated_avatar_key' => null]);

        $response = $this->actingAs($user)->postJson('/profile/avatar/illustrated', ['key' => 'not-a-real-key']);

        $response->assertUnprocessable();
        $this->assertNull($user->profile?->illustrated_avatar_key);
    }

    public function test_the_removed_fun_avatar_group_can_no_longer_be_selected(): void
    {
        $user = User::factory()->create();
        $user->profile()->update(['illustrated_avatar_key' => null]);

        $this->actingAs($user)->postJson('/profile/avatar/illustrated', ['key' => 'male-fun-light-3'])->assertUnprocessable();
    }

    /**
     * Az avatar útja a tartalom hash-éből képződik (lásd ProfileController::
     * updateAvatar()) - ugyanaz a kép újra feltöltve nem ír semmit, egy új
     * kép új utat kap, és a régi fájl törlődik.
     */
    public function test_reuploading_the_same_photo_keeps_its_path_and_a_new_photo_replaces_it(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('A GD build ezen a gépen nem támogatja a WEBP kódolást.');
        }

        Storage::fake('s3_avatars');
        $user = User::factory()->create();
        $user->profile()->updateOrCreate([], ['gender' => Gender::Male]);
        $first = UploadedFile::fake()->image('avatar.jpg', 480, 480);
        $this->actingAs($user)->post('/profile/avatar', ['avatar' => $first])->assertOk();
        $firstPath = $user->profile->fresh()->avatar_path;

        $this->actingAs($user)->post('/profile/avatar', ['avatar' => UploadedFile::fake()->image('avatar.jpg', 480, 480)])->assertOk();

        $this->assertSame($firstPath, $user->profile->fresh()->avatar_path);
        $this->assertSame([$firstPath], Storage::disk('s3_avatars')->allFiles());

        $this->actingAs($user)->post('/profile/avatar', ['avatar' => UploadedFile::fake()->image('other.png', 300, 200)])->assertOk();

        $newPath = $user->profile->fresh()->avatar_path;
        $this->assertNotSame($firstPath, $newPath);
        $this->assertSame([$newPath], Storage::disk('s3_avatars')->allFiles());
    }

    /**
     * Egy valódi fénykép feltöltésének le kell váltania egy korábban
     * kiválasztott illusztrált avatart is - a kettő kölcsönösen kizárja
     * egymást, lásd Profile::avatarUrl().
     */
    public function test_uploading_a_photo_clears_a_previously_selected_illustrated_avatar(): void
    {
        // Ez a GD "webp" encoderét igényli (lásd ProfileController::
        // updateAvatar() ->toWebp() hívása) - ha a futtató környezet GD
        // build-je nem támogatja (gd_info()['WebP Support'] === false),
        // minden feltöltés meghiúsulna, ettől a teszttől függetlenül is.
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('A GD build ezen a gépen nem támogatja a WEBP kódolást.');
        }

        Storage::fake('s3_avatars');
        $user = User::factory()->create();
        $user->profile()->updateOrCreate([], ['gender' => Gender::Male, 'illustrated_avatar_key' => IllustratedAvatar::Male1]);

        $file = UploadedFile::fake()->image('avatar.jpg', 480, 480);
        $this->actingAs($user)->post('/profile/avatar', ['avatar' => $file])->assertOk();

        $profile = $user->profile->fresh();
        $this->assertNull($profile->illustrated_avatar_key);
        $this->assertNotNull($profile->avatar_path);
    }

    /**
     * A pixelméret a dekódolás előtt, a fájl fejlécéből ellenőrződik - lásd
     * AvatarService::MAX_INPUT_DIMENSION (decompression bomb).
     */
    public function test_an_avatar_larger_than_2048_pixels_is_rejected_before_decoding(): void
    {
        Storage::fake('s3_avatars');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('huge.png', 2049, 100),
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('avatar');
        $this->assertEmpty(Storage::disk('s3_avatars')->allFiles());
    }

    public function test_a_larger_avatar_is_stored_scaled_down_to_480_pixels(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('A GD build ezen a gépen nem támogatja a WEBP kódolást.');
        }

        Storage::fake('s3_avatars');
        $user = User::factory()->create();

        $this->actingAs($user)->post('/profile/avatar', ['avatar' => UploadedFile::fake()->image('big.jpg', 1600, 1200)])->assertOk();

        [$width, $height] = getimagesizefromstring(Storage::disk('s3_avatars')->get($user->profile->fresh()->avatar_path));
        $this->assertSame([480, 360], [$width, $height]);
    }

    public function test_the_name_validation_error_uses_the_nickname_label(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('profile.update'), ['name' => ''])
            ->assertSessionHasErrors(['name' => 'A becenév mező kitöltése kötelező.']);
    }

    public function test_removing_the_profile_picture_deletes_the_uploaded_file_and_clears_the_avatar(): void
    {
        Storage::fake('s3_avatars');
        $user = User::factory()->create();
        Storage::disk('s3_avatars')->put('avatars/'.$user->id.'-abc123.webp', 'fake-webp-content');
        $user->profile()->updateOrCreate([], ['gender' => Gender::Female, 'avatar_path' => 'avatars/'.$user->id.'-abc123.webp']);

        $response = $this->actingAs($user)->delete(route('profile.avatar.destroy'));

        $response->assertRedirect(route('profile.edit'));
        $response->assertSessionHas('success', __('profile.avatar_removed'));
        Storage::disk('s3_avatars')->assertMissing('avatars/'.$user->id.'-abc123.webp');
        $this->assertNull($user->profile->fresh()->avatarUrl());
    }

    public function test_removing_an_illustrated_avatar_clears_it(): void
    {
        $user = User::factory()->create();
        $user->profile()->updateOrCreate([], ['gender' => Gender::Male, 'illustrated_avatar_key' => IllustratedAvatar::Male1]);

        $this->actingAs($user)->delete(route('profile.avatar.destroy'));

        $this->assertNull($user->profile->fresh()->illustrated_avatar_key);
    }

    public function test_the_remove_button_is_hidden_without_a_profile_picture(): void
    {
        $user = User::factory()->create();
        $user->profile()->update(['illustrated_avatar_key' => null]);

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('class="d-none" data-remove-avatar', false);
    }
}
