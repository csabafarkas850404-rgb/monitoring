<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ValidationTranslationsTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function locales(): array
    {
        return collect(['hu', 'de', 'fr', 'es', 'ar'])->mapWithKeys(fn (string $locale) => [$locale => [$locale]])->all();
    }

    /**
     * Minden angol validációs üzenetnek legyen fordítása, ugyanazokkal a
     * helyőrzőkkel - különben a nem angol felületen angol (fallback) üzenet
     * jelenik meg, vagy egy hiányzó :attribute/:max a szövegben marad.
     */
    #[DataProvider('locales')]
    public function test_every_validation_message_is_translated_with_the_same_placeholders(string $locale): void
    {
        $english = Arr::except(Arr::dot(require lang_path('en/validation.php')), array_keys(Arr::dot(['attributes' => (require lang_path('en/validation.php'))['attributes']])));
        $translated = Arr::dot(require lang_path("{$locale}/validation.php"));

        foreach ($english as $key => $message) {
            $this->assertArrayHasKey($key, $translated, "Hiányzó fordítás ({$locale}): {$key}");
            $this->assertSame($this->placeholders($message), $this->placeholders($translated[$key]), "Eltérő helyőrzők ({$locale}): {$key}");
        }
    }

    public function test_a_hungarian_required_field_message_uses_the_hungarian_field_name(): void
    {
        app()->setLocale('hu');

        $message = Validator::make([], ['post_code' => 'required'])->errors()->first('post_code');

        $this->assertSame('Az irányítószám mező kitöltése kötelező.', $message);
    }

    public function test_the_hungarian_article_follows_the_first_letter_of_a_translated_field_name(): void
    {
        app()->setLocale('hu');

        $this->assertSame('A jelszó mező kitöltése kötelező.', Validator::make([], ['password' => 'required'])->errors()->first('password'));
        $this->assertSame('Az email-cím mező kitöltése kötelező.', Validator::make([], ['email' => 'required'])->errors()->first('email'));
        $this->assertSame('A becenév mező kitöltése kötelező.', Validator::make([], ['name' => 'required'], [], ['name' => 'becenév'])->errors()->first('name'));
        $this->assertSame('A születési dátum mező kitöltése kötelező.', Validator::make([], ['birthdate' => 'required'])->errors()->first('birthdate'));
        $this->assertSame('Az ország mezőnek szövegnek kell lennie.', Validator::make(['country_code' => 1], ['country_code' => 'string'])->errors()->first('country_code'));
    }

    public function test_an_untranslated_field_name_keeps_the_neutral_article(): void
    {
        app()->setLocale('hu');

        $message = Validator::make([], ['before_date' => 'required'])->errors()->first('before_date');

        $this->assertSame('A(z) before date mező kitöltése kötelező.', $message);
    }

    public function test_other_locales_are_left_untouched(): void
    {
        app()->setLocale('en');

        $this->assertSame('The email address field is required.', Validator::make([], ['email' => 'required'])->errors()->first('email'));
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $message): array
    {
        preg_match_all('/:[a-z_]+/', $message, $matches);
        $placeholders = array_values(array_unique($matches[0]));
        sort($placeholders);

        return $placeholders;
    }
}
