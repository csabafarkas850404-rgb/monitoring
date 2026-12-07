<?php

namespace App\Domain\Monitoring\Support;

use App\Domain\Monitoring\Contracts\HostResolver;
use App\Domain\Monitoring\Exceptions\UnsafeTargetException;

/**
 * Az SSRF-védelem magja: egy hostról eldönti, hogy csak nyilvános IP-címekre
 * oldódik-e fel. Minden hálózati ellenőrzés (HTTP, TCP, SSL) a kapcsolat előtt
 * ezen megy át, és a visszaadott, már ellenőrzött címre köt, így a
 * DNS-rebinding sem játszhatja ki.
 */
class PublicTargetGuard
{
    public function __construct(
        private readonly HostResolver $resolver,
        private readonly PublicAddressChecker $checker,
    ) {}

    /**
     * A host ellenőrzött, nyilvános címei. Ha a host bármelyik címe nem
     * nyilvános, a teljes cél elutasításra kerül (vegyes rekordokkal sem
     * lehet kijátszani).
     *
     * @return list<string>
     *
     * @throws UnsafeTargetException
     */
    public function resolvePublicAddresses(string $host): array
    {
        $host = rtrim(strtolower(trim($host, '[]')), '.');

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $this->assertAllPublic([$host]);
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || $this->looksLikeNumericAddress($host)) {
            throw new UnsafeTargetException(UnsafeTargetException::PRIVATE_ADDRESS, $host);
        }

        $addresses = $this->resolver->resolve($host);

        if ($addresses === []) {
            throw new UnsafeTargetException(UnsafeTargetException::UNRESOLVABLE, $host);
        }

        return $this->assertAllPublic($addresses);
    }

    /**
     * A decimális/hexadecimális/oktális IPv4-írásmódok (2130706433, 0x7f.1)
     * a curl-nél IP-címnek számítanak, ezért hostnévként sem engedjük őket.
     */
    private function looksLikeNumericAddress(string $host): bool
    {
        return preg_match('/^(0x[0-9a-f]+|[0-9]+)(\.(0x[0-9a-f]+|[0-9]+))*$/i', $host) === 1;
    }

    /**
     * @param  list<string>  $addresses
     * @return list<string>
     */
    private function assertAllPublic(array $addresses): array
    {
        foreach ($addresses as $address) {
            if (! $this->checker->isPublic($address)) {
                throw new UnsafeTargetException(UnsafeTargetException::PRIVATE_ADDRESS, $address);
            }
        }

        return $addresses;
    }
}
