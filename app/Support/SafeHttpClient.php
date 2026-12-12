<?php

namespace App\Support;

use App\Exceptions\UnsafeTargetException;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\ResponseInterface;

/**
 * A felhasználó által megadott URL-ekre kimenő kérések EGYETLEN, SSRF-védett
 * kapuja - az ellenőrző kód csak ezen keresztül mehet ki a hálózatra.
 *
 * Védelmek: csak http/https és engedélyezett portok; a hostot mi oldjuk fel, és
 * ha bármelyik címe nem nyilvános (privát, loopback, link-local, az AWS
 * metadata is), elutasítjuk; a kapcsolatot az ellenőrzött IP-re kötjük
 * (CURLOPT_RESOLVE), így a DNS-rebinding sem játszhatja ki; az átirányításokat
 * kézzel követjük, minden ugrásnál újra ellenőrizve; a válasz mérete és a
 * futásidő korlátos.
 */
class SafeHttpClient
{
    public function __construct(private readonly PublicTargetGuard $guard) {}

    /**
     * @param  array<string, string>  $headers  extra kérés-fejlécek (pl. Accept, Content-Type)
     * @param  string|null  $body  a kérés törzse (pl. JSON egy webhook-hívásnál)
     * @param  bool  $followRedirects  hamisnál az első választ adjuk vissza (az átirányítást nem követjük) - titkot
     *                                 tartalmazó fejléc (pl. az egyedi ellenőrzés tokenje) mellett kötelező, hogy az ne
     *                                 juthasson egy átirányítás idegen hostjára
     *
     * @throws UnsafeTargetException ha a cél (vagy egy átirányítás célja) nem biztonságos
     * @throws ConnectionException ha a kapcsolat nem jön létre
     */
    public function send(string $method, string $url, int $timeoutSeconds = 10, array $headers = [], ?string $body = null, bool $followRedirects = true): SafeHttpResponse
    {
        $started = hrtime(true);
        $method = strtoupper($method);
        $redirects = 0;
        $current = $url;

        while (true) {
            $target = TargetUrl::parse($current, config('monitoring.http_allowed_ports'));
            $addresses = $this->guard->resolvePublicAddresses($target->host);

            $response = $this->dispatch($method, $target, $addresses, $timeoutSeconds, $headers, $body);
            $location = $response->redirect() ? $response->header('Location') : '';

            if ($location === '' || ! $followRedirects) {
                return new SafeHttpResponse($response, $current, $redirects, (int) round((hrtime(true) - $started) / 1_000_000));
            }

            if (++$redirects > (int) config('monitoring.max_redirects')) {
                throw new UnsafeTargetException(UnsafeTargetException::TOO_MANY_REDIRECTS);
            }

            $current = $this->absoluteRedirectUrl($current, $location);

            // 303 (See Other) után a kérés GET-té válik.
            if ($response->status() === 303) {
                $method = 'GET';
            }
        }
    }

    /**
     * @param  list<string>  $addresses
     * @param  array<string, string>  $headers
     */
    private function dispatch(string $method, TargetUrl $target, array $addresses, int $timeoutSeconds, array $headers = [], ?string $body = null): Response
    {
        $maxBytes = (int) config('monitoring.max_response_bytes');

        $options = [
            'allow_redirects' => false,
            'timeout' => $timeoutSeconds,
            'connect_timeout' => min($timeoutSeconds, 10),
            'headers' => [
                'User-Agent' => config('monitoring.user_agent'),
                'Accept' => '*/*',
                ...$headers,
            ],
            // A válasz méretkorlátja: a fejlécből ismert hossznál azonnal, egyébként a letöltés közben.
            'on_headers' => function (ResponseInterface $response) use ($maxBytes): void {
                if ((int) $response->getHeaderLine('Content-Length') > $maxBytes) {
                    throw new UnsafeTargetException(UnsafeTargetException::RESPONSE_TOO_LARGE);
                }
            },
            'progress' => function (mixed $downloadTotal, mixed $downloaded) use ($maxBytes): void {
                if ($downloaded > $maxBytes) {
                    throw new UnsafeTargetException(UnsafeTargetException::RESPONSE_TOO_LARGE);
                }
            },
        ];

        if (filter_var($target->host, FILTER_VALIDATE_IP) === false) {
            $options['curl'] = [CURLOPT_RESOLVE => ["{$target->host}:{$target->port}:{$this->pinnedAddress($addresses)}"]];
        }

        try {
            $request = Http::withOptions($options);

            if ($body !== null) {
                $request = $request->withBody($body, $headers['Content-Type'] ?? 'application/json');
            }

            return $request->send($method, $target->url);
        } catch (ConnectionException $exception) {
            // A Guzzle az on_headers/progress callbackben dobott kivételt
            // ConnectionException-be csomagolja: a méretkorlát okát kicsomagoljuk.
            for ($previous = $exception->getPrevious(); $previous !== null; $previous = $previous->getPrevious()) {
                if ($previous instanceof UnsafeTargetException) {
                    throw $previous;
                }
            }

            throw $exception;
        }
    }

    /**
     * A kapcsolatra rögzített cím: az IPv4-et részesítjük előnyben, az IPv6
     * a curl szintaxisa szerint szögletes zárójelben megy.
     *
     * @param  list<string>  $addresses
     */
    private function pinnedAddress(array $addresses): string
    {
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                return $address;
            }
        }

        return "[{$addresses[0]}]";
    }

    private function absoluteRedirectUrl(string $current, string $location): string
    {
        return (string) UriResolver::resolve(Utils::uriFor($current), Utils::uriFor($location));
    }
}
