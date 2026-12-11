<?php

namespace Tests\Feature;

use App\Enums\BillingCustomerType;
use App\Enums\CompanySize;
use App\Enums\ProfileUseCase;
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

    public function test_update_saves_the_name_and_creates_the_profile_row_for_an_individual(): void
    {
        $user = User::factory()->withoutProfile()->create(['name' => 'Régi Név']);

        $response = $this->actingAs($user)->patch('/profile', [
            'name' => 'Új Név',
            'account_type' => 'individual',
            'timezone' => 'Europe/Vienna',
        ]);

        $response->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();
        $this->assertSame('Új Név', $user->fresh()->name);
        $profile = $user->fresh()->profile;
        $this->assertSame(BillingCustomerType::Individual, $profile->account_type);
        $this->assertSame('Europe/Vienna', $profile->timezone);
        $this->assertNull($profile->company_name);
    }

    public function test_update_saves_every_company_field(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Kovács Anna',
            'account_type' => 'company',
            'company_name' => 'Példa Kft.',
            'website' => 'https://pelda.example',
            'company_size' => '11_50',
            'job_title' => 'Ügyvezető',
            'use_case' => 'client_websites',
            'timezone' => 'Europe/Berlin',
        ])->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();

        $profile = $user->fresh()->profile;
        $this->assertSame(BillingCustomerType::Company, $profile->account_type);
        $this->assertSame('Példa Kft.', $profile->company_name);
        $this->assertSame('https://pelda.example', $profile->website);
        $this->assertSame(CompanySize::Medium, $profile->company_size);
        $this->assertSame('Ügyvezető', $profile->job_title);
        $this->assertSame(ProfileUseCase::ClientWebsites, $profile->use_case);
        $this->assertSame('Europe/Berlin', $profile->timezone);
    }

    public function test_switching_to_an_individual_clears_the_company_only_fields(): void
    {
        $user = User::factory()->create();
        $user->profile->update(['account_type' => 'company', 'company_name' => 'Példa Kft.', 'company_size' => '2_10', 'job_title' => 'CTO', 'website' => 'https://pelda.example']);

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Anna',
            'account_type' => 'individual',
            'company_name' => 'Példa Kft.',
            'company_size' => '2_10',
            'job_title' => 'CTO',
            'website' => 'https://pelda.example',
        ])->assertSessionHasNoErrors();

        $profile = $user->fresh()->profile;
        $this->assertSame(BillingCustomerType::Individual, $profile->account_type);
        $this->assertNull($profile->company_name);
        $this->assertNull($profile->company_size);
        $this->assertNull($profile->job_title);
        $this->assertSame('https://pelda.example', $profile->website);
    }

    public function test_the_company_name_is_required_for_a_company(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile', ['name' => 'Anna', 'account_type' => 'company'])
            ->assertSessionHasErrors('company_name');

        $this->actingAs($user)->patch('/profile', ['name' => 'Anna', 'account_type' => 'individual'])
            ->assertSessionHasNoErrors();
    }

    public function test_invalid_profile_fields_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Anna',
            'account_type' => 'robot',
            'website' => 'ftp://pelda.example',
            'company_size' => 'sok',
            'use_case' => 'semmi',
            'timezone' => 'Mars/Olympus',
        ])->assertSessionHasErrors(['account_type', 'website', 'company_size', 'use_case', 'timezone']);

        $this->assertNull($user->fresh()->profile->account_type);
    }

    public function test_the_account_type_is_required(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile', ['name' => 'Anna'])->assertSessionHasErrors('account_type');
    }

    public function test_update_toggles_the_monthly_report_email(): void
    {
        $user = User::factory()->create(['name' => 'Anna']);
        $this->assertTrue($user->fresh()->monthly_report_enabled);
        $base = ['name' => 'Anna', 'account_type' => 'individual'];

        $this->actingAs($user)->patch('/profile', $base + ['monthly_report_enabled' => '0'])->assertRedirect(route('profile.edit'));
        $this->assertFalse($user->fresh()->monthly_report_enabled);

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('monthly_report_enabled');

        $this->actingAs($user)->patch('/profile', $base + ['monthly_report_enabled' => '1']);
        $this->assertTrue($user->fresh()->monthly_report_enabled);

        $this->actingAs($user)->patch('/profile', $base);
        $this->assertTrue($user->fresh()->monthly_report_enabled);
    }

    public function test_edit_preselects_the_saved_values_and_the_default_timezone(): void
    {
        config(['monitoring.timezone' => 'Europe/Budapest']);
        $user = User::factory()->create();
        $user->profile->update(['account_type' => 'company', 'company_name' => 'Mentett Kft.', 'timezone' => 'Asia/Tokyo']);

        $this->actingAs($user)->get('/profile')->assertOk()
            ->assertSee('Mentett Kft.')
            ->assertSee('<option value="Asia/Tokyo" selected>', false)
            ->assertDontSee('name="birthdate"', false);

        $other = User::factory()->withoutProfile()->create();
        $this->actingAs($other)->get('/profile')->assertOk()
            ->assertSee('<option value="Europe/Budapest" selected>', false);
    }

    public function test_a_birthdate_sent_by_a_client_is_ignored_on_the_web_profile(): void
    {
        $user = User::factory()->withoutProfile()->create();

        $this->actingAs($user)->patch('/profile', ['name' => 'Elek', 'account_type' => 'individual', 'birthdate' => '1990-05-20'])->assertSessionHasNoErrors();

        $this->assertArrayNotHasKey('birthdate', $user->fresh()->profile->getAttributes());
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
            'account_type' => 'individual',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_a_failed_profile_save_rolls_back_the_name_change(): void
    {
        $user = User::factory()->create(['name' => 'Régi Név']);
        $profile = $user->profile()->firstOrFail();
        $thrown = false;
        Profile::saving(function (): never {
            throw new RuntimeException('A mentés elhasalt.');
        });

        try {
            app(ProfileService::class)->update($user, $profile, ['name' => 'Új Név', 'account_type' => 'company']);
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

    public function test_the_name_validation_error_uses_the_name_label(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('profile.update'), ['name' => '', 'account_type' => 'individual'])
            ->assertSessionHasErrors(['name' => 'A név mező kitöltése kötelező.']);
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
