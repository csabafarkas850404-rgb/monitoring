<?php

namespace Tests\Unit\Support;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    /**
     * RFC 6238 B. függelék, SHA1 tesztvektorok (a "12345678901234567890"
     * ASCII kulcs base32 alakja), 8 jegyre.
     */
    public function test_it_matches_the_rfc_6238_test_vectors(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');

        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        $this->assertSame('94287082', Totp::codeAt($secret, Totp::timestepAt(59), 8));
        $this->assertSame('07081804', Totp::codeAt($secret, Totp::timestepAt(1111111109), 8));
        $this->assertSame('14050471', Totp::codeAt($secret, Totp::timestepAt(1111111111), 8));
        $this->assertSame('89005924', Totp::codeAt($secret, Totp::timestepAt(1234567890), 8));
    }

    public function test_verify_accepts_adjacent_steps_and_rejects_others(): void
    {
        $secret = Totp::generateSecret();
        $now = 1_700_000_000;
        $step = Totp::timestepAt($now);

        $this->assertSame($step, Totp::verify($secret, Totp::codeAt($secret, $step), 1, $now));
        $this->assertSame($step - 1, Totp::verify($secret, Totp::codeAt($secret, $step - 1), 1, $now));
        $this->assertNull(Totp::verify($secret, Totp::codeAt($secret, $step - 3), 1, $now));
        $this->assertNull(Totp::verify($secret, 'abcdef', 1, $now));
    }

    public function test_base32_round_trip(): void
    {
        $binary = random_bytes(20);

        $this->assertSame($binary, Totp::base32Decode(Totp::base32Encode($binary)));
    }
}
