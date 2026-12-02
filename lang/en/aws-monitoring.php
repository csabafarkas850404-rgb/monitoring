<?php

// Texts of the /admin/aws-monitoring page and the per-server-type operations
// runbook - the 'components' keys match the component keys of
// config/aws-monitoring.php. The AI advisor (App\Services\
// AwsInfraAdvisorService) gets its background knowledge from the Hungarian
// version of this runbook. Capacity figures are estimates - not guarantees
// without load testing.

return [
    'title' => 'AWS monitoring',
    'refresh' => 'Refresh',
    'fetched_at' => 'Updated: :time',
    'cache_note' => 'Data is cached for :seconds seconds; CloudWatch itself lags 1-5 minutes behind.',
    'trend_note' => 'Last :hours hours, :minutes-minute periods',
    'latest' => 'Current',
    'peak' => 'Peak',
    'thresholds' => 'Warning: :warning, critical: :critical',
    'thresholds_below' => 'Warning below: :warning, critical below: :critical',
    'ecs_tasks' => 'Running tasks: :running / :desired',
    'ecs_pending' => '(:pending pending)',
    'no_metrics' => 'No data has arrived for this component yet.',
    'not_configured_component' => 'Not configured - see the setup steps below.',

    'status' => [
        'ok' => 'OK',
        'warning' => 'Warning',
        'critical' => 'Critical',
        'no_data' => 'No data',
        'info' => 'Informational',
        'not_configured' => 'Not configured',
    ],

    'units' => [
        'percent' => '%',
        'seconds' => 's',
        'milliseconds' => 'ms',
        'count' => '',
        'per_period' => '/ 5 min',
        'rcu_per_period' => 'RCU / 5 min',
        'wcu_per_period' => 'WCU / 5 min',
        'acu' => 'ACU',
        'megabytes' => 'MB',
        'gigabytes' => 'GB',
    ],

    'metrics' => [
        'cpu' => 'CPU utilization',
        'memory' => 'Memory utilization',
        'requests' => 'Request count',
        'response_time_p95' => 'Response time (p95)',
        'target_5xx' => 'Application 5xx errors',
        'elb_5xx' => 'Load balancer 5xx errors',
        'acu' => 'Current capacity (ACU)',
        'acu_utilization' => 'ACU utilization (of the maximum)',
        'connections' => 'Connections',
        'replica_lag' => 'Replica lag',
        'free_memory' => 'Freeable memory',
        'free_storage' => 'Free storage',
        'engine_cpu' => 'Redis engine CPU',
        'evictions' => 'Evictions',
        'read_throttles' => 'Read throttles',
        'write_throttles' => 'Write throttles',
        'consumed_read' => 'Consumed read capacity',
        'consumed_write' => 'Consumed write capacity',
        'visible' => 'Messages waiting',
        'oldest_age' => 'Age of oldest message',
        'bounce_rate' => 'Bounce rate',
        'complaint_rate' => 'Complaint rate',
    ],

    'setup' => [
        'title' => 'Setup',
        'disabled' => 'AWS monitoring is not enabled in this environment, so there is no live data. The runbook and the AI advisor can still be used.',
        'error' => 'Fetching the AWS metrics failed: :error',
        'steps_intro' => 'To enable it, set the following in the environment\'s .env (in deployed environments in the APP_EXTRA_ENV_JSON GitHub repository variable - see the AWS page of the admin documentation):',
        'iam_intro' => 'Grant this read-only IAM policy to the web task role (or to the given key):',
        'credentials_note' => 'In production, leave AWS_MONITORING_ACCESS_KEY_ID empty: the ECS task role\'s permissions apply then, which is safer.',
    ],

    'runbook' => [
        'title' => 'Operations runbook',
        'intro' => 'Per server type: what it is for, what to watch, what to do in given situations, how much load it takes and how to scale it. Capacity figures are estimates; the real limit comes from load testing (e.g. k6, Artillery).',
        'role' => 'What it is for',
        'watch' => 'What to watch',
        'scenarios' => 'What to do if...',
        'capacity' => 'How much load it takes',
        'scaling' => 'Scaling steps',
    ],

    'advisor' => [
        'title' => 'AI advisor',
        'intro' => 'Ask anything about the infrastructure. The advisor sees the fresh metrics above and the runbook, and gives concrete recommendations based on them.',
        'placeholder' => 'E.g.: Can the system handle three times the current traffic?',
        'send' => 'Send',
        'thinking' => 'Thinking...',
        'unavailable' => 'The AI advisor is not available right now (no API key configured, or the call failed).',
        'error' => 'Sending the question failed, please try again.',
        'clear' => 'Clear conversation',
        'disclaimer' => 'Always double-check the AI\'s suggestions before changing production - especially steps that cost money or cause downtime.',
        'suggestions' => [
            'What is the biggest risk in the infrastructure right now?',
            'Can the system handle three times the current traffic? What should I change beforehand?',
            'Pages are slow - where should I start debugging?',
            'How could I reduce the monthly AWS cost without risk?',
        ],
    ],

    'components' => [
        'web' => [
            'title' => 'Web (ECS Fargate)',
            'role' => 'The Fargate tasks running the Laravel application (nginx + PHP-FPM) behind the load balancer - every page load and API call runs here.',
            'watch' => [
                'CPU: sustained above 70% means the tasks can no longer absorb peaks and response times start to grow.',
                'Memory: above 90% ECS may kill the task for OOM (the PHP-FPM workers\' memory adds up).',
                'Running vs. desired tasks: fewer running tasks may mean a restart loop (bad deploy, failing health check).',
                'The load balancer\'s p95 response time and 5xx errors: these show the state perceived by users.',
            ],
            'scenarios' => [
                ['when' => 'CPU is persistently high (above 70-85%)', 'do' => 'Short term, raise the desired task count (ECS service → Update → Desired tasks). Longer term, enable ECS Service Auto Scaling (target tracking at 60% CPU) and look for slow endpoints (Request log, DB query log): N+1 queries, missing caching.'],
                ['when' => 'Memory is high or keeps growing', 'do' => 'Check PHP-FPM pm.max_children against the task memory (roughly 40-80 MB per worker). Slow, steady growth suggests a memory leak: set pm.max_requests (e.g. 500) or give the task more memory.'],
                ['when' => 'Fewer tasks are running than desired', 'do' => 'ECS console → service → Events, and the "Stopped reason" of the stopped tasks. Typical causes: failing health check (wrong env, unreachable database), OOM, broken image. If needed, roll back to the previous task definition revision.'],
                ['when' => 'Sudden 5xx errors after a deploy', 'do' => 'Check the Exceptions admin page and CloudWatch Logs, and if the error is in the new code, roll back to the previous task definition immediately. Common causes: a migration that did not run, or a stale config cache.'],
            ],
            'capacity' => 'Estimate: a 1 vCPU / 2 GB task with OPcache handles about 15-30 requests/s on typical Laravel pages (50-150 ms CPU time per request). So 2 tasks give about 30-60 requests/s, roughly 500-1500 concurrently active users (1 request per 5-10 s each). The exact number depends on the most expensive endpoints (Discover, chat) and has to be measured with a load test.',
            'scaling' => [
                'At least 2 tasks across two availability zones (losing one AZ must not cause an outage).',
                'ECS Service Auto Scaling: target tracking on 60% CPU or on ALB RequestCountPerTarget; scale-out cooldown 60 s, scale-in 300 s.',
                'Before a predictable peak (campaign, event), raise the minimum task count in advance; auto scaling needs 2-4 minutes to react.',
                'If one task has too little CPU, move to a bigger size (2 vCPU / 4 GB) and adjust pm.max_children accordingly.',
                'Keep in mind that more tasks mean more database and Redis connections (see Aurora connections, RDS Proxy).',
            ],
        ],

        'queue_worker' => [
            'title' => 'Queue worker (ECS Fargate)',
            'role' => 'The tasks processing background jobs (audit log, invoicing/Billingo, emails, push notifications, AI triage) - they read from SQS and Redis.',
            'watch' => [
                'SQS messages waiting and age of the oldest message: if they grow, the workers cannot keep up.',
                'CPU/memory: sustained high values mean the workers are undersized.',
                'Failed jobs (failed_jobs table, Exceptions admin).',
            ],
            'scenarios' => [
                ['when' => 'The queue grows but CPU is low', 'do' => 'Jobs are probably waiting on an external API (Billingo, Stripe, FCM) or failing. Check the External API log and failed_jobs; more tasks only help if the external party can take the parallel calls.'],
                ['when' => 'The queue grows and CPU is high', 'do' => 'Raise the number of queue-worker tasks. For sustained load, set up auto scaling on the SQS ApproximateNumberOfMessagesVisible metric (e.g. target 100 messages per task).'],
                ['when' => 'The same job runs again and again', 'do' => 'The SQS visibility timeout is shorter than the job runtime, so the message becomes visible again. Raise the visibility timeout above the longest job timeout and make sure jobs are idempotent.'],
            ],
            'capacity' => 'A 0.5 vCPU task typically processes dozens of short jobs (audit log, notification) per second. Jobs calling external APIs (invoicing) are limited by the external party\'s speed, not by CPU.',
            'scaling' => [
                'Scale on queue depth (SQS backlog per task), not on CPU.',
                'Put slow, external-API jobs on a separate queue and a separate worker service, so they don\'t hold up the fast jobs.',
                'Keep an upper limit so the workers don\'t overload the database or the external API\'s rate limit.',
            ],
        ],

        'scheduler' => [
            'title' => 'Scheduler (ECS Fargate)',
            'role' => 'The single task (EXACTLY one instance) running scheduled work (php artisan schedule:work: daily summaries, log pruning, AI budget check, reconciliations).',
            'watch' => [
                'Running tasks: must always be exactly 1. With 0, scheduled work doesn\'t run; with 2, it runs twice.',
                'Memory peaks: larger daily jobs (reports, pruning) may briefly use a lot of memory.',
            ],
            'scenarios' => [
                ['when' => 'The scheduler is not running (0 tasks)', 'do' => 'Restart the service and check why it stopped (Stopped reason). Then check whether missed daily work (e.g. invoice reconciliation, daily summary) must be run manually.'],
                ['when' => 'Memory above 90% at peaks', 'do' => 'Commands processing lots of data should use chunk()/lazy(); if they already do, give the task more memory.'],
            ],
            'capacity' => 'Not traffic-dependent: its load comes from the amount of scheduled work, not from the number of users.',
            'scaling' => [
                'NEVER scale beyond one instance; if you must, the tasks need ->onOneServer() and ->withoutOverlapping().',
                'If a scheduled task takes too long, move it into a queued job so the queue worker processes it.',
            ],
        ],

        'load_balancer' => [
            'title' => 'Application Load Balancer',
            'role' => 'The entry point of all incoming HTTPS traffic; it distributes requests between the web tasks and removes failing tasks via health checks.',
            'watch' => [
                'p95 response time: above 0.8 s users feel the site is slow, above 2 s there is serious trouble.',
                'Application 5xx (Target 5XX): the app throws errors, see Exceptions admin.',
                'Load balancer 5xx (ELB 5XX): 502/503/504 - no healthy target, or a timeout. This almost always needs immediate action.',
                'Request count: the traffic trend; compare the other metrics against it.',
            ],
            'scenarios' => [
                ['when' => 'The p95 response time grows', 'do' => 'If web CPU is high at the same time, scale the web tasks. If CPU is low, the bottleneck is the database, Redis or an external API: check Aurora CPU/ACU and the Request log.'],
                ['when' => 'ELB 502/503 errors', 'do' => 'There is no healthy target: check whether web tasks are running and why the health check fails. A 504 means a request took longer than the ALB idle timeout (60 s by default).'],
                ['when' => 'Sudden, unusual traffic increase', 'do' => 'Check whether it is real traffic or an attack (Request log, IPs). For attacks, an AWS WAF rate-based rule and the bot protection help; for real traffic, scale web and database capacity ahead.'],
            ],
            'capacity' => 'The ALB scales automatically and handles tens of thousands of requests per second; in practice it is not the bottleneck - the tasks and database behind it are.',
            'scaling' => [
                'No manual scaling needed. Before extreme, instant peaks (e.g. a TV ad) it can be "pre-warmed" via an AWS Support request.',
                'Keep the health check path lightweight and independent of external APIs, otherwise one external failure can take out every task.',
            ],
        ],

        'aurora' => [
            'title' => 'Aurora Serverless v2 (MySQL)',
            'role' => 'The main relational database (users, profiles, billing, reports, etc.), with a writer and a reader replica, behind RDS Proxy. Capacity scales automatically in ACUs (1 ACU ≈ 2 GiB RAM + proportional CPU) between the configured minimum and maximum.',
            'watch' => [
                'ACU utilization: above 90% the cluster runs near the configured maximum ACU and cannot grow further.',
                'CPU: sustained above 70% points to slow queries or a too low maximum ACU.',
                'Connections: max_connections depends on the maximum ACU; near the limit, new requests get connection errors.',
                'Replica lag: above 1 s, reads from the replica may return stale data (Laravel\'s sticky setting only protects data written in the same request).',
            ],
            'scenarios' => [
                ['when' => 'ACU utilization persistently above 90%', 'do' => 'Raise the maximum ACU (RDS console → cluster → Modify → Capacity range). This needs no downtime, but raises the cost ceiling too. Meanwhile, find the most expensive queries (Performance Insights).'],
                ['when' => 'High CPU although traffic did not grow', 'do' => 'A new or changed query is running without a proper index. The Performance Insights "Top SQL" view and the DB query log show which one; add the index with a migration.'],
                ['when' => 'Connections near the limit', 'do' => 'Make sure every task connects through RDS Proxy. Reduce PHP-FPM workers per task, or raise the minimum ACU (which raises max_connections).'],
                ['when' => 'Replica lag grows', 'do' => 'The writer gets too many writes (e.g. a bulk import or a background job). Throttle or batch the writes; if it persists, raise the replica\'s ACU.'],
            ],
            'capacity' => 'Capacity is set by the maximum ACU. Estimate: for a well-indexed Laravel app, 4-8 ACU handles several hundred queries/s. A page runs 5-20 queries on average, so 50 requests/s of traffic means roughly 250-1000 queries/s.',
            'scaling' => [
                'Set the maximum ACU so that there is 25-30% headroom even at peak traffic.',
                'Don\'t set the minimum ACU to 0.5 in production - cold scaling slows down the start of a traffic wave; 1-2 ACU is recommended.',
                'For read-heavy load, add another reader replica (reads go to DB_READ_HOST).',
                'Always pool connections through RDS Proxy; with multiple web tasks it is a must.',
            ],
        ],

        'locations_db' => [
            'title' => 'Locations database (PostgreSQL + PostGIS)',
            'role' => 'A separate Postgres database (the "locations" connection) holding the users\' last known position, serving the Discover proximity filter (ST_DWithin).',
            'watch' => [
                'CPU: loaded by proximity searches and the location heartbeat writes.',
                'Freeable memory: below 256 MB queries spill to disk and slow down.',
                'Free storage: when it runs out, the database becomes read-only.',
                'Connection count.',
            ],
            'scenarios' => [
                ['when' => 'High CPU', 'do' => 'Check that the user_locations.geo column has a GiST index (EXPLAIN the Discover query). If the writes cause it, raise min_update_interval_minutes in config/location.php (less frequent heartbeat).'],
                ['when' => 'Storage is running out', 'do' => 'Enable storage autoscaling on the RDS instance and check for unnecessarily growing tables or WAL files (e.g. a stuck replication slot).'],
                ['when' => 'Low freeable memory', 'do' => 'Move to a bigger instance class. This means a short, 1-2 minute interruption (with failover on Multi-AZ), so do it in a low-traffic period.'],
            ],
            'capacity' => 'There is a single row per user, updated by the heartbeat every few minutes. 10,000 active users with a 5-minute heartbeat is about 33 writes/s, which even a small (db.t4g.medium) instance handles. The bottleneck is rather the number of Discover searches.',
            'scaling' => [
                'Vertical scaling (bigger instance class) with a short interruption.',
                'A read replica for Discover searches if reads drive the CPU.',
                'Less frequent heartbeat (min_update_interval_minutes): fewer writes in exchange for less fresh positions.',
            ],
        ],

        'redis' => [
            'title' => 'ElastiCache (Redis)',
            'role' => 'Stores the cache, sessions, presence (who is online), rate limits and Redis-backed queues. If it is unreachable, users get logged out and the site slows down.',
            'watch' => [
                'Memory: above 90% Redis starts evicting keys - if sessions get evicted, users are unexpectedly logged out.',
                'Evictions: any sustained value means there is too little memory.',
                'Engine CPU: Redis runs on a single thread; above 85% every operation slows down.',
                'Connections: every PHP-FPM worker and queue worker opens its own connection.',
            ],
            'scenarios' => [
                ['when' => 'High memory or evictions', 'do' => 'Check which key patterns take the space (cache keys with long or no TTL). Short term, move to a bigger node type (ElastiCache → Modify, with a short interruption); longer term, sessions and cache can be split into separate Redis clusters.'],
                ['when' => 'High engine CPU', 'do' => 'Look for expensive commands (KEYS *, big SMEMBERS/HGETALL, large values) in the SLOWLOG. KEYS must be replaced with SCAN.'],
                ['when' => 'Redis is unreachable', 'do' => 'Check the ElastiCache events (failover, maintenance). With a replica (Multi-AZ), failover is automatic and takes about 1 minute.'],
            ],
            'capacity' => 'A cache.t4g.small node handles tens of thousands of simple operations per second; memory is typically the limit, not CPU. A session is about 1-5 KB, so even 100,000 active sessions take only a few hundred MB.',
            'scaling' => [
                'Vertically: a bigger node type (more memory).',
                'High availability: at least 1 replica, Multi-AZ with automatic failover.',
                'Under heavy load, cache, sessions and queues can be split into separate Redis clusters.',
            ],
        ],

        'dynamodb' => [
            'title' => 'DynamoDB',
            'role' => 'Stores the high-volume, key-based data (chat messages, matches, notifications, audit log, payment log, legal acceptances, FCM tokens).',
            'watch' => [
                'Read/write throttles: DynamoDB rejects part of the requests. The SDK retries them, but response times grow and they may end in errors.',
                'Consumed capacity: traffic and cost trends per table.',
            ],
            'scenarios' => [
                ['when' => 'Throttling on an on-demand table', 'do' => 'In on-demand mode throttling happens when traffic suddenly jumps above twice the previous peak, or when one partition key is too "hot" (e.g. a huge number of messages in a single conversation). Check the key distribution (CloudWatch Contributor Insights).'],
                ['when' => 'Throttling on a provisioned table', 'do' => 'Raise the provisioned capacity or enable auto scaling on it; for unpredictable traffic switch to on-demand mode.'],
                ['when' => 'Unexpectedly high consumption', 'do' => 'Look for Scan operations and large queries (DynamoDB log in the admin); a Scan must be replaced with an indexed Query.'],
            ],
            'capacity' => 'In on-demand mode it scales practically without limit, but a single partition handles at most 3000 read and 1000 write units per second - an even key distribution is what matters in the design.',
            'scaling' => [
                'On-demand for unpredictable traffic, provisioned mode with auto scaling for stable, high traffic (it is cheaper).',
                'Before a planned big peak, raise the warm throughput in advance even on on-demand tables.',
                'Delete old data with TTL (the messages and notifications tables already have TTL).',
            ],
        ],

        'sqs' => [
            'title' => 'SQS queue',
            'role' => 'The queue of production background jobs (e.g. audit log jobs), processed by the queue worker tasks.',
            'watch' => [
                'Messages waiting: if it keeps growing, the workers cannot keep up.',
                'Age of the oldest message: above 5 minutes users may notice delays (e.g. a late email).',
            ],
            'scenarios' => [
                ['when' => 'The queue keeps growing', 'do' => 'See the Queue worker runbook: more workers, or fixing the failing jobs. Check the dead-letter queue (DLQ) too.'],
                ['when' => 'Messages in the dead-letter queue', 'do' => 'They failed several times. Check the error cause (Exceptions, failed_jobs), fix it, then send them back to the main queue with the DLQ redrive feature.'],
            ],
            'capacity' => 'A standard SQS queue has practically unlimited throughput; the limit is the workers\' processing speed.',
            'scaling' => [
                'It needs no scaling; the queue worker tasks must be matched to the queue depth.',
                'Have a DLQ for the main queue (maxReceiveCount 3-5), and a visibility timeout longer than the longest job timeout.',
            ],
        ],

        'ses' => [
            'title' => 'SES (email sending)',
            'role' => 'Sends transactional emails (registration, password, notifications, invoices, alerts).',
            'watch' => [
                'Bounce rate: above 5% AWS warns you, above 10% it may suspend sending.',
                'Complaint rate: above 0.1% a warning, above 0.5% a risk of suspension.',
            ],
            'scenarios' => [
                ['when' => 'The bounce rate grows', 'do' => 'We send to invalid addresses. Handle SES bounce notifications (SNS) and stop sending to persistently bouncing addresses (suppression list). Check the email validation at registration.'],
                ['when' => 'The complaint rate grows', 'do' => 'Users mark the emails as spam. Check which email type it happens with; send marketing-type emails only with consent, and always with a clear unsubscribe option.'],
            ],
            'capacity' => 'The sending quota (daily maximum, per-second rate) is shown on the SES console\'s "Account dashboard"; if you get close to it, request an increase from AWS Support.',
            'scaling' => [
                'Quota increase via an AWS Support request (1-2 days).',
                'Do bulk sending through a queue with rate limiting so the per-second quota is never exceeded.',
            ],
        ],
    ],
];
