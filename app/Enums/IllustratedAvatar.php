<?php

namespace App\Enums;

/**
 * Előre legyártott, illusztrált (nem feltöltött) profilkép-opciók a
 * profilkép-feltöltés alternatívájaként - lásd
 * App\Services\AvatarService::selectIllustrated() és
 * resources/views/components/avatar-manager.blade.php. A statikus SVG-k a
 * public/images/avatars/ alatt vannak:
 * - 'classic' (male-1..30, female-1..30): DiceBear "avataaars" stílus, offline
 *   generálva;
 * - 'cheeky' (nem-csoport-tónus-sorszám): saját rajzoló, lásd
 *   App\Support\IllustratedAvatarGenerator, php artisan avatars:generate.
 */
enum IllustratedAvatar: string
{
    case Male1 = 'male-1';
    case Male2 = 'male-2';
    case Male3 = 'male-3';
    case Male4 = 'male-4';
    case Male5 = 'male-5';
    case Male6 = 'male-6';
    case Male7 = 'male-7';
    case Male8 = 'male-8';
    case Male9 = 'male-9';
    case Male10 = 'male-10';
    case Male11 = 'male-11';
    case Male12 = 'male-12';
    case Male13 = 'male-13';
    case Male14 = 'male-14';
    case Male15 = 'male-15';
    case Male16 = 'male-16';
    case Male17 = 'male-17';
    case Male18 = 'male-18';
    case Male19 = 'male-19';
    case Male20 = 'male-20';
    case Male21 = 'male-21';
    case Male22 = 'male-22';
    case Male23 = 'male-23';
    case Male24 = 'male-24';
    case Male25 = 'male-25';
    case Male26 = 'male-26';
    case Male27 = 'male-27';
    case Male28 = 'male-28';
    case Male29 = 'male-29';
    case Male30 = 'male-30';
    case Female1 = 'female-1';
    case Female2 = 'female-2';
    case Female3 = 'female-3';
    case Female4 = 'female-4';
    case Female5 = 'female-5';
    case Female6 = 'female-6';
    case Female7 = 'female-7';
    case Female8 = 'female-8';
    case Female9 = 'female-9';
    case Female10 = 'female-10';
    case Female11 = 'female-11';
    case Female12 = 'female-12';
    case Female13 = 'female-13';
    case Female14 = 'female-14';
    case Female15 = 'female-15';
    case Female16 = 'female-16';
    case Female17 = 'female-17';
    case Female18 = 'female-18';
    case Female19 = 'female-19';
    case Female20 = 'female-20';
    case Female21 = 'female-21';
    case Female22 = 'female-22';
    case Female23 = 'female-23';
    case Female24 = 'female-24';
    case Female25 = 'female-25';
    case Female26 = 'female-26';
    case Female27 = 'female-27';
    case Female28 = 'female-28';
    case Female29 = 'female-29';
    case Female30 = 'female-30';

