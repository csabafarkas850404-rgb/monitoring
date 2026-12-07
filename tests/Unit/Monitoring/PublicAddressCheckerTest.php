<?php

namespace Tests\Unit\Monitoring;

use App\Domain\Monitoring\Support\PublicAddressChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PublicAddressCheckerTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function blockedAddresses(): array
    {
        $addresses = [
            '127.0.0.1', '127.255.255.254', '10.0.0.5', '172.16.0.1', '172.31.255.255', '192.168.1.1',
            '169.254.169.254', '100.64.0.1', '0.0.0.0', '224.0.0.1', '255.255.255.255', '198.18.0.1',
            '::1', '::', 'fe80::1', 'fc00::1', 'fd12:3456::1', 'ff02::1', '2001:db8::1',
            '::ffff:127.0.0.1', '::ffff:169.254.169.254', '::ffff:10.0.0.1',
            '64:ff9b::7f00:1', '2002:7f00:1::1', '::8.8.8.8',
        ];

        return array_combine($addresses, array_map(fn (string $address): array => [$address], $addresses));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function publicAddresses(): array
    {
        $addresses = ['8.8.8.8', '1.1.1.1', '93.184.216.34', '172.32.0.1', '2606:4700:4700::1111', '::ffff:8.8.8.8'];

        return array_combine($addresses, array_map(fn (string $address): array => [$address], $addresses));
    }

    #[DataProvider('blockedAddresses')]
    public function test_it_blocks_non_public_addresses(string $address): void
    {
        $this->assertFalse((new PublicAddressChecker)->isPublic($address));
    }

    #[DataProvider('publicAddresses')]
    public function test_it_allows_public_addresses(string $address): void
    {
        $this->assertTrue((new PublicAddressChecker)->isPublic($address));
    }

    public function test_it_rejects_strings_that_are_not_ip_addresses(): void
    {
        $this->assertFalse((new PublicAddressChecker)->isPublic('not-an-ip'));
        $this->assertFalse((new PublicAddressChecker)->isPublic(''));
    }
}
