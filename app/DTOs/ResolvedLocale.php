<?php

namespace App\DTOs;

final readonly class ResolvedLocale
{
    public function __construct(
        public string $locale,
        public bool $shouldPersistCookie = false,
    ) {}
}
