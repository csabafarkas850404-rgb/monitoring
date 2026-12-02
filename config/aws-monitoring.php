<?php

/*
|--------------------------------------------------------------------------
| AWS monitorozó admin felület (/admin/aws-monitoring)
|--------------------------------------------------------------------------
|
| Lásd App\Services\AwsMonitoringService (CloudWatch GetMetricData + ECS
| DescribeServices, cache-elve) és App\Services\AwsInfraAdvisorService (AI
| tanácsadó). A szervertípusonkénti szöveges útmutató (mit figyelj, mit
| tegyél, meddig terhelhető) a lang/{hu,en}/aws-monitoring.php fájlban van,
| ugyanezekkel a komponens-kulcsokkal.
|
| Hitelesítés: ha 'key'/'secret' üres, az AWS SDK alapértelmezett
| credential chain-je dönt (élesben az ECS task role) - ez az ajánlott. A
| szükséges, csak-olvasó IAM jogok: cloudwatch:GetMetricData,
| ecs:DescribeServices (lásd a felület "nincs beállítva" állapotában
| megjelenő policy-t).
|
| Komponensek: egy komponens akkor "be van állítva", ha minden
| 'dimensions' értéke ki van töltve (env-ből). A 'dimension_list' egy
| dimenziót több értékre bont (pl. DynamoDB táblánként külön metrikák).
|
| Metrikák: 'stat' a CloudWatch statisztika (Average, Maximum, Sum, p95...),
| 'unit' a lang/{hu,en}/aws-monitoring.php 'units' kulcsa,
| 'scale' a megjelenítés előtti szorzó (pl. SES arány -> %), 'direction'
| 'above' (alapértelmezett: a küszöb FELETT rossz) vagy 'below' (a küszöb
| ALATT rossz, pl. szabad memória). 'warning'/'critical' null = csak
| tájékoztató metrika, nincs színezése. A küszöbök kiinduló értékek -
| terheléses teszt és az első éles hetek után érdemes hangolni.
*/

