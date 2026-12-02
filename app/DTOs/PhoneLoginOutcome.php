<?php

namespace App\DTOs;

use App\Enums\PhoneLoginStatus;
use App\Models\User;

/**
 * Az igazolt telefonszámmal indított belépés kimenete: az állapot, és
 * beléptetésnél (SignedIn) a user.
 */
final readonly class PhoneLoginOutcome
{
    private function __construct(
        public PhoneLoginStatus $status,
        public ?User $user = null,
    ) {}

    public static function signedIn(User $user): self
    {
        return new self(PhoneLoginStatus::SignedIn, $user);
    }

    public static function of(PhoneLoginStatus $status): self
    {
        return new self($status);
    }
}
