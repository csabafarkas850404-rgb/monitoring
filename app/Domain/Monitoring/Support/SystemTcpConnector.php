<?php

namespace App\Domain\Monitoring\Support;

use App\Domain\Monitoring\Contracts\TcpConnector;

class SystemTcpConnector implements TcpConnector
{
    public function connect(string $address, int $port, int $timeoutSeconds): ?string
    {
        $target = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? "[{$address}]" : $address;

        $socket = @stream_socket_client("tcp://{$target}:{$port}", $errorCode, $errorMessage, $timeoutSeconds);

        if ($socket === false) {
            return match (true) {
                $errorCode === 111 => 'connection_refused',
                $errorCode === 110, str_contains(strtolower($errorMessage), 'timed out') => 'timeout',
                default => 'connection_failed',
            };
        }

        fclose($socket);

        return null;
    }
}