return [
    'enabled' => (bool) env('AWS_MONITORING_ENABLED', false),
    'region' => env('AWS_MONITORING_REGION', env('AWS_DEFAULT_REGION')),
    'key' => env('AWS_MONITORING_ACCESS_KEY_ID'),
    'secret' => env('AWS_MONITORING_SECRET_ACCESS_KEY'),

    'cache_seconds' => (int) env('AWS_MONITORING_CACHE_SECONDS', 60),
    'lookback_minutes' => 180,
    'period_seconds' => 300,

    'ecs_cluster' => env('AWS_MONITORING_ECS_CLUSTER'),

    'components' => [
        'web' => [
            'icon' => 'bi-globe2',
            'ecs_service' => env('AWS_MONITORING_ECS_WEB_SERVICE'),
            'dimensions' => [
                'ClusterName' => env('AWS_MONITORING_ECS_CLUSTER'),
                'ServiceName' => env('AWS_MONITORING_ECS_WEB_SERVICE'),
            ],
            'metrics' => [
                'cpu' => ['namespace' => 'AWS/ECS', 'name' => 'CPUUtilization', 'stat' => 'Average', 'unit' => 'percent', 'warning' => 70, 'critical' => 85],
                'memory' => ['namespace' => 'AWS/ECS', 'name' => 'MemoryUtilization', 'stat' => 'Average', 'unit' => 'percent', 'warning' => 75, 'critical' => 90],
            ],
        ],

        'queue_worker' => [
            'icon' => 'bi-gear-wide-connected',
            'ecs_service' => env('AWS_MONITORING_ECS_QUEUE_SERVICE'),
            'dimensions' => [
                'ClusterName' => env('AWS_MONITORING_ECS_CLUSTER'),
                'ServiceName' => env('AWS_MONITORING_ECS_QUEUE_SERVICE'),
            ],
            'metrics' => [
                'cpu' => ['namespace' => 'AWS/ECS', 'name' => 'CPUUtilization', 'stat' => 'Average', 'unit' => 'percent', 'warning' => 75, 'critical' => 90],
                'memory' => ['namespace' => 'AWS/ECS', 'name' => 'MemoryUtilization', 'stat' => 'Average', 'unit' => 'percent', 'warning' => 75, 'critical' => 90],
            ],
        ],

        'scheduler' => [
            'icon' => 'bi-clock-history',
            'ecs_service' => env('AWS_MONITORING_ECS_SCHEDULER_SERVICE'),
            'dimensions' => [
                'ClusterName' => env('AWS_MONITORING_ECS_CLUSTER'),
                'ServiceName' => env('AWS_MONITORING_ECS_SCHEDULER_SERVICE'),
            ],
            'metrics' => [
                'cpu' => ['namespace' => 'AWS/ECS', 'name' => 'CPUUtilization', 'stat' => 'Maximum', 'unit' => 'percent', 'warning' => 80, 'critical' => 95],
                'memory' => ['namespace' => 'AWS/ECS', 'name' => 'MemoryUtilization', 'stat' => 'Maximum', 'unit' => 'percent', 'warning' => 80, 'critical' => 95],
            ],
        ],

        'load_balancer' => [
            'icon' => 'bi-signpost-split',
            'dimensions' => [
                // Formátum: app/<alb-nev>/<azonosito> (az ALB ARN vége).
                'LoadBalancer' => env('AWS_MONITORING_ALB'),
            ],
            'metrics' => [
                'requests' => ['namespace' => 'AWS/ApplicationELB', 'name' => 'RequestCount', 'stat' => 'Sum', 'unit' => 'per_period', 'warning' => null, 'critical' => null],
                'response_time_p95' => ['namespace' => 'AWS/ApplicationELB', 'name' => 'TargetResponseTime', 'stat' => 'p95', 'unit' => 'seconds', 'warning' => 0.8, 'critical' => 2],
                'target_5xx' => ['namespace' => 'AWS/ApplicationELB', 'name' => 'HTTPCode_Target_5XX_Count', 'stat' => 'Sum', 'unit' => 'per_period', 'warning' => 5, 'critical' => 25],
                'elb_5xx' => ['namespace' => 'AWS/ApplicationELB', 'name' => 'HTTPCode_ELB_5XX_Count', 'stat' => 'Sum', 'unit' => 'per_period', 'warning' => 1, 'critical' => 10],
            ],
        ],

        'aurora' => [
            'icon' => 'bi-database',
            'dimensions' => [
                'DBClusterIdentifier' => env('AWS_MONITORING_AURORA_CLUSTER'),
            ],
            'metrics' => [
                'acu' => ['namespace' => 'AWS/RDS', 'name' => 'ServerlessDatabaseCapacity', 'stat' => 'Average', 'unit' => 'acu', 'warning' => null, 'critical' => null],
                'acu_utilization' => ['namespace' => 'AWS/RDS', 'name' => 'ACUUtilization', 'stat' => 'Average', 'unit' => 'percent', 'warning' => 75, 'critical' => 90],
                'cpu' => ['namespace' => 'AWS/RDS', 'name' => 'CPUUtilization', 'stat' => 'Average', 'unit' => 'percent', 'warning' => 70, 'critical' => 85],
                'connections' => ['namespace' => 'AWS/RDS', 'name' => 'DatabaseConnections', 'stat' => 'Maximum', 'unit' => 'count', 'warning' => 300, 'critical' => 500],
                'replica_lag' => ['namespace' => 'AWS/RDS', 'name' => 'AuroraReplicaLagMaximum', 'stat' => 'Maximum', 'unit' => 'milliseconds', 'warning' => 200, 'critical' => 1000],
            ],
        ],

        'locations_db' => [
            'icon' => 'bi-geo-alt',
            'dimensions' => [
                'DBInstanceIdentifier' => env('AWS_MONITORING_LOCATIONS_DB_INSTANCE'),
            ],
            'metrics' => [
                'cpu' => ['namespace' => 'AWS/RDS', 'name' => 'CPUUtilization', 'stat' => 'Average', 'unit' => 'percent', 'warning' => 70, 'critical' => 85],
                'connections' => ['namespace' => 'AWS/RDS', 'name' => 'DatabaseConnections', 'stat' => 'Maximum', 'unit' => 'count', 'warning' => 80, 'critical' => 150],
                'free_memory' => ['namespace' => 'AWS/RDS', 'name' => 'FreeableMemory', 'stat' => 'Minimum', 'unit' => 'megabytes', 'scale' => 1 / 1048576, 'direction' => 'below', 'warning' => 512, 'critical' => 256],
                'free_storage' => ['namespace' => 'AWS/RDS', 'name' => 'FreeStorageSpace', 'stat' => 'Minimum', 'unit' => 'gigabytes', 'scale' => 1 / 1073741824, 'direction' => 'below', 'warning' => 5, 'critical' => 2],
            ],
        ],

        'redis' => [
            'icon' => 'bi-lightning-charge',
            'dimensions' => [
                'CacheClusterId' => env('AWS_MONITORING_REDIS_CLUSTER'),
            ],
            'metrics' => [
                'engine_cpu' => ['namespace' => 'AWS/ElastiCache', 'name' => 'EngineCPUUtilization', 'stat' => 'Average', 'unit' => 'percent', 'warning' => 65, 'critical' => 85],
                'memory' => ['namespace' => 'AWS/ElastiCache', 'name' => 'DatabaseMemoryUsagePercentage', 'stat' => 'Maximum', 'unit' => 'percent', 'warning' => 75, 'critical' => 90],
                'connections' => ['namespace' => 'AWS/ElastiCache', 'name' => 'CurrConnections', 'stat' => 'Maximum', 'unit' => 'count', 'warning' => 2000, 'critical' => 5000],
                'evictions' => ['namespace' => 'AWS/ElastiCache', 'name' => 'Evictions', 'stat' => 'Sum', 'unit' => 'per_period', 'warning' => 1, 'critical' => 100],
            ],
        ],

        'dynamodb' => [
            'icon' => 'bi-diagram-3',
            'dimension_list' => [
                'TableName' => array_values(array_filter(array_map('trim', explode(',', (string) env('AWS_MONITORING_DYNAMODB_TABLES', ''))))),
            ],
            'metrics' => [
                'read_throttles' => ['namespace' => 'AWS/DynamoDB', 'name' => 'ReadThrottleEvents', 'stat' => 'Sum', 'unit' => 'per_period', 'warning' => 1, 'critical' => 50],
                'write_throttles' => ['namespace' => 'AWS/DynamoDB', 'name' => 'WriteThrottleEvents', 'stat' => 'Sum', 'unit' => 'per_period', 'warning' => 1, 'critical' => 50],
                'consumed_read' => ['namespace' => 'AWS/DynamoDB', 'name' => 'ConsumedReadCapacityUnits', 'stat' => 'Sum', 'unit' => 'rcu_per_period', 'warning' => null, 'critical' => null],
                'consumed_write' => ['namespace' => 'AWS/DynamoDB', 'name' => 'ConsumedWriteCapacityUnits', 'stat' => 'Sum', 'unit' => 'wcu_per_period', 'warning' => null, 'critical' => null],
            ],
        ],

        'sqs' => [
            'icon' => 'bi-inboxes',
            'dimensions' => [
                'QueueName' => env('AWS_MONITORING_SQS_QUEUE'),
            ],
            'metrics' => [
                'visible' => ['namespace' => 'AWS/SQS', 'name' => 'ApproximateNumberOfMessagesVisible', 'stat' => 'Maximum', 'unit' => 'count', 'warning' => 500, 'critical' => 5000],
                'oldest_age' => ['namespace' => 'AWS/SQS', 'name' => 'ApproximateAgeOfOldestMessage', 'stat' => 'Maximum', 'unit' => 'seconds', 'warning' => 300, 'critical' => 1800],
            ],
        ],

        'ses' => [
            'icon' => 'bi-envelope',
            // Az SES reputáció-metrikáknak nincs dimenziója - a komponenst
            // egy egyszerű kapcsoló kapcsolja be.
            'enabled' => (bool) env('AWS_MONITORING_SES', false),
            'dimensions' => [],
            'metrics' => [
                'bounce_rate' => ['namespace' => 'AWS/SES', 'name' => 'Reputation.BounceRate', 'stat' => 'Maximum', 'unit' => 'percent', 'scale' => 100, 'warning' => 5, 'critical' => 10],
                'complaint_rate' => ['namespace' => 'AWS/SES', 'name' => 'Reputation.ComplaintRate', 'stat' => 'Maximum', 'unit' => 'percent', 'scale' => 100, 'warning' => 0.1, 'critical' => 0.5],
            ],
        ],
    ],
];
