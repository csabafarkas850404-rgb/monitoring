<?php

namespace App\Domain\Monitoring\Checks;

use App\Domain\Monitoring\Contracts\TcpConnector;
use App\Domain\Monitoring\Enums\MonitorType;
use App\Domain\Monitoring\Exceptions\UnsafeTargetException;
use App\Domain\Monitoring\Models\Monitor;
use App\Domain\Monitoring\Support\PublicTargetGuard;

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
