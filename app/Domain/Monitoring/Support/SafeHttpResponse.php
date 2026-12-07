<?php

namespace App\Domain\Monitoring\Support;

use Illuminate\Http\Client\Response;

/**
 * A SafeHttpClient eredménye: a végső válasz, a végső URL (az átirányítások
 * követése után), az átirányítások száma és a teljes futásidő.
 */
final readonly class SafeHttpResponse
{
    public function __construct(
        public Response $response,
        public string $finalUrl,
        public int $redirectCount,
        public int $elapsedMs,
    ) {}
}
