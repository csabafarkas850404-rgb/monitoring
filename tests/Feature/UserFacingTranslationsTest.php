<?php

namespace Tests\Feature;

use App\Enums\ReportReason;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserFacingTranslationsTest extends TestCase
{
    /**
     * Csak adminoknak szóló fájlok (angol fallbackkel), illetve a validáció,
     * amit a ValidationTranslationsTest ellenőriz.
     *
     * @var list<string>
     */
    private const SKIPPED_FILES = ['admin', 'admin-docs', 'admin-guides', 'aws-cost', 'aws-monitoring', 'validation'];

    /**
     * @return array<string, array{string}>
     */
    public static function locales(): array
    {
        return collect(['en', 'de', 'fr', 'es', 'ar'])->mapWithKeys(fn (string $locale) => [$locale => [$locale]])->all();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allLocales(): array
    {
        return ['hu' => ['hu'], ...self::locales()];
    }

    /**
     * Minden magyar felhasználói szövegnek legyen fordítása, ugyanazokkal a
     * helyőrzőkkel - különben a nem magyar felületen a nyers kulcs (pl.
     * account.location_sharing_switch_label) jelenik meg, mert az angol
     * fallbackből is hiányzik.
     */
    #[DataProvider('locales')]
    public function test_every_hungarian_user_facing_line_is_translated_with_the_same_placeholders(string $locale): void
    {
        foreach (glob(lang_path('hu/*.php')) as $hungarianFile) {
            $file = basename($hungarianFile, '.php');

            if (in_array($file, self::SKIPPED_FILES, true)) {
                continue;
            }

            $hungarian = Arr::dot(require $hungarianFile);
            $translatedFile = lang_path("{$locale}/{$file}.php");
            $translated = file_exists($translatedFile) ? Arr::dot(require $translatedFile) : [];

            foreach ($hungarian as $key => $line) {
                $this->assertArrayHasKey($key, $translated, "Hiányzó fordítás ({$locale}): {$file}.{$key}");

                if (is_string($line) && is_string($translated[$key])) {
                    $this->assertSame($this->placeholders($line), $this->placeholders($translated[$key]), "Eltérő helyőrzők ({$locale}): {$file}.{$key}");
                }
            }
        }
    }

    #[DataProvider('allLocales')]
    public function test_every_report_reason_has_a_translated_form_label(string $locale): void
    {
        app()->setLocale($locale);

        foreach (ReportReason::cases() as $reason) {
            $this->assertNotSame("safety.reasons.{$reason->value}", $reason->localizedLabel(), "Hiányzó bejelentési ok ({$locale}): {$reason->value}");
        }
    }

    public function test_the_report_form_label_is_translated_while_the_stored_label_stays_hungarian(): void
    {
        app()->setLocale('de');

        $this->assertSame('Belästigung', ReportReason::Harassment->localizedLabel());
        $this->assertSame('Zaklatás', ReportReason::Harassment->label());

        app()->setLocale('hu');

        foreach (ReportReason::cases() as $reason) {
            $this->assertSame($reason->label(), $reason->localizedLabel());
        }
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $line): array
    {
        preg_match_all('/:[a-z_]+/', $line, $matches);
        $placeholders = array_values(array_unique($matches[0]));
        sort($placeholders);

        return $placeholders;
    }
}
