<?php

namespace App\Exceptions;

use Exception;

/**
 * A célzott user nem jelenhet meg a lájkoló Felfedezésében (körzet,
 * felfüggesztés, kölcsönös preferencia) - lásd App\Services\DiscoverLikeService.
 */
class UserNotCandidateException extends Exception {}
