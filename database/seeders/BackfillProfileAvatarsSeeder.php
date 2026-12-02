<?php

namespace Database\Seeders;

use App\Enums\Gender;
use App\Enums\IllustratedAvatar;
use App\Models\Profile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Minden avatar nélküli (teszt-)profilhoz egy előre legyártott, illusztrált
 * avatart rendel - ugyanaz a mechanizmus, mint amit a user maga is
 * választhat (lásd App\Http\Controllers\ProfileController::
 * selectIllustratedAvatar()), csak véletlenszerű (nem hiányzó) nemre és
 * szettre. Idempotens: kizárólag azokat a profilokat érinti, amiknek MÉG
 * nincs avatar_path-juk (pl. az EnsureUserPoolSeeder által frissen
 * létrehozott userek), így a DatabaseSeeder bármikor újra futtatható.
 */
class BackfillProfileAvatarsSeeder extends Seeder
{
    public function run(): void
    {
        $avatarsByGender = [
            Gender::Male->value => [
                IllustratedAvatar::Male1,
                IllustratedAvatar::Male2,
                IllustratedAvatar::Male3,
                IllustratedAvatar::Male4,
                IllustratedAvatar::Male5,
            ],
            Gender::Female->value => [
                IllustratedAvatar::Female1,
                IllustratedAvatar::Female2,
                IllustratedAvatar::Female3,
                IllustratedAvatar::Female4,
                IllustratedAvatar::Female5,
            ],
        ];

        Profile::whereNull('avatar_path')
            ->whereHas('user')
            ->get()
            ->each(function (Profile $profile) use ($avatarsByGender) {
                if ($profile->gender === null) {
                    $profile->gender = collect(Gender::cases())->random();
                }

                $set = $avatarsByGender[$profile->gender->value];
                $avatar = $set[array_rand($set)];

                $path = 'avatars/'.$profile->user_id.'.svg';
                Storage::disk('public')->put($path, file_get_contents($avatar->path()));

                $profile->avatar_path = $path;
                $profile->save();
            });
    }
}
