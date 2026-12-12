<?php

namespace App\Services\Checks;

use App\Exceptions\UnsafeTargetException;
use App\Models\MonitorCheck;
use App\Support\SafeHttpClient;
use Illuminate\Http\Client\ConnectionException;

/**
 * Egy egyedi ellenőrzés (MonitorCheck) végrehajtása: GET kérés a felhasználó saját állapot-végpontjára a
 * titkot tartalmazó X-Monitoring-Token fejléccel. A végpont akkor egészséges, ha a státuszkód az elfogadott
 * tartományba esik (alapból 2xx), és - ha meg van adva - a törzs tartalmazza a kulcsszót.
 *
 * Átirányítást SZÁNDÉKOSAN nem követünk: a titkos fejléc nem juthat egy átirányítás célhostjára, és egy
 * állapot-végpontnak nem is szabad átirányítania (az 3xx válasz hiba, ha a tartomány nem engedi). A kérés a
 * SafeHttpClienten megy ki, mint minden felhasználói cél.
 */
class CustomEndpointCheck
{
    /**
     * A kulcsszót csak a válasz ennyi bájtjában keressük.
     */
    private const int KEYWORD_SEARCH_LIMIT_BYTES = 1048576;

    public function __construct(private readonly SafeHttpClient $client) {}

    public function run(MonitorCheck $check): CheckOutcome
    {
        try {
            $result = $this->client->send(
                'GET',
                $check->fullUrl(),
                $check->timeout_seconds,
                [MonitorCheck::TOKEN_HEADER => $check->token, 'Accept' => 'application/json, text/plain, */*'],
                followRedirects: false,
            );
        } catch (UnsafeTargetException $exception) {
            return CheckOutcome::failed("unsafe_target: {$exception->reason}");
        } catch (ConnectionException $exception) {
            return CheckOutcome::failed($this->connectionErrorCode($exception));
        }

        $status = $result->response->status();

        if ($status < $check->expected_status_min || $status > $check->expected_status_max) {
            return CheckOutcome::failed("unexpected_status: {$status}", $status, $result->elapsedMs);
        }

        if ($check->keyword !== null && $check->keyword !== '' && mb_stripos(substr($result->response->body(), 0, self::KEYWORD_SEARCH_LIMIT_BYTES), $check->keyword) === false) {
            return CheckOutcome::failed('keyword_not_found', $status, $result->elapsedMs);
        }

        return CheckOutcome::passed($status, $result->elapsedMs);
    }

    /**
     * A cURL hibakódjából stabil hibakód (azonos az HttpCheck kódjaival).
     */
    private function connectionErrorCode(ConnectionException $exception): string
    {
        preg_match('/cURL error (\d+)/', $exception->getMessage(), $matches);

        return match ((int) ($matches[1] ?? 0)) {
            28 => 'timeout',
            6 => 'dns_failure',
            7 => 'connection_refused',
            35, 51, 58, 60, 77, 83 => 'ssl_error',
            default => 'connection_failed',
        };
    }
}
