<?php

namespace App\Domain\Monitoring\Support;

use App\Domain\Monitoring\Exceptions\UnsafeTargetException;

/**
 * Egy ellenőrizendő URL szintaktikailag és szabály szerint (séma, port)
 * érvényes, normalizált alakja. A host tiltott cím-e, azt a
 * PublicTargetGuard dönti el, ez csak az alakot ellenőrzi.
 */
final readonly class TargetUrl
{
    public function __construct(
        public string $scheme,
        public string $host,
        public int $port,
        public string $url,
    ) {}

    /**
     * @param  list<int>  $allowedPorts  a kifejezetten megadható portok
     *
     * @throws UnsafeTargetException
     */
    public static function parse(string $url, array $allowedPorts): self
    {
        $parts = parse_url(trim($url));

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeTargetException(UnsafeTargetException::INVALID_URL);
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeTargetException(UnsafeTargetException::INVALID_URL, 'credentials in url');
        }

        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UnsafeTargetException(UnsafeTargetException::SCHEME_NOT_ALLOWED, $scheme);
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (isset($parts['port']) && ! in_array($port, $allowedPorts, true)) {
            throw new UnsafeTargetException(UnsafeTargetException::PORT_NOT_ALLOWED, (string) $port);
        }

        return new self($scheme, self::normalizeHost($parts['host']), $port, trim($url));
    }

    private static function normalizeHost(string $host): string
    {
        $host = rtrim(strtolower(trim($host, '[]')), '.');

        if ($host === '') {
            throw new UnsafeTargetException(UnsafeTargetException::INVALID_URL, 'empty host');
        }

        if (preg_match('/[^\x20-\x7e]/', $host) === 1) {
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if ($ascii === false) {
                throw new UnsafeTargetException(UnsafeTargetException::INVALID_URL, 'invalid host');
            }
            $host = $ascii;
        }

        return $host;
    }
}
