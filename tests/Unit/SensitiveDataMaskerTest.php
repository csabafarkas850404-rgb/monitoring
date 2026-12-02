<?php

namespace Tests\Unit;

use App\Support\ErrorReporting\SensitiveDataMasker;
use PHPUnit\Framework\TestCase;

class SensitiveDataMaskerTest extends TestCase
{
    public function test_it_masks_sql_values_but_keeps_the_structure_and_error_code(): void
    {
        $message = "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'anna@example.com' for key 'users.users_email_unique' (Connection: mysql, SQL: insert into `users` (`email`, `phone`, `name`) values (anna@example.com, '+36301234567', 'Anna O\\'Neil'))";

        $masked = SensitiveDataMasker::mask($message, 2000);

        $this->assertStringNotContainsString('anna@example.com', $masked);
        $this->assertStringNotContainsString('36301234567', $masked);
        $this->assertStringNotContainsString('Neil', $masked);
        $this->assertStringContainsString('SQLSTATE[23000]', $masked);
        $this->assertStringContainsString('users.users_email_unique', $masked);
        $this->assertStringContainsString('insert into `users`', $masked);
    }

    public function test_it_masks_postgres_key_details_emails_phones_and_tokens(): void
    {
        $masked = SensitiveDataMasker::mask(
            'Key (email)=(bela@example.com) already exists. Call +36 30 123 4567, header Bearer abcdefghijklmnop1234, token 9f86d081884c7d659a2feaa0c55ad015a3bf4f1b',
            2000
        );

        foreach (['bela@example.com', '123 4567', 'abcdefghijklmnop1234', '9f86d081884c7d65'] as $secret) {
            $this->assertStringNotContainsString($secret, $masked);
        }
        $this->assertStringContainsString('already exists', $masked);
    }

    public function test_it_keeps_ordinary_messages_readable_and_truncates_long_ones(): void
    {
        $this->assertSame("Class 'App\\Foo' not found", SensitiveDataMasker::mask("Class 'App\\Foo' not found", 2000));

        $masked = SensitiveDataMasker::mask(str_repeat('a ', 5000), 100);
        $this->assertLessThan(130, mb_strlen($masked));
    }

    public function test_it_survives_invalid_utf8(): void
    {
        $this->assertIsString(SensitiveDataMasker::mask("bad \xB1\x31 bytes", 100));
    }
}
