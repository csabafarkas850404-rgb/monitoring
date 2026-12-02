<?php

namespace App\DTOs;

/**
 * Egy ellenőrzött közösségi identitás (Google / Facebook / Apple), a mobilapp
 * natív tokenjéből - lásd App\Services\Social\SocialTokenVerifier.
 */
final readonly class SocialIdentity
{
    /**
     * @param  string  $provider  google|facebook|apple
     * @param  string  $id  a provider stabil felhasználó-azonosítója (sub)
     * @param  bool  $emailVerified  a provider igazolta-e a címet (lásd SocialLoginController::emailIsVerifiedByProvider())
     * @param  string|null  $name  csak javaslat az űrlap előtöltéséhez (az Apple csak az első belépéskor, a kliens küldi)
     * @param  string|null  $refreshToken  az Apple refresh tokenje (a kód beváltásából); fiókmegszüntetéskor vissza kell vonni
     * @param  string|null  $refreshTokenClientId  az az OAuth kliens, amelynek a refresh tokent kiadták
     */
    public function __construct(
        public string $provider,
        public string $id,
        public ?string $email,
        public bool $emailVerified,
        public ?string $name = null,
        public ?string $refreshToken = null,
        public ?string $refreshTokenClientId = null,
    ) {}

    /**
     * @return array{provider: string, id: string, email: string|null, email_verified: bool, name: string|null, refresh_token: string|null, refresh_token_client_id: string|null}
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'id' => $this->id,
            'email' => $this->email,
            'email_verified' => $this->emailVerified,
            'name' => $this->name,
            'refresh_token' => $this->refreshToken,
            'refresh_token_client_id' => $this->refreshTokenClientId,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['provider'],
            $data['id'],
            $data['email'],
            (bool) $data['email_verified'],
            $data['name'] ?? null,
            $data['refresh_token'] ?? null,
            $data['refresh_token_client_id'] ?? null,
        );
    }
}
