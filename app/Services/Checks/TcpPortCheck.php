<?php

namespace App\Services\Checks;

use App\Contracts\TcpConnector;
use App\Enums\MonitorType;
use App\Exceptions\UnsafeTargetException;
use App\Models\Monitor;
use App\Support\PublicTargetGuard;

/**
 * TCP port elérhetőség (ICMP ping helyett, ami Fargate-en nem megy). A port
 * tetszőleges lehet, de a cél csak nyilvános IP-cím lehet.
 */
class TcpPortCheck implements Check
{
    public function __construct(
        private readonly PublicTargetGuard $guard,
        private readonly TcpConnector $connector,
    ) {}

    public function appliesTo(Monitor $monitor): bool
    {
        return $monitor->type === MonitorType::TcpPort && $monitor->host !== null && $monitor->port !== null;
    }

    public function run(Monitor $monitor): CheckOutcome
    {
        try {
            $addresses = $this->guard->resolvePublicAddresses((string) $monitor->host);
        } catch (UnsafeTargetException $exception) {
            return CheckOutcome::failed("unsafe_target: {$exception->reason}");
        }

        $started = hrtime(true);
        $error = $this->connector->connect($addresses[0], (int) $monitor->port, $monitor->timeout_seconds);
        $elapsedMs = (int) round((hrtime(true) - $started) / 1_000_000);

        return $error === null
            ? CheckOutcome::passed(null, $elapsedMs)
            : CheckOutcome::failed($error, null, $elapsedMs);
    }
}
