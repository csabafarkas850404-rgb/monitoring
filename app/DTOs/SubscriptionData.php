<?php

namespace App\DTOs;

final readonly class SubscriptionData
{
    public function __construct(
        public int $errorId,
        public ?int $userId,
        public string $email,
        public string $locale
    ) {}
}
