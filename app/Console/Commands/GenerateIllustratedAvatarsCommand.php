<?php

namespace App\Console\Commands;

use App\Enums\IllustratedAvatar;
use App\Support\IllustratedAvatarGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Legenerálja a "pajkos" illusztrált avatarok SVG-it a
 * public/images/avatars/ alá (lásd App\Support\IllustratedAvatarGenerator).
 * A klasszikus (male-N, female-N, DiceBear) avatarokat nem érinti.
 * Az eredmény verziókezelt statikus fájl - csak a rajzoló módosítása után
 * kell újra lefuttatni.
 */
class GenerateIllustratedAvatarsCommand extends Command
{
    protected $signature = 'avatars:generate';

    protected $description = 'Legenerálja a pajkos illusztrált avatarok SVG fájljait.';

    public function handle(IllustratedAvatarGenerator $generator): int
    {
        $count = 0;

        foreach (IllustratedAvatar::cases() as $avatar) {
            if ($avatar->group() !== 'cheeky') {
                continue;
            }

            [$gender, , $tone, $number] = explode('-', $avatar->value);

            File::put(
                public_path("images/avatars/{$avatar->value}.svg"),
                $generator->generate($gender, $tone, (int) $number - 1),
            );
            $count++;
        }

        $this->info("{$count} avatar legenerálva.");

        return self::SUCCESS;
    }
}
