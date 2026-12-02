<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Egy belépési mód (közösségi fiók) leválasztása után nem maradna másik
 * belépési mód: a user kizárná magát a fiókjából.
 */
class LastSignInMethodException extends RuntimeException {}
