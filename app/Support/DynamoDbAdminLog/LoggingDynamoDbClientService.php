<?php

namespace App\Support\DynamoDbAdminLog;

use Aws\CommandInterface;
use Aws\DynamoDb\DynamoDbClient;
use Aws\DynamoDb\Marshaler;
use Aws\ResultInterface;
use BaoPham\DynamoDb\DynamoDbClientInterface;
use BaoPham\DynamoDb\EmptyAttributeFilter;
use GuzzleHttp\Promise\Create;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * Dekorátor a BaoPham\DynamoDb\DynamoDbClientInterface körül (lásd
 * App\Providers\DynamoDbAdminLogServiceProvider::register() - a container
 * extend()-jével kötjük be, DynamoDbServiceProvider::boot() előtt), ami a
 * mögöttes Aws\DynamoDb\DynamoDbClient HandlerList-jébe akaszt egy
 * naplózó middleware-t (az Aws\Middleware::history() mintájára).
 *
 * Ezzel minden DynamoDbModel-hívás (query/scan/putItem/...) automatikusan
 * naplózódik, anélkül hogy a baopham/dynamodb vagy a modellek kódjához
 * hozzá kellene nyúlni.
 */
final class LoggingDynamoDbClientService implements DynamoDbClientInterface
{
    /** @var array<string, true> */
    private array $instrumentedConnections = [];

    public function __construct(
        private readonly DynamoDbClientInterface $inner,
        private readonly DynamoDbRequestContext $context,
    ) {}

    public function getClient($connection = null): DynamoDbClient
    {
        $client = $this->inner->getClient($connection);

        $key = $connection ?? '__default__';
        if (! isset($this->instrumentedConnections[$key]) && $client instanceof DynamoDbClient) {
            $this->attachLoggingMiddleware($client);
            $this->instrumentedConnections[$key] = true;
        }

        return $client;
    }

    public function getMarshaler(): Marshaler
    {
        return $this->inner->getMarshaler();
    }

    public function getAttributeFilter(): EmptyAttributeFilter
    {
        return $this->inner->getAttributeFilter();
    }

    private function attachLoggingMiddleware(DynamoDbClient $client): void
    {
        $context = $this->context;

        $client->getHandlerList()->appendInit(
            static function (callable $handler) use ($context) {
                return static function (CommandInterface $command, ?RequestInterface $request = null) use ($handler, $context) {
                    $start = microtime(true);

                    return $handler($command, $request)->then(
                        static function ($result) use ($command, $context, $start) {
                            $context->addOperation(new DynamoDbOperationLogEntry(
                                $command->getName(),
                                self::extractTable($command),
                                $command->toArray(),
                                self::extractResultMeta($result),
                                (microtime(true) - $start) * 1000,
                                $start,
                            ));

                            return $result;
                        },
                        static function ($reason) use ($command, $context, $start) {
                            $context->addOperation(new DynamoDbOperationLogEntry(
                                $command->getName(),
                                self::extractTable($command),
                                $command->toArray(),
                                null,
                                (microtime(true) - $start) * 1000,
                                $start,
                                self::describeError($reason),
                            ));

                            return Create::rejectionFor($reason);
                        }
                    );
                };
            },
            'dynamodb-admin-log'
        );
    }

    private static function extractTable(CommandInterface $command): ?string
    {
        $tableName = $command['TableName'] ?? null;
        if (is_string($tableName)) {
            return $tableName;
        }

        $requestItems = $command['RequestItems'] ?? null;
        if (is_array($requestItems)) {
            return implode(', ', array_keys($requestItems));
        }

        return null;
    }

    private static function extractResultMeta(mixed $result): ?array
    {
        if (! $result instanceof ResultInterface) {
            return null;
        }

        $meta = [];
        foreach (['Count', 'ScannedCount', 'ConsumedCapacity'] as $key) {
            if (isset($result[$key])) {
                $meta[$key] = $result[$key];
            }
        }

        return $meta ?: null;
    }

    private static function describeError(mixed $reason): string
    {
        if ($reason instanceof Throwable) {
            return $reason->getMessage();
        }

        return is_string($reason) ? $reason : 'Unknown error';
    }
}