    case MaleCheekyLight1 = 'male-cheeky-light-1';
    case MaleCheekyLight2 = 'male-cheeky-light-2';
    case MaleCheekyLight3 = 'male-cheeky-light-3';
    case MaleCheekyLight4 = 'male-cheeky-light-4';
    case MaleCheekyLight5 = 'male-cheeky-light-5';
    case MaleCheekyLight6 = 'male-cheeky-light-6';
    case MaleCheekyLight7 = 'male-cheeky-light-7';
    case MaleCheekyLight8 = 'male-cheeky-light-8';
    case MaleCheekyLight9 = 'male-cheeky-light-9';
    case MaleCheekyLight10 = 'male-cheeky-light-10';
    case MaleCheekyLight11 = 'male-cheeky-light-11';
    case MaleCheekyLight12 = 'male-cheeky-light-12';
    case MaleCheekyLight13 = 'male-cheeky-light-13';
    case MaleCheekyLight14 = 'male-cheeky-light-14';
    case MaleCheekyLight15 = 'male-cheeky-light-15';
    case MaleCheekyDark1 = 'male-cheeky-dark-1';
    case MaleCheekyDark2 = 'male-cheeky-dark-2';
    case MaleCheekyDark3 = 'male-cheeky-dark-3';
    case MaleCheekyDark4 = 'male-cheeky-dark-4';
    case MaleCheekyDark5 = 'male-cheeky-dark-5';
    case MaleCheekyDark6 = 'male-cheeky-dark-6';
    case MaleCheekyDark7 = 'male-cheeky-dark-7';
    case MaleCheekyDark8 = 'male-cheeky-dark-8';
    case MaleCheekyDark9 = 'male-cheeky-dark-9';
    case MaleCheekyDark10 = 'male-cheeky-dark-10';
    case MaleCheekyDark11 = 'male-cheeky-dark-11';
    case MaleCheekyDark12 = 'male-cheeky-dark-12';
    case MaleCheekyDark13 = 'male-cheeky-dark-13';
    case MaleCheekyDark14 = 'male-cheeky-dark-14';
    case MaleCheekyDark15 = 'male-cheeky-dark-15';
    case FemaleCheekyLight1 = 'female-cheeky-light-1';
    case FemaleCheekyLight2 = 'female-cheeky-light-2';
    case FemaleCheekyLight3 = 'female-cheeky-light-3';
    case FemaleCheekyLight4 = 'female-cheeky-light-4';
    case FemaleCheekyLight5 = 'female-cheeky-light-5';
    case FemaleCheekyLight6 = 'female-cheeky-light-6';
    case FemaleCheekyLight7 = 'female-cheeky-light-7';
    case FemaleCheekyLight8 = 'female-cheeky-light-8';
    case FemaleCheekyLight9 = 'female-cheeky-light-9';
    case FemaleCheekyLight10 = 'female-cheeky-light-10';
    case FemaleCheekyLight11 = 'female-cheeky-light-11';
    case FemaleCheekyLight12 = 'female-cheeky-light-12';
    case FemaleCheekyLight13 = 'female-cheeky-light-13';
    case FemaleCheekyLight14 = 'female-cheeky-light-14';
    case FemaleCheekyLight15 = 'female-cheeky-light-15';
    case FemaleCheekyDark1 = 'female-cheeky-dark-1';
    case FemaleCheekyDark2 = 'female-cheeky-dark-2';
    case FemaleCheekyDark3 = 'female-cheeky-dark-3';
    case FemaleCheekyDark4 = 'female-cheeky-dark-4';
    case FemaleCheekyDark5 = 'female-cheeky-dark-5';
    case FemaleCheekyDark6 = 'female-cheeky-dark-6';
    case FemaleCheekyDark7 = 'female-cheeky-dark-7';
    case FemaleCheekyDark8 = 'female-cheeky-dark-8';
    case FemaleCheekyDark9 = 'female-cheeky-dark-9';
    case FemaleCheekyDark10 = 'female-cheeky-dark-10';
    case FemaleCheekyDark11 = 'female-cheeky-dark-11';
    case FemaleCheekyDark12 = 'female-cheeky-dark-12';
    case FemaleCheekyDark13 = 'female-cheeky-dark-13';
    case FemaleCheekyDark14 = 'female-cheeky-dark-14';
    case FemaleCheekyDark15 = 'female-cheeky-dark-15';

    public const array GROUPS = ['classic', 'cheeky'];

    public function assetUrl(): string
    {
        return asset("images/avatars/{$this->value}.svg");
    }

    public function gender(): string
    {
        return explode('-', $this->value)[0];
    }

    /**
     * @return 'classic'|'cheeky'
     */
    public function group(): string
    {
        $parts = explode('-', $this->value);

        return count($parts) === 2 ? 'classic' : $parts[1];
    }

    /**
     * Az adott nem avatarjai csoportonként (a GROUPS sorrendjében), az
     * avatarválasztó számára.
     *
     * @return array<string, list<self>>
     */
    public static function groupedForGender(string $gender): array
    {
        $grouped = array_fill_keys(self::GROUPS, []);

        foreach (self::cases() as $avatar) {
            if ($avatar->gender() === $gender) {
                $grouped[$avatar->group()][] = $avatar;
            }
        }

        return $grouped;
    }
}
