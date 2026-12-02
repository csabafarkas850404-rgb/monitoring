<?php

namespace App\Validation;

use Illuminate\Validation\Validator;

/**
 * A magyar validációs sablonok "A(z) :attribute mező ..." kezdetét
 * kijavítja a helyes határozott névelőre ("A becenév mező ...", "Az
 * email-cím mező ..."), ha a mező megjelenített neve FORDÍTOTT (lásd
 * lang/hu/validation.php "attributes" kulcsa, vagy a validációnak átadott
 * egyedi attribútum-név): ilyenkor a név ismert, és a névelő a kezdőbetűjéből
 * biztosan eldönthető. A nem fordított (nyers kulcs, pl. "before") nevek előtt
 * az "A(z)" marad - azoknál a kiejtés nem ismert -, és minden más nyelv
 * üzenete változatlan.
 *
 * Az AppServiceProvider regisztrálja (Validator::resolver()).
 */
class HungarianArticleValidator extends Validator
{
    private const string VOWELS = 'aáeéiíoóöőuúüű';

    public function makeReplacements($message, $attribute, $rule, $parameters): string
    {
        return parent::makeReplacements($this->withArticle($message, $attribute), $attribute, $rule, $parameters);
    }

    private function withArticle(string $message, string $attribute): string
    {
        if ($this->translator->getLocale() !== 'hu' || ! str_starts_with($message, 'A(z) :attribute')) {
            return $message;
        }

        if (! isset($this->customAttributes[$attribute]) && ! $this->translator->has('validation.attributes.'.$attribute)) {
            return $message;
        }

        $name = mb_strtolower($this->getDisplayableAttribute($attribute));
        $firstLetter = mb_substr($name, 0, 1);

        if (! preg_match('/^\p{L}$/u', $firstLetter)) {
            return $message;
        }

        $article = str_contains(self::VOWELS, $firstLetter) ? 'Az' : 'A';

        return $article.mb_substr($message, mb_strlen('A(z)'));
    }
}
