<?php

namespace App\Domain\Monitoring\Checks;

use App\Domain\Monitoring\Enums\MonitorType;
use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Support\SafeHttpClient;
use Illuminate\Http\Client\ConnectionException;

/**
 * HTTP(S) elérhetőség: a végső (átirányítások utáni) státuszkódnak a
 * monitor elfogadott tartományába kell esnie, kulcsszó típusnál a válasz
 * törzsének pedig tartalmaznia kell a kulcsszót (kis-nagybetű érzéketlenül).
 * Minden kérés a SafeHttpClienten megy ki.
 */
class HttpCheck implements Check
{
    /**
     * A kulcsszót csak a válasz ennyi bájtjában keressük.
     */
    private const int KEYWORD_SEARCH_LIMIT_BYTES = 1048576;

    public function __construct(private readonly SafeHttpClient $client) {}

    public function appliesTo(Monitor $monitor): bool
    {
        return $monitor->type->usesUrl() && $monitor->url !== null;
    }

    public function run(Monitor $monitor): CheckOutcome
    {
        try {
            $result = $this->client->send($monitor->method, (string) $monitor->url, $monitor->timeout_seconds);
        } catch (UnsafeTargetException $exception) {
            return CheckOutcome::failed("unsafe_target: {$exception->reason}");
        } catch (ConnectionException $exception) {
            return CheckOutcome::failed($this->connectionErrorCode($exception));
        }

        $status = $result->response->status();

        if ($status < $monitor->expected_status_min || $status > $monitor->expected_status_max) {
            return CheckOutcome::failed("unexpected_status: {$status}", $status, $result->elapsedMs);
        }

        if ($monitor->type === MonitorType::Keyword && ! $this->containsKeyword($result->response->body(), (string) $monitor->keyword)) {
            return CheckOutcome::failed('keyword_not_found', $status, $result->elapsedMs);
        }

        return CheckOutcome::passed($status, $result->elapsedMs, ['final_url' => $result->finalUrl, 'redirects' => $result->redirectCount]);
    }

    private function containsKeyword(string $body, string $keyword): bool
    {
        return $keyword !== '' && mb_stripos(substr($body, 0, self::KEYWORD_SEARCH_LIMIT_BYTES), $keyword) !== false;
    }

    /**
     * A cURL hibakódjából stabil hibakód: ez jelenik meg a felhasználónak (lefordítva).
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
