<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Az invoice provider hívások alap kivétele. Az összes provider-specifikus
 * hibát (Billingo ApiException, egy jövőbeli Számlázz.hu SDK hibája stb.) az
 * adapter erre (vagy egy ebből származó altípusra) fordítja le - az
 * application/domain réteg soha nem lát provider-specifikus kivételt.
 *
 * Alapértelmezetten "permanens" jelentésű (nem magától-értetődően
 * újrapróbálandó) - lásd InvoiceProviderUnavailableException a tranziens
 * esetekhez.
 */
class InvoiceProviderException extends RuntimeException {}
