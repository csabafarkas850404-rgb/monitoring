<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A közösségi fiók nem köthető a userhez: a provider-fiók már másé
 * (taken), vagy a usernek már van másik fiókja ugyanennél a providernél
 * (alreadyLinked).
 */
class SocialAccountLinkException extends RuntimeException
{
    public function __construct(public readonly bool $accountTaken)
    {
        parent::__construct($accountTaken ? 'social_account_taken' : 'social_provider_already_linked');
    }

    public static function taken(): self
    {
        return new self(true);
    }

    public static function alreadyLinked(): self
    {
        return new self(false);
    }
}
