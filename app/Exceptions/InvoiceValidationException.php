<?php

namespace App\Exceptions;

/**
 * Permanens hiba: a provider elutasította a kérést hibás/hiányos adat miatt
 * (pl. HTTP 400/422). Újrapróbálkozás ugyanazokkal az adatokkal nem segít -
 * emberi beavatkozás (adatjavítás) kell.
 */
class InvoiceValidationException extends InvoiceProviderException {}
