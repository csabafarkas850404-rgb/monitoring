<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Ugyanennek a fióknak a törlése már fut - lásd AccountDeletionService::deleteAccount().
 */
class AccountDeletionInProgressException extends RuntimeException {}
