<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A userhez nincs (vagy hiányos) BillingAccount - számla nem állítható ki
 * jogszerűen cím/adószám nélkül. Ez NEM provider-hiba (a hívás el sem jut
 * a providerig), hanem a mi domain-szintű validációnk.
 */
class MissingBillingDetailsException extends RuntimeException {}
