<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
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
     * A /profile önálló, mindig elérhető oldal a profilkép és a név
     * kezelésére, kész profilnál sem irányít el.
     */
    public function test_edit_renders_normally_even_when_the_profile_is_already_complete(): void
    {
        $user = User::factory()->create();
        $user->profile()->updateOrCreate([], ['avatar_path' => null]);

        $this->actingAs($user)->get('/profile')->assertOk();
    }

    public function test_update_saves_the_name(): void
    {
        $user = User::factory()->withoutProfile()->create(['name' => 'Régi Név']);

        $response = $this->actingAs($user)->withSession([Profile::SESSION_BIRTHDATE_KEY => '2000-01-15'])->patch('/profile', [
            'name' => 'Új Név',
        ]);

        $response->assertRedirect(route('profile.edit'));
        $this->assertSame('Új Név', $user->fresh()->name);
        $this->assertSame('2000-01-15', $user->fresh()->profile->birthdate->toDateString());
    }

    public function test_update_toggles_the_monthly_report_email(): void
    {
        $user = User::factory()->create(['name' => 'Anna']);
        $this->assertTrue($user->fresh()->monthly_report_enabled);

        $this->actingAs($user)->patch('/profile', ['name' => 'Anna', 'monthly_report_enabled' => '0'])->assertRedirect(route('profile.edit'));
        $this->assertFalse($user->fresh()->monthly_report_enabled);

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('monthly_report_enabled');

        $this->actingAs($user)->patch('/profile', ['name' => 'Anna', 'monthly_report_enabled' => '1']);
        $this->assertTrue($user->fresh()->monthly_report_enabled);

        $this->actingAs($user)->patch('/profile', ['name' => 'Anna']);
        $this->assertTrue($user->fresh()->monthly_report_enabled);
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
     * A webes felület nem kér születési dátumot: hiányzó dátumnál sincs beviteli mező, és a mentéshez sem kell.
     */
    public function test_a_missing_birthdate_is_not_asked_for_and_the_name_alone_saves(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->actingAs($user)->get('/profile')->assertOk()->assertDontSee('name="birthdate"', false);

        $this->actingAs($user)->patch('/profile', ['name' => 'Új Név'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Új Név', $user->fresh()->name);
        $this->assertNull($user->fresh()->profile, 'Üres profilsor nem jön létre.');
    }

    public function test_a_birthdate_sent_by_a_client_is_ignored_on_the_web_profile(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->actingAs($user)->patch('/profile', ['name' => 'Elek', 'birthdate' => '1990-05-20'])->assertSessionHasNoErrors();

        $this->assertNull($user->fresh()->profile?->birthdate);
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
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_a_failed_profile_save_rolls_back_the_name_change(): void
    {
        $user = User::factory()->create(['name' => 'Régi Név']);
        $user->profile->forceFill(['birthdate' => null])->save();
        $profile = $user->profile()->firstOrFail();
        $thrown = false;
        Profile::saving(function (): never {
            throw new RuntimeException('A mentés elhasalt.');
        });

        try {
            app(ProfileService::class)->update($user, $profile, ['name' => 'Új Név', 'birthdate' => '1990-01-01']);
        } catch (RuntimeException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
        $this->assertSame('Régi Név', $user->fresh()->name);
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
        $user->profile()->updateOrCreate([], ['avatar_path' => null]);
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
        $user->profile()->updateOrCreate([], ['avatar_path' => 'avatars/'.$user->id.'-abc123.webp']);

        $response = $this->actingAs($user)->delete(route('profile.avatar.destroy'));

        $response->assertRedirect(route('profile.edit'));
        $response->assertSessionHas('success', __('profile.avatar_removed'));
        Storage::disk('s3_avatars')->assertMissing('avatars/'.$user->id.'-abc123.webp');
        $this->assertNull($user->profile->fresh()->avatarUrl());
    }

    public function test_the_remove_button_is_hidden_without_a_profile_picture(): void
    {
        $user = User::factory()->create();
        $user->profile()->update(['avatar_path' => null]);

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('class="d-none" data-remove-avatar', false);
    }
}
