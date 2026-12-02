<?php

namespace Tests\Unit\Support;

use App\Support\AuditRedaction;
use PHPUnit\Framework\TestCase;

class AuditRedactionTest extends TestCase
{
    public function test_it_redacts_keys_from_the_explicit_hidden_list(): void
    {
        $result = AuditRedaction::redact(
            ['name' => 'Teszt Elek', 'password' => 'hashed-value'],
            ['password']
        );

        $this->assertSame('Teszt Elek', $result['name']);
        $this->assertSame('[REDACTED]', $result['password']);
    }

    /**
     * A védelmi háló: EGY olyan mezőnév sem szivároghat ki, ami erre a
     * mintára illeszkedik, MÉG AKKOR SEM, ha a hívó elfelejtette a $hidden
     * listához adni - lásd App\Support\AuditRedaction docblock.
     */
    public function test_it_redacts_sensitive_key_patterns_even_without_an_explicit_hidden_list(): void
    {
        $result = AuditRedaction::redact([
            'password' => 'secret-value',
            'api_key' => 'sk_live_abc123',
            'private_key' => '-----BEGIN KEY-----',
            'remember_token' => 'abc',
            'oauth_secret' => 'xyz',
            'card_number' => '4242424242424242',
            'cvv' => '123',
            'ssn' => '123-45-6789',
        ]);

        foreach ($result as $key => $value) {
            $this->assertSame('[REDACTED]', $value, "Expected \"{$key}\" to be redacted");
        }
    }

    public function test_it_leaves_ordinary_business_fields_untouched(): void
    {
        $result = AuditRedaction::redact([
            'name' => 'Teszt Elek',
            'email' => 'teszt@example.com',
            'status' => 'confirmed',
            'billing_address' => 'Budapest',
        ]);

        $this->assertSame([
            'name' => 'Teszt Elek',
            'email' => 'teszt@example.com',
            'status' => 'confirmed',
            'billing_address' => 'Budapest',
        ], $result);
    }

    public function test_it_preserves_the_key_even_when_redacting_the_value(): void
    {
        $result = AuditRedaction::redact(['password' => 'x'], ['password']);

        $this->assertArrayHasKey('password', $result);
        $this->assertNotSame('x', $result['password']);
    }

    public function test_matching_is_case_insensitive_and_matches_substrings(): void
    {
        $result = AuditRedaction::redact([
            'PASSWORD' => 'a',
            'UserApiKey' => 'b',
            'stripe_secret_key' => 'c',
        ]);

        $this->assertSame('[REDACTED]', $result['PASSWORD']);
        $this->assertSame('[REDACTED]', $result['UserApiKey']);
        $this->assertSame('[REDACTED]', $result['stripe_secret_key']);
    }
}
