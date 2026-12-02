<?php

namespace App\Models\Concerns;

/**
 * A DynamoDB-elem sémamentes és ritka: egy null értékű (vagy soha be nem írt)
 * attribútum nincs eltárolva, ezért a beolvasott modellen egyszerűen hiányzik.
 * A szigorú Eloquent (preventAccessingMissingAttributes) ilyenkor kivételt
 * dobna - ezért a modell a $optionalAttributes tömbben NEVESÍTI az ilyen,
 * szándékosan elhagyható mezőit, és csak ezek olvasása ad null-t, ha nincsenek
 * a beolvasott elemen. Bármely más (pl. elgépelt) hiányzó attribútum továbbra
 * is MissingAttributeException-t dob, vagyis a szigorúság a modellen él.
 *
 * Használat: `protected array $optionalAttributes = ['read_at', ...];`
 */
trait HasOptionalDynamoAttributes
{
    /**
     * @param  string  $key
     */
    public function getAttribute($key): mixed
    {
        if (
            is_string($key)
            && in_array($key, $this->optionalAttributes ?? [], true)
            && ! array_key_exists($key, $this->attributes)
            && ! $this->hasGetMutator($key)
            && ! $this->hasAttributeGetMutator($key)
        ) {
            return null;
        }

        return parent::getAttribute($key);
    }
}
