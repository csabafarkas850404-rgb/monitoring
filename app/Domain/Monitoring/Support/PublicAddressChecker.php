<?php

namespace App\Domain\Monitoring\Support;

/**
 * Eldönti egy IP-címről, hogy az nyilvános internetes cím-e. Minden privát,
 * loopback, link-local (az AWS metadata 169.254.169.254 is), CGNAT,
 * multicast, dokumentációs és fenntartott tartomány tiltott, IPv4-ben és
 * IPv6-ban is. Az IPv4-et beágyazó IPv6-címeket (mapped, NAT64, 6to4) a
 * beágyazott IPv4 alapján ítéli meg.
 */
class PublicAddressChecker
{
    /**
     * @var list<string>
     */
    private const array BLOCKED_IPV4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
        '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16',
        '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];

    /**
     * @var list<string>
     */
    private const array BLOCKED_IPV6 = [
        '::/96', '100::/64', '2001::/32', '2001:db8::/32',
        'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    public function isPublic(string $address): bool
    {
        $packed = @inet_pton($address);

        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 4) {
            return ! $this->matchesAny($packed, self::BLOCKED_IPV4);
        }

        $embedded = $this->embeddedIpv4($packed);
        if ($embedded !== null) {
            return ! $this->matchesAny($embedded, self::BLOCKED_IPV4);
        }

        return ! $this->matchesAny($packed, self::BLOCKED_IPV6);
    }

    /**
     * Az IPv4-et beágyazó IPv6-formák (::ffff:a.b.c.d, 64:ff9b::/96, 2002::/16
     * tartományok) beágyazott IPv4-címe, egyébként null.
     */
    private function embeddedIpv4(string $packed): ?string
    {
        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            return substr($packed, 12, 4);
        }

        if (str_starts_with($packed, hex2bin('0064ff9b').str_repeat("\0", 8))) {
            return substr($packed, 12, 4);
        }

        if (str_starts_with($packed, "\x20\x02")) {
            return substr($packed, 2, 4);
        }

        return null;
    }

    /**
     * @param  list<string>  $cidrs
     */
    private function matchesAny(string $packed, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            [$network, $bits] = explode('/', $cidr);
            $networkPacked = inet_pton($network);

            if (strlen($networkPacked) === strlen($packed) && $this->inRange($packed, $networkPacked, (int) $bits)) {
                return true;
            }
        }

        return false;
    }

    private function inRange(string $packed, string $network, int $bits): bool
    {
        $fullBytes = intdiv($bits, 8);

        if (substr($packed, 0, $fullBytes) !== substr($network, 0, $fullBytes)) {
            return false;
        }

        $remainder = $bits % 8;
        if ($remainder === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($packed[$fullBytes]) & $mask) === (ord($network[$fullBytes]) & $mask);
    }
}
