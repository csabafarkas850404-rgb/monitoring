<?php

namespace App\Support\ExternalApiLog;

/**
 * Egy darab kimenő (Stripe/Billingo API-hívás) vagy bejövő (Stripe webhook)
 * HTTP forgalom naplóbejegyzése - lásd App\Support\DynamoDbAdminLog\
 * DynamoDbOperationLogEntry ugyanezt a mintát, DynamoDB-műveletekhez.
 */
final readonly class ExternalApiLogEntry
{
    /**
     * Ezek a header-ek MINDIG kitakarásra kerülnek (lásd redactHeaders()),
     * mert valódi, éles hitelesítő adatot (Stripe secret key, Billingo API
     * key) tartalmaznak - ez a napló admin felületen (Superadmin/BillingAdmin
     * számára) tekinthető meg, és élesben is a DynamoDB-be íródik, ezért a
     * titok SOSEM kerülhet bele.
     *
     * "set-cookie" és "cookie" nem hitelesítő adat a szó szoros értelmében,
     * de session-sütit hordozhat - a bejövő Stripe webhookot a 'web'
     * middleware-csoport szolgálja ki (StartSession is lefut rajta), így
     * minden webhook-válasz kap egy (a webhookhoz amúgy semmilyen valós usert
     * nem azonosító) session-cookie-t, amit mégsem indokolt egy admin
     * naplófelületen nyers formában mutatni. A "stripe-signature" a bejövő
     * webhook aláírása (időbélyeg + HMAC) - hibakereséshez nem kell, a
     * tárolt payloaddal együtt pedig a tolerancia-időn belül visszajátszható
     * lenne.
     *
     * @var list<string>
     */
    private const array REDACTED_HEADERS = ['authorization', 'x-api-key', 'set-cookie', 'cookie', 'stripe-signature'];

    public function __construct(
        public string $service,
        public string $direction,
        public string $method,
        public string $url,
        public array $requestHeaders,
        public ?string $requestBody,
        public ?int $responseStatus,
        public array $responseHeaders,
        public ?string $responseBody,
        public float $timeMs,
        public float $timestamp,
        public ?string $error = null,
        /**
         * A külső fél IP-címe - kimenő (Stripe/Billingo) hívásnál a
         * célszerveré (a hívás pillanatában DNS-fel feloldva a hívott
         * host-ból, lásd LoggingGuzzleMiddleware/LoggingStripeHttpClient),
         * bejövő Stripe webhooknál a beküldő valódi kliens-IP
         * (Request::ip(), lásd TrackExternalApiRequestLifecycle) - utóbbi
         * pontos, előbbi csak közelítés (a DNS-válasz eltérhet a ténylegesen
         * felépült TCP-kapcsolat IP-jétől CDN/load balancer mögött, de sem a
         * Guzzle PSR-7 válasz, sem a Stripe SDK ClientInterface nem ad
         * közvetlen hozzáférést a ténylegesen felépült kapcsolat IP-jéhez).
         */
        public ?string $ipAddress = null,
    ) {}

    /**
     * A célhost IP-címének DNS-feloldása kimenő (Stripe/Billingo) hívásoknál
     * - lásd LoggingGuzzleMiddleware/LoggingStripeHttpClient docblockja és a
     * fenti $ipAddress konstruktor-paraméter docblockja arról, miért csak
     * közelítés ez, nem a ténylegesen felépült TCP-kapcsolat IP-je.
     *
     * gethostbyname() hiba esetén a bemenő hostname-et adja vissza
     * VÁLTOZATLANUL (nem false-t/null-t) - ezt a hívó explicit ellenőrzi,
     * különben egy fel nem oldható host esetén a domain-nevet tárolnánk el
     * "IP-címként".
     */
    public static function resolveHostIp(string $host): ?string
    {
        if ($host === '') {
            return null;
        }

        $ip = @gethostbyname($host);

        return $ip !== $host ? $ip : null;
    }

    /**
     * @param  array<string, string|list<string>>  $headers
     * @return array<string, string|list<string>>
     */
    public static function redactHeaders(array $headers): array
    {
        $redacted = [];

        foreach ($headers as $name => $value) {
            $redacted[$name] = in_array(strtolower($name), self::REDACTED_HEADERS, true)
                ? 'REDACTED'
                : $value;
        }

        return $redacted;
    }

    public function toArray(): array
    {
        return [
            'service' => $this->service,
            'direction' => $this->direction,
            'method' => $this->method,
            'url' => $this->url,
            'request_headers' => $this->requestHeaders,
            'request_body' => $this->requestBody,
            'response_status' => $this->responseStatus,
            'response_headers' => $this->responseHeaders,
            'response_body' => $this->responseBody,
            'time_ms' => $this->timeMs,
            'timestamp' => $this->timestamp,
            'error' => $this->error,
            'ip_address' => $this->ipAddress,
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            $data['service'],
            $data['direction'],
            $data['method'],
            $data['url'],
            $data['request_headers'] ?? [],
            $data['request_body'] ?? null,
            $data['response_status'] ?? null,
            $data['response_headers'] ?? [],
            $data['response_body'] ?? null,
            $data['time_ms'],
            $data['timestamp'],
            $data['error'] ?? null,
            $data['ip_address'] ?? null,
        );
    }
}
