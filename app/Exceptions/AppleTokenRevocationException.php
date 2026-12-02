<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Az Apple refresh token visszavonása nem sikerült (az Apple elutasította,
 * vagy nem érhető el) - lásd App\Services\Social\AppleAuthService.
 */
class AppleTokenRevocationException extends RuntimeException {}
